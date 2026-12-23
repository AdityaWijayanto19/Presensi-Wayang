<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Unitperusahaan;
use App\Models\Presensi;
use App\Models\Izin;
use App\Models\Lembur;
use App\Models\Wfh;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use App\Services\LemburService;
use App\Services\WfhService;
use App\Services\CutiService;
use App\Services\ImageService;
use App\Http\Requests\Karyawan\StoreKaryawanRequest;
use App\Http\Requests\Karyawan\UpdateKaryawanRequest;

class KaryawanController extends Controller
{
    public function index(Request $request)
    {
        $query = Karyawan::with(['unitperusahaan', 'atasan'])
            ->orderByRaw('CAST(nik AS UNSIGNED) ASC')
            ->orderBy('nik', 'asc');

        if (!empty($request->nama_karyawan)) {
            $cari = $request->nama_karyawan;
            $query->where(function ($qq) use ($cari) {
                $qq->where('nama_lengkap', 'like', '%' . $cari . '%')
                    ->orWhere('nik', 'like', '%' . $cari . '%');
            });
        }

        if (!empty($request->unit)) {
            $query->where('unit', $request->unit);
        }

        if (!empty($request->jabatan_filter)) {
            $query->where('jabatan', $request->jabatan_filter);
        }

        $karyawan = $query->paginate(10)->withQueryString();
        $unitperusahaan = Unitperusahaan::orderBy('unit')->get();

        return view('admin.karyawan.index', compact('karyawan', 'unitperusahaan'));
    }

    public function store(StoreKaryawanRequest $request)
    {

        $roleApproved = $request->role_approved ?: null;
        $atasanNik = $request->atasan_nik ?: null;

        if ($roleApproved === 'Direktur') {
            $atasanNik = null;
        }
        if ($atasanNik === $request->nik) {
            $atasanNik = null;
        }

        $foto = null;
        if ($request->hasFile('foto')) {
            $imageService = app(ImageService::class);
            $fotoPath = $imageService->processUpload($request->file('foto'), 'karyawan', $request->nik);
            if ($fotoPath) {
                $foto = basename($fotoPath);
            } else {
                $foto = $request->nik . '.' . $request->file('foto')->getClientOriginalExtension();
                $request->file('foto')->move(public_path('storage/uploads/karyawan'), $foto);
            }
        }

        $unitId = Unitperusahaan::where('unit', $request->unit)->value('id');

        try {
            $karyawan = Karyawan::create([
                'nik' => $request->nik,
                'nama_lengkap' => $request->nama_lengkap,
                'unit' => $request->unit,
                'unit_id' => $unitId,
                'jabatan' => $request->jabatan,
                'posisi' => $request->posisi,
                'role_approved' => $roleApproved,
                'atasan_nik' => $atasanNik,
                'no_hp' => $request->no_hp,
                'foto' => $foto,
                'jatah_cuti' => (int) $request->jatah_cuti,
                'tanggal_masuk' => $request->tanggal_masuk ?: null,
                'tanggal_keluar' => $request->tanggal_keluar ?: null,
                'tanggal_lahir' => $request->tanggal_lahir ?: null,
                'password' => Hash::make($request->password),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Store karyawan FAILED', ['nik' => $request->nik, 'error' => $e->getMessage()]);

            return Redirect::back()->with(
                'error',
                $this->isDuplikatNik($e)
                    ? 'NIK ' . $request->nik . ' sudah dipakai karyawan lain. Silakan gunakan NIK lain.'
                    : 'Data karyawan gagal disimpan. Silakan coba lagi.'
            );
        }

        return Redirect::back()->with('success', 'Data karyawan berhasil disimpan!');
    }

    public function update(string $nik, UpdateKaryawanRequest $request)
    {

        $karyawan = Karyawan::findOrFail($nik);
        $roleApproved = $request->role_approved ?: null;
        $atasanNik = $request->atasan_nik ?: null;

        if ($roleApproved === 'Direktur') {
            $atasanNik = null;
        }
        if ($atasanNik === $request->nik) {
            $atasanNik = null;
        }

        if (!empty($roleApproved) && $roleApproved !== 'Direktur'
            && empty($atasanNik) && !empty($karyawan->atasan_nik)) {
            return Redirect::back()->with(
                'error',
                'Atasan tidak boleh dikosongkan untuk Role Approved ' . $roleApproved . '. Silakan pilih atasan terlebih dahulu.'
            );
        }

        // foto_lama hanya dipercaya bila berupa nama file polos DAN cocok dengan
        // data foto record ini — mencegah penghapusan file milik record lain.
        $fotoLama = $request->foto_lama;
        if ($fotoLama && (! is_string($fotoLama) || basename($fotoLama) !== $fotoLama || $fotoLama !== $karyawan->foto)) {
            $fotoLama = null;
        }
        $foto = $fotoLama ?? ($karyawan->foto ?? null);

        DB::beginTransaction();

        try {
            if ($request->hasFile('foto')) {
                $imageService = app(ImageService::class);

                if ($fotoLama) {
                    $imageService->deleteFile('uploads/karyawan/' . $fotoLama);
                }

                $fotoPath = $imageService->processUpload($request->file('foto'), 'karyawan', $request->nik);
                if ($fotoPath) {
                    $foto = basename($fotoPath);
                } else {
                    $foto = $request->nik . '.' . $request->file('foto')->getClientOriginalExtension();
                    $request->file('foto')->move(public_path('storage/uploads/karyawan'), $foto);
                }
            }

            $updateData = [
                'nik' => $request->nik,
                'nama_lengkap' => $request->nama_lengkap,
                'unit' => $request->unit,
                'unit_id' => Unitperusahaan::where('unit', $request->unit)->value('id'),
                'jabatan' => $request->jabatan,
                'posisi' => $request->posisi,
                'role_approved' => $roleApproved,
                'atasan_nik' => $atasanNik,
                'no_hp' => $request->no_hp,
                'foto' => $foto,
                'jatah_cuti' => (int) $request->jatah_cuti,
                'tanggal_masuk' => $request->tanggal_masuk ?: null,
                'tanggal_keluar' => $request->tanggal_keluar ?: null,
                'tanggal_lahir' => $request->tanggal_lahir ?: null,
            ];

            if (!empty($request->password)) {
                $updateData['password'] = Hash::make($request->password);
            }

            $karyawan->update($updateData);

            if ($request->nik !== $nik) {
                // Kolom referensi tanpa foreign key — pindahkan manual ke NIK baru.
                DB::table('izins')->where('atasan_nik', $nik)
                    ->update(['atasan_nik' => $request->nik]);
                DB::table('lemburs')->where('atasan_nik', $nik)
                    ->update(['atasan_nik' => $request->nik]);
                DB::table('lemburs')->where('laporan_atasan_nik', $nik)
                    ->update(['laporan_atasan_nik' => $request->nik]);
                DB::table('notifications')
                    ->where('notifiable_type', Karyawan::class)
                    ->where('notifiable_id', $nik)
                    ->update(['notifiable_id' => $request->nik]);
            }

            DB::commit();
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            Log::error('Update karyawan FAILED', ['nik' => $nik, 'error' => $e->getMessage()]);

            return Redirect::back()->with(
                'error',
                $this->isDuplikatNik($e)
                    ? 'NIK ' . $request->nik . ' sudah dipakai karyawan lain. Silakan gunakan NIK lain.'
                    : 'Data karyawan gagal diperbarui. Silakan coba lagi.'
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update karyawan FAILED', ['nik' => $nik, 'error' => $e->getMessage()]);
            return Redirect::back()->with('error', 'Data karyawan gagal diperbarui! Silakan coba lagi.');
        }

        return Redirect::to('/panel/karyawan?page=' . $request->page)
            ->with('success', 'Data karyawan berhasil diperbarui!');
    }

    /**
     * Deteksi pelanggaran unique constraint NIK (MySQL 1062 / SQLite 'UNIQUE constraint failed').
     */
    private function isDuplikatNik(\Throwable $e): bool
    {
        $code = (string) $e->getCode();

        if ($e instanceof \Illuminate\Database\QueryException) {
            $driverCode = $e->errorInfo[1] ?? null;
            $message = $e->getMessage();

            return $code === '23000'
                || $driverCode === 1062
                || str_contains($message, 'Duplicate entry')
                || str_contains($message, 'UNIQUE constraint failed');
        }

        return $code === '23000';
    }

    public function getAtasan(Request $request)
    {
        $roleApproved = $request->role_approved;
        if (!$roleApproved) {
            return response()->json([]);
        }

        $atasanMap = [
            'Staff' => 'SPV',
            'SPV' => 'Manager',
            'Manager' => 'GM',
            'GM' => 'Direktur',
            'Direktur' => null,
        ];

        $targetPosisi = $atasanMap[$roleApproved] ?? null;
        if (!$targetPosisi) {
            return response()->json([]);
        }

        $query = Karyawan::where('role_approved', $targetPosisi)
            ->select('nik', 'nama_lengkap', 'jabatan', 'posisi')
            ->orderBy('nama_lengkap');

        if ($request->exclude_nik) {
            $query->where('nik', '!=', $request->exclude_nik);
        }

        return response()->json($query->get());
    }

    public function delete(string $nik)
    {
        $karyawan = Karyawan::findOrFail($nik);

        DB::beginTransaction();

        try {
            $imageService = app(ImageService::class);

            if ($karyawan->foto) {
                $imageService->deleteFile('uploads/karyawan/' . $karyawan->foto);
            }

            // Hapus foto presensi
            foreach ($karyawan->presensi as $p) {
                if (!empty($p->foto_in)) {
                    Storage::delete('public/uploads/absensi/' . $p->foto_in);
                }
                if (!empty($p->foto_out)) {
                    Storage::delete('public/uploads/absensi/' . $p->foto_out);
                }
            }
            $karyawan->presensi()->delete();

            // Hapus dokumen izin
            foreach ($karyawan->izin as $i) {
                if (!empty($i->file)) {
                    Storage::delete('public/uploads/izin/' . $i->file);
                }
            }
            $karyawan->izin()->delete();

            // Hapus dokumen lembur (termasuk pdf, foto, laporan)
            foreach ($karyawan->lembur as $l) {
                LemburService::deleteLemburFiles($l);
            }
            $karyawan->lembur()->delete();

            // Hapus dokumen WFH (termasuk pdf, laporan)
            foreach ($karyawan->wfh as $w) {
                WfhService::deleteWfhFiles($w);
            }
            $karyawan->wfh()->delete();

            // Hapus dokumen cuti
            foreach ($karyawan->cuti as $c) {
                CutiService::deleteCutiFile($c);
            }
            $karyawan->cuti()->delete();

            // Null-kan atasan yang dipegang karyawan ini
            Karyawan::where('atasan_nik', $nik)->update(['atasan_nik' => null]);

            // Null-kan atasan di WFH yang menunggu approval
            Wfh::where('atasan_nik', $nik)->update([
                'atasan_nik' => null,
                'status' => 'pending_admin',
                'atasan_status' => 'pending',
            ]);

            // Update laporan yang menunggu approval atasan ini
            Wfh::where('laporan_atasan_nik', $nik)
                ->where('laporan_status', 'pending_atasan')
                ->update([
                    'laporan_atasan_nik' => null,
                    'laporan_status' => 'pending_admin',
                    'laporan_atasan_status' => 'pending',
                ]);

            // Null-kan atasan di Lembur yang menunggu approval
            \App\Models\Lembur::where('atasan_nik', $nik)->update([
                'atasan_nik' => null,
                'status' => 'pending_admin',
                'atasan_status' => 'pending',
            ]);

            // Update laporan lembur yang menunggu approval atasan ini
            \App\Models\Lembur::where('laporan_atasan_nik', $nik)
                ->where('laporan_status', 'pending_atasan')
                ->update([
                    'laporan_atasan_nik' => null,
                    'laporan_status' => 'pending_admin',
                    'laporan_atasan_status' => 'pending',
                ]);

            // Hapus data karyawan
            $karyawan->delete();

            DB::commit();

            return Redirect::back()->with('success', 'Data karyawan dan riwayatnya berhasil dihapus!');
        } catch (\Exception $e) {
            DB::rollBack();
            return Redirect::back()->with('error', 'Data karyawan gagal dihapus!');
        }
    }
}
