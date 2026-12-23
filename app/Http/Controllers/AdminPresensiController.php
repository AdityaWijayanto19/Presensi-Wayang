<?php

namespace App\Http\Controllers;

use App\Models\Presensi;
use App\Models\Izin;
use App\Models\Lembur;
use App\Models\Wfh;
use App\Enums\WfhStatus;
use App\Models\Unitperusahaan;
use App\Services\WfhService;
use App\Services\IzinService;
use App\Services\LemburService;
use App\Services\CutiService;
use App\Services\PresensiService;
use App\Services\MonitoringService;
use App\Services\LaporanService;
use App\Services\LaporanLemburService;
use App\Http\Requests\RejectRequest;
use App\Http\Requests\Presensi\UpdatePresensiAdminRequest;
use App\Http\Requests\Presensi\UpdateIzinAdminRequest;
use App\Http\Requests\Presensi\UpdateLemburAdminRequest;
use App\Http\Requests\Presensi\UpdateWfhAdminRequest;
use App\Http\Requests\Presensi\UpdateCutiAdminRequest;
use App\Http\Requests\Presensi\StorePresensiAdminRequest;
use Illuminate\Http\Request;

class AdminPresensiController extends Controller
{
    public function monitoring()
    {
        $unitperusahaan = MonitoringService::getUnitPerusahaan();
        $datakaryawan = \App\Models\Karyawan::orderBy('nama_lengkap')->get(['nik', 'nama_lengkap', 'unit']);
        $jamMasukMap = MonitoringService::getJamMasukMap();
        $namabulan = LaporanService::NAMA_BULAN;

        return view('admin.presensi.index', compact('unitperusahaan', 'datakaryawan', 'jamMasukMap', 'namabulan'));
    }

    /**
     * Tambah data absensi manual (karyawan lupa absen) — khusus superadmin.
     */
    public function tambahPresensiAdmin(StorePresensiAdminRequest $request, PresensiService $presensiService)
    {
        $result = $presensiService->createManualPresensi($request->validated(), (string) auth()->id());

        if ($result['success']) {
            $karyawan = \App\Models\Karyawan::where('nik', $request->nik)->first();
            if ($karyawan) {
                $karyawan->notify(new \App\Notifications\PresensiManualAdded(
                    $request->tgl_presensi,
                    $request->jam_in,
                    $request->jam_out,
                ));
            }
        }

        $tanggal = $request->tgl_presensi;
        $pesan = $result['success']
            ? 'Data absensi tanggal ' . date('d-m-Y', strtotime($tanggal)) . ' berhasil ditambahkan.'
                . (isset($result['terlambat']) && $result['terlambat'] > 0
                    ? ' (Terlambat ' . $result['terlambat'] . ' menit)'
                    : ' (Tepat Waktu)')
            : $result['message'];

        // Redirect ke tanggal data yang baru diproses supaya barisnya langsung
        // terlihat di tabel monitoring (menghindari kebingungan "data tidak muncul"
        // ketika tanggal isian berbeda dengan tanggal filter).
        return redirect('/panel/monitoring?tanggal=' . urlencode($tanggal))
            ->with($result['success'] ? 'success' : 'error', $pesan);
    }

    public function getpresensi(Request $request)
    {
        $presensi = MonitoringService::getPresensi($request);
        $jamMasukMap = MonitoringService::getJamMasukMap();
        return view('partials.getpresensi', compact('presensi', 'jamMasukMap'));
    }

    public function tampilkanpetamasuk(Request $request)
    {
        $presensi = MonitoringService::getPresensiById($request->id);
        return view('partials.showmapin', compact('presensi'));
    }

    public function tampilkanpetapulang(Request $request)
    {
        $presensi = MonitoringService::getPresensiById($request->id);
        return view('partials.showmapout', compact('presensi'));
    }

    public function getkaryawanbyunit(Request $request)
    {
        $karyawan = MonitoringService::getKaryawanByUnit($request->unit);
        return response()->json($karyawan);
    }

    public function cetaklaporan(Request $request)
    {
        return LaporanService::cetakLaporan($request);
    }

    /**
     * Export laporan presensi sebagai Excel (.xlsx) — sheet gabungan per hari.
     */
    public function cetakLaporanExcel(Request $request)
    {
        $hasil = LaporanService::barisExcel($request);
        if ($hasil instanceof \Illuminate\Http\RedirectResponse) {
            return $hasil;
        }

        $spreadsheet = \App\Exports\LaporanPresensiExport::build(
            $hasil['rows'],
            $hasil['judul'],
            $hasil['subjudul']
        );
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $nama = 'Laporan_Presensi_' . $hasil['nama'] . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $nama, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function previewLaporan(Request $request)
    {
        return LaporanService::previewLaporan($request);
    }

    public function previewLaporanLembur(Request $request, LaporanLemburService $laporanLemburService)
    {
        return $laporanLemburService->previewLaporan($request);
    }

    public function cetakLaporanLembur(Request $request, LaporanLemburService $laporanLemburService)
    {
        return $laporanLemburService->cetakLaporan($request);
    }

    // ==================== DATA IZIN ====================

    public function dataizin(Request $request, IzinService $izinService)
    {
        $dataizin = $izinService->getDataIzinAdmin($request);
        $unitperusahaan = Unitperusahaan::orderBy('unit')->get();

        // 2 state approval izin: pengajuan atasan / HR
        $pendingPengajuanAtasan = \App\Models\Izin::where('status', \App\Enums\IzinStatus::PendingAtasan->value)->count();
        $pendingPengajuanHr = \App\Models\Izin::where('status', \App\Enums\IzinStatus::PendingAdmin->value)->count();

        return view('admin.izin.index', compact('dataizin', 'unitperusahaan', 'pendingPengajuanAtasan', 'pendingPengajuanHr'));
    }

    public function approveIzinAdmin(int $id, IzinService $izinService)
    {
        $result = $izinService->approveIzinAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rejectIzinAdmin(RejectRequest $request, int $id, IzinService $izinService)
    {
        $result = $izinService->rejectIzinAdmin($id, $request->rejected_reason);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function deleteizinadmin(int $id, IzinService $izinService)
    {
        $result = $izinService->deleteIzinAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    // ==================== DATA LEMBUR ====================

    public function datalembur(Request $request, LemburService $lemburService)
    {
        $data = $lemburService->getDataLemburAdmin($request);
        extract($data);
        return view('admin.lembur.index', compact('datalembur', 'unitperusahaan', 'pendingLemburAdmin', 'pendingLaporanAdmin', 'pendingPengajuanAtasan', 'pendingPengajuanHr', 'pendingLaporanAtasan', 'pendingLaporanHr'));
    }

    public function deletelemburadmin(int $id, LemburService $lemburService)
    {
        $result = $lemburService->deleteLemburAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function approveLemburAdmin(int $id, LemburService $lemburService)
    {
        $result = $lemburService->approveLemburAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rejectLemburAdmin(RejectRequest $request, int $id, LemburService $lemburService)
    {
        $result = $lemburService->rejectLemburAdmin($id, $request->rejected_reason);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function approveLaporanLemburAdmin(int $id, LemburService $lemburService)
    {
        $result = $lemburService->approveLaporanAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rejectLaporanLemburAdmin(RejectRequest $request, int $id, LemburService $lemburService)
    {
        $result = $lemburService->rejectLaporanAdmin($id, $request->rejected_reason);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function editLemburAdmin(int $id)
    {
        $lembur = Lembur::with(['karyawan', 'atasan'])->findOrFail($id);
        $arr = $lembur->toArray();
        $arr['tgl_lembur'] = $lembur->tgl_lembur instanceof \Carbon\Carbon
            ? $lembur->tgl_lembur->format('Y-m-d')
            : $lembur->tgl_lembur;
        $arr['dikirim_tanggal'] = $lembur->dikirim_tanggal instanceof \Carbon\Carbon
            ? $lembur->dikirim_tanggal->format('Y-m-d H:i')
            : $lembur->dikirim_tanggal;
        $arr['approved_at'] = $lembur->approved_at instanceof \Carbon\Carbon
            ? $lembur->approved_at->format('Y-m-d H:i')
            : $lembur->approved_at;
        $arr['laporan_approved_at'] = $lembur->laporan_approved_at instanceof \Carbon\Carbon
            ? $lembur->laporan_approved_at->format('Y-m-d H:i')
            : $lembur->laporan_approved_at;
        return response()->json($arr);
    }

    public function updateLemburAdmin(UpdateLemburAdminRequest $request, int $id)
    {
        $lembur = Lembur::findOrFail($id);
        $oldStatus = $lembur->status instanceof \App\Enums\LemburStatus ? $lembur->status->value : $lembur->status;
        $newStatus = $request->status;

        // Nilai khusus di dropdown "Status Laporan" (Unpaid / Upload Laporan)
        // sebenarnya adalah status pasca-pengajuan yang tersimpan di kolom `status`.
        // Arahkan ke sana; kolom laporan_status tidak disentuh untuk nilai ini.
        $inputLaporan = $request->input('laporan_status') ?: null;
        $statusDariDropdownLaporan = in_array($inputLaporan, ['unpaid', 'upload_laporan'], true);
        if ($statusDariDropdownLaporan) {
            $newStatus = $inputLaporan;
            $inputLaporan = null;
        }

        // Status jembatan "upload_laporan": hanya boleh dipilih super_admin untuk lembur
        // yang sudah disetujui (atau Unpaid), dan tidak boleh menimpa laporan yang sudah
        // terkirim — reset isi laporan dilakukan di bawah saat status berubah.
        // Status yang sudah "upload_laporan" boleh disimpan ulang tanpa error (no-op,
        // reset tidak jalan karena oldStatus === newStatus).
        if ($newStatus === 'upload_laporan' && $oldStatus !== 'upload_laporan') {
            if (! in_array($oldStatus, ['approved', 'unpaid'], true)) {
                return redirect()->back()->with('error', 'Status "Upload Laporan" hanya bisa dipilih untuk lembur yang sudah disetujui (atau Unpaid).');
            }

            $laporanStatusAktif = $lembur->laporan_status instanceof \App\Enums\LemburStatus
                ? $lembur->laporan_status->value
                : $lembur->laporan_status;
            if (! empty($laporanStatusAktif) && $laporanStatusAktif !== 'rejected') {
                return redirect()->back()->with('error', 'Laporan lembur ini sudah terkirim dan sedang diproses — tidak perlu diminta upload ulang.');
            }
        }

        $durasiJam = $request->durasi_jam == '5.5' ? 5.5 : (float) $request->durasi_jam;

        $updateData = [
            'tgl_lembur' => $request->tgl_lembur,
            'keterangan' => $request->keterangan,
            'status' => $newStatus,
            'durasi_jam' => $durasiJam,
        ];

        $oldTgl = $lembur->tgl_lembur instanceof \Carbon\Carbon
            ? $lembur->tgl_lembur->format('Y-m-d')
            : (string) $lembur->tgl_lembur;
        $newTgl = $request->tgl_lembur;

        // Kuota maksimal lembur per hari (2 sesi) juga berlaku saat admin mengubah tanggal.
        $jmlSesiLain = Lembur::where('nik', $lembur->nik)
            ->where('tgl_lembur', $newTgl)
            ->where('id', '!=', $lembur->id)
            ->count();
        if ($jmlSesiLain >= \App\Models\Lembur::MAKS_PER_HARI) {
            return redirect()->back()->with('error', 'Karyawan sudah memiliki ' . \App\Models\Lembur::MAKS_PER_HARI . ' lembur pada tanggal tersebut!');
        }

        $durasiChanged = abs((float) $lembur->durasi_jam - $durasiJam) > 0.001;
        if (($oldTgl !== $newTgl || $durasiChanged) && $lembur->rencana_mulai) {
            $jam = $lembur->rencana_mulai instanceof \Carbon\Carbon
                ? $lembur->rencana_mulai->format('H:i')
                : \Carbon\Carbon::parse($lembur->rencana_mulai)->format('H:i');
            $rencanaMulai = \Carbon\Carbon::parse($newTgl . ' ' . $jam);
            $updateData['rencana_mulai'] = $rencanaMulai;
            $updateData['rencana_selesai'] = $durasiJam > 5
                ? null
                : $rencanaMulai->copy()->addMinutes((int) ($durasiJam * 60));
        }

        if ($oldStatus !== $newStatus) {
            if ($newStatus === 'approved') {
                $updateData['admin_status'] = 'approved';
                if (empty($lembur->approved_at) || $oldStatus === 'unpaid') {
                    $updateData['approved_at'] = now('Asia/Jakarta');
                }
            } elseif ($newStatus === 'rejected') {
                $updateData['admin_status'] = 'rejected';
            } elseif ($newStatus === 'pending_atasan') {
                $updateData['admin_status'] = 'pending';
                $updateData['atasan_status'] = 'pending';
            } elseif ($newStatus === 'pending_admin') {
                $updateData['admin_status'] = 'pending';
            } elseif ($newStatus === 'unpaid') {
                $updateData['admin_status'] = 'approved';
            } elseif ($newStatus === 'upload_laporan') {
                $updateData['admin_status'] = 'approved';
            }

            // Recovery Unpaid -> Disetujui via edit admin.
            // SEKARANG tidak menghapus isi laporan: ini jadi "rem darurat" untuk
            // laporan yang menggantung (mis. WFH kena mark-unpaid saat laporan masih
            // diproses) — status kembali Disetujui, laporan tetap utuh lalu bisa
            // disetujui/ditolak atasan & HR lewat tombol biasa. Untuk meminta karyawan
            // isi ulang laporan dari nol, gunakan status "Upload Laporan".
            // approved_at tetap diperbarui di atas = waiver hard cutoff hari-H.
            if ($oldStatus === 'unpaid' && $newStatus === 'approved') {
                // (sengaja tanpa reset isi laporan)
            }

            // Diminta Upload Laporan: isi laporan lama (bila ada, mis. ditolak) di-reset
            // supaya kirim berikutnya jadi laporan baru. Foto TIDAK direset — kalau sudah
            // ada foto_mulai, karyawan boleh lanjut tanpa foto selesai.
            // approved_at sengaja TIDAK disentuh supaya isRecoveryAdmin() tetap false
            // dan foto tidak bisa diambil di luar hari-H lewat jalur status ini.
            if ($newStatus === 'upload_laporan') {
                $laporanDiReset = true;
                $updateData['laporan_status'] = null;
                $updateData['laporan_deskripsi'] = null;
                $updateData['laporan_file'] = null;
                $updateData['laporan_approved_at'] = null;
                $updateData['laporan_images'] = null;
                $updateData['laporan_atasan_nik'] = null;
                $updateData['laporan_atasan_status'] = null;
                $updateData['laporan_admin_status'] = null;
                $updateData['laporan_rejected_reason'] = null;
            }
        }

        // ---- Status LAPORAN (field "Status Laporan" terpisah di modal edit) ----
        $oldLaporanStatus = $lembur->laporan_status instanceof \App\Enums\LemburStatus
            ? $lembur->laporan_status->value
            : $lembur->laporan_status;
        $newLaporanStatus = $oldLaporanStatus;
        $laporanStatusChanged = false;
        $laporanDiReset = $laporanDiReset ?? false;
        // Jika blok reset baru berjalan ATAU yang dipilih nilai khusus
        // (Unpaid/Upload Laporan), kolom laporan_status tidak ditulis
        // (reset menang) supaya tidak muncul laporan kosong yang ber-status.
        if ($request->has('laporan_status') && ! $laporanDiReset && ! $statusDariDropdownLaporan) {
            $newLaporanStatus = $inputLaporan;
            if ($newLaporanStatus !== $oldLaporanStatus) {
                $laporanStatusChanged = true;
                $updateData['laporan_status'] = $newLaporanStatus;
                if ($newLaporanStatus === 'approved') {
                    $updateData['laporan_admin_status'] = 'approved';
                    if (empty($updateData['laporan_approved_at'] ?? $lembur->laporan_approved_at)) {
                        $updateData['laporan_approved_at'] = now('Asia/Jakarta');
                    }
                } elseif ($newLaporanStatus === 'rejected') {
                    $updateData['laporan_admin_status'] = 'rejected';
                } elseif ($newLaporanStatus === 'pending_atasan') {
                    // Pastikan ada atasan yang bisa memproses (anti nyangkut).
                    $updateData['laporan_atasan_nik'] = $lembur->laporan_atasan_nik ?? $lembur->atasan_nik;
                    $updateData['laporan_atasan_status'] = 'pending';
                    $updateData['laporan_admin_status'] = 'pending';
                } elseif ($newLaporanStatus === 'pending_admin') {
                    $updateData['laporan_admin_status'] = 'pending';
                } else {
                    // Dikosongkan ("— Belum Ada Laporan"): reset rantai status laporan saja.
                    $updateData['laporan_atasan_status'] = null;
                    $updateData['laporan_admin_status'] = null;
                    $updateData['laporan_approved_at'] = null;
                }
            }
        }

        $lembur->update($updateData);

        if ($lembur->wasChanged(['tgl_lembur', 'keterangan', 'durasi_jam'])) {
            app(LemburService::class)->regenerateFormPdf($lembur->fresh());
        }

        if ($oldStatus !== $newStatus) {
            $karyawan = \App\Models\Karyawan::where('nik', $lembur->nik)->first();
            if ($karyawan) {
                $mintaUploadLaporan = $newStatus === 'upload_laporan';
                $tglLembur = $lembur->tgl_lembur instanceof \Carbon\Carbon
                    ? $lembur->tgl_lembur->format('d M Y')
                    : $lembur->tgl_lembur;

                $statusNotification = new \App\Notifications\LemburStatusChanged(
                    $lembur,
                    $oldStatus,
                    $newStatus,
                    // Pesan khusus supaya karyawan tahu foto tidak diperlukan dan langsung
                    // diarahkan ke halaman laporan, bukan sekadar "status berubah".
                    $mintaUploadLaporan
                        ? 'HR meminta kamu mengunggah laporan lembur tanggal ' . $tglLembur . ' tanpa perlu foto. Buka laporan lembur untuk mengisi.'
                        : null
                );
                $karyawan->notify($statusNotification);

                // Web Push memakai kalimat yang sama dengan notifikasi database.
                app(\App\Services\Shared\WebPushService::class)->send(
                    $lembur->nik,
                    $mintaUploadLaporan ? 'Mohon Upload Laporan Lembur' : 'Status Lembur',
                    (string) ($statusNotification->toDatabase($karyawan)['message'] ?? ''),
                    $mintaUploadLaporan ? '/lembur/' . $lembur->id . '/laporan' : '/lembur',
                    'lembur-status-' . $lembur->id
                );
            }

            cache()->forget('pending_lembur_count');
            cache()->forget('pending_lembur_admin_count');
            cache()->forget('pending_laporan_lembur_admin_count');
        }

        if ($laporanStatusChanged) {
            $karyawanLaporan = \App\Models\Karyawan::where('nik', $lembur->nik)->first();
            if ($karyawanLaporan) {
                $tglLemburL = $lembur->tgl_lembur instanceof \Carbon\Carbon
                    ? $lembur->tgl_lembur->format('d M Y')
                    : $lembur->tgl_lembur;
                $laporanLabels = [
                    'pending_atasan' => 'Persetujuan Laporan Atasan',
                    'pending_admin' => 'Persetujuan Laporan HR',
                    'approved' => 'Laporan Disetujui',
                    'rejected' => 'Laporan Ditolak',
                ];
                $labelBaru = $newLaporanStatus ? ($laporanLabels[$newLaporanStatus] ?? $newLaporanStatus) : 'Belum Ada Laporan';
                $pesanLaporan = 'Status laporan lembur tanggal ' . $tglLemburL . ' diubah oleh HR menjadi "' . $labelBaru . '".';
                $notifLaporan = new \App\Notifications\LemburStatusChanged(
                    $lembur,
                    (string) ($oldLaporanStatus ?? ''),
                    (string) ($newLaporanStatus ?? ''),
                    $pesanLaporan
                );
                $karyawanLaporan->notify($notifLaporan);

                app(\App\Services\Shared\WebPushService::class)->send(
                    $lembur->nik,
                    'Status Laporan Lembur',
                    $pesanLaporan,
                    '/lembur',
                    'lembur-laporan-status-' . $lembur->id
                );
            }
            cache()->forget('pending_laporan_lembur_admin_count');
        }

        return redirect()->back()->with('success', 'Data lembur berhasil diperbarui');
    }

    // ==================== DATA CUTI ====================

    public function datacuti(Request $request, CutiService $cutiService)
    {
        $datacuti = $cutiService->getDataCutiAdmin($request);
        $unitperusahaan = Unitperusahaan::orderBy('unit')->get();
        $pendingCuti = $cutiService->pendingCount();
        $pendingPengajuanHr = $pendingCuti; // cuti hanya punya 1 level approval (HR)

        return view('admin.cuti.index', compact('datacuti', 'unitperusahaan', 'pendingCuti', 'pendingPengajuanHr'));
    }

    public function approveCutiAdmin(int $id, CutiService $cutiService)
    {
        $adminUserId = \Illuminate\Support\Facades\Auth::user()?->id;
        $result = $cutiService->approveCuti($id, (int) $adminUserId);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rejectCutiAdmin(RejectRequest $request, int $id, CutiService $cutiService)
    {
        $result = $cutiService->rejectCuti($id, $request->rejected_reason);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function updatecutiadmin(UpdateCutiAdminRequest $request, int $id, CutiService $cutiService)
    {
        $result = $cutiService->updateCuti($id, $request);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function deletecutiadmin(int $id, CutiService $cutiService)
    {
        $result = $cutiService->deleteCuti($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function pdfcutiadmin(int $id, CutiService $cutiService)
    {
        $path = $cutiService->getPdfForAdmin($id);
        if (! $path) {
            abort(404);
        }

        $abs = storage_path('app/public/'.$path);
        if (! file_exists($abs)) {
            abort(404);
        }

        return response()->file($abs, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);
    }

    // ==================== DATA WFH ====================

    public function datawfh(Request $request, WfhService $wfhService)
    {
        $data = $wfhService->getDataWfhAdmin($request);
        extract($data);
        return view('admin.wfh.index', compact('datawfh', 'unitperusahaan', 'pendingWfhAdmin', 'pendingLaporanAdmin', 'pendingPengajuanAtasan', 'pendingPengajuanHr', 'pendingLaporanAtasan', 'pendingLaporanHr'));
    }

    public function deletewfhadmin(int $id, WfhService $wfhService)
    {
        $result = $wfhService->deleteWfhAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function approveWfhAdmin(int $id, WfhService $wfhService)
    {
        $result = $wfhService->approveWfhAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rejectWfhAdmin(RejectRequest $request, int $id, WfhService $wfhService)
    {
        $result = $wfhService->rejectWfhAdmin($id, $request->rejected_reason);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function approveLaporanAdmin(int $id, WfhService $wfhService)
    {
        $result = $wfhService->approveLaporanAdmin($id);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function rejectLaporanAdmin(RejectRequest $request, int $id, WfhService $wfhService)
    {
        $result = $wfhService->rejectLaporanAdmin($id, $request->rejected_reason);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    // ==================== EDIT DATA ====================

    public function editPresensiAdmin(int $id)
    {
        $presensi = Presensi::with('karyawan')->findOrFail($id);
        return response()->json($presensi);
    }

    public function updatePresensiAdmin(UpdatePresensiAdminRequest $request, int $id, PresensiService $presensiService)
    {
        $presensi = Presensi::with('karyawan')->findOrFail($id);

        $unit = $presensi->karyawan->unit ?? '';
        $terlambat = $presensiService->hitungTerlambatPresensi(
            $unit,
            $request->jam_in,
            $presensi->nik,
            $presensi->tgl_presensi?->format('Y-m-d')
        );

        $presensi->update([
            'jam_in' => $request->jam_in,
            'jam_out' => $request->jam_out,
            'terlambat' => $terlambat,
        ]);

        return redirect()->back()->with('success', 'Data presensi berhasil diperbarui');
    }

    public function deletePresensiAdmin(int $id, PresensiService $presensiService)
    {
        $result = $presensiService->deletePresensiAdmin($id);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function editIzinAdmin(int $id)
    {
        $izin = Izin::with(['karyawan', 'atasan'])->findOrFail($id);
        $arr = $izin->toArray();
        $arr['tgl_izin'] = $izin->tgl_izin instanceof \Carbon\Carbon
            ? $izin->tgl_izin->format('Y-m-d')
            : $izin->tgl_izin;
        $arr['dikirim_tanggal'] = $izin->dikirim_tanggal instanceof \Carbon\Carbon
            ? $izin->dikirim_tanggal->format('Y-m-d H:i')
            : $izin->dikirim_tanggal;
        $arr['approved_at'] = $izin->approved_at instanceof \Carbon\Carbon
            ? $izin->approved_at->format('Y-m-d H:i')
            : $izin->approved_at;
        return response()->json($arr);
    }

    public function updateIzinAdmin(UpdateIzinAdminRequest $request, int $id, IzinService $izinService)
    {
        $result = $izinService->updateIzinAdmin($id, $request);
        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function editWfhAdmin(int $id)
    {
        $wfh = Wfh::with(['karyawan', 'atasan'])->findOrFail($id);
        $arr = $wfh->toArray();
        $arr['tgl_wfh'] = $wfh->tgl_wfh instanceof \Carbon\Carbon
            ? $wfh->tgl_wfh->format('Y-m-d')
            : $wfh->tgl_wfh;
        $arr['dikirim_tanggal'] = $wfh->dikirim_tanggal instanceof \Carbon\Carbon
            ? $wfh->dikirim_tanggal->format('Y-m-d H:i')
            : $wfh->dikirim_tanggal;
        $arr['approved_at'] = $wfh->approved_at instanceof \Carbon\Carbon
            ? $wfh->approved_at->format('Y-m-d H:i')
            : $wfh->approved_at;
        $arr['laporan_approved_at'] = $wfh->laporan_approved_at instanceof \Carbon\Carbon
            ? $wfh->laporan_approved_at->format('Y-m-d H:i')
            : $wfh->laporan_approved_at;
        return response()->json($arr);
    }

    public function updateWfhAdmin(UpdateWfhAdminRequest $request, int $id)
    {
        $wfh = Wfh::findOrFail($id);
        $oldStatus = $wfh->status instanceof WfhStatus ? $wfh->status->value : $wfh->status;
        $newStatus = $request->status;

        // Nilai khusus di dropdown "Status Laporan" (Unpaid) sebenarnya adalah
        // status pasca-pengajuan yang tersimpan di kolom `status`.
        // Arahkan ke sana; kolom laporan_status tidak disentuh untuk nilai ini.
        $inputLaporan = $request->input('laporan_status') ?: null;
        $statusDariDropdownLaporan = in_array($inputLaporan, ['unpaid', 'upload_laporan'], true);
        if ($statusDariDropdownLaporan) {
            $newStatus = $inputLaporan;
            $inputLaporan = null;
        }

        $updateData = [
            'tgl_wfh' => $request->tgl_wfh,
            'deskripsi_pekerjaan' => $request->deskripsi_pekerjaan,
            'keterangan' => $request->keterangan,
            'status' => $newStatus,
        ];

        if ($oldStatus !== $newStatus) {
            if ($newStatus === 'approved') {
                $updateData['admin_status'] = 'approved';
                if (empty($wfh->approved_at) || $oldStatus === 'unpaid') {
                    $updateData['approved_at'] = now('Asia/Jakarta');
                }
            } elseif ($newStatus === 'rejected') {
                $updateData['admin_status'] = 'rejected';
            } elseif ($newStatus === 'pending_atasan') {
                $updateData['admin_status'] = 'pending';
                $updateData['atasan_status'] = 'pending';
            } elseif ($newStatus === 'pending_admin') {
                $updateData['admin_status'] = 'pending';
            } elseif ($newStatus === 'unpaid') {
                $updateData['admin_status'] = 'approved';
            }

            // Recovery Unpaid -> Disetujui via edit admin.
            // SEKARANG tidak menghapus isi laporan/live_location: ini jadi "rem darurat"
            // untuk laporan yang menggantung (WFH kena mark-unpaid saat laporan masih
            // diproses) — status kembali Disetujui, laporan tetap utuh lalu bisa
            // disetujui/ditolak atasan & HR lewat tombol biasa.
            if ($oldStatus === 'unpaid' && $newStatus === 'approved') {
                // (sengaja tanpa reset isi laporan)
            }
        }

        // ---- Status LAPORAN (field "Status Laporan" terpisah di modal edit) ----
        $oldLaporanStatus = $wfh->laporan_status instanceof WfhStatus
            ? $wfh->laporan_status->value
            : $wfh->laporan_status;
        $newLaporanStatus = $oldLaporanStatus;
        $laporanStatusChanged = false;
        $laporanDiReset = $laporanDiReset ?? false;
        // Jika blok reset baru berjalan ATAU yang dipilih nilai khusus
        // (Unpaid/Upload Laporan), kolom laporan_status tidak ditulis
        // (reset menang) supaya tidak muncul laporan kosong yang ber-status.
        if ($request->has('laporan_status') && ! $laporanDiReset && ! $statusDariDropdownLaporan) {
            $newLaporanStatus = $inputLaporan;
            if ($newLaporanStatus !== $oldLaporanStatus) {
                $laporanStatusChanged = true;
                $updateData['laporan_status'] = $newLaporanStatus;
                if ($newLaporanStatus === 'approved') {
                    $updateData['laporan_admin_status'] = 'approved';
                    if (empty($updateData['laporan_approved_at'] ?? $wfh->laporan_approved_at)) {
                        $updateData['laporan_approved_at'] = now('Asia/Jakarta');
                    }
                } elseif ($newLaporanStatus === 'rejected') {
                    $updateData['laporan_admin_status'] = 'rejected';
                } elseif ($newLaporanStatus === 'pending_atasan') {
                    // Pastikan ada atasan yang bisa memproses (anti nyangkut).
                    $updateData['laporan_atasan_nik'] = $wfh->laporan_atasan_nik ?? $wfh->atasan_nik;
                    $updateData['laporan_atasan_status'] = 'pending';
                    $updateData['laporan_admin_status'] = 'pending';
                } elseif ($newLaporanStatus === 'pending_admin') {
                    $updateData['laporan_admin_status'] = 'pending';
                } else {
                    // Dikosongkan ("— Belum Ada Laporan"): reset rantai status laporan saja.
                    $updateData['laporan_atasan_status'] = null;
                    $updateData['laporan_admin_status'] = null;
                    $updateData['laporan_approved_at'] = null;
                }
            }
        }

        $wfh->update($updateData);

        if ($wfh->wasChanged(['tgl_wfh', 'deskripsi_pekerjaan', 'keterangan'])) {
            app(\App\Services\WfhService::class)->regenerateFormPdf($wfh->fresh());
        }

        if ($oldStatus !== $newStatus) {
            $karyawan = \App\Models\Karyawan::where('nik', $wfh->nik)->first();
            if ($karyawan) {
                $statusNotification = new \App\Notifications\WfhStatusChanged($wfh, $oldStatus, $newStatus);
                $karyawan->notify($statusNotification);

                // Web Push memakai kalimat yang sama dengan notifikasi database.
                app(\App\Services\Shared\WebPushService::class)->send(
                    $wfh->nik,
                    'Status WFH',
                    (string) ($statusNotification->toDatabase($karyawan)['message'] ?? ''),
                    '/wfh',
                    'wfh-status-' . $wfh->id
                );
            }
            cache()->forget('pending_wfh_count');
            cache()->forget('pending_wfh_admin_count');
        }

        if ($laporanStatusChanged) {
            $karyawanLaporan = \App\Models\Karyawan::where('nik', $wfh->nik)->first();
            if ($karyawanLaporan) {
                $tglWfhL = is_string($wfh->tgl_wfh) ? $wfh->tgl_wfh : $wfh->tgl_wfh->format('d M Y');
                $laporanLabels = [
                    'pending_atasan' => 'Persetujuan Laporan Atasan',
                    'pending_admin' => 'Persetujuan Laporan HR',
                    'approved' => 'Laporan Disetujui',
                    'rejected' => 'Laporan Ditolak',
                ];
                $labelBaru = $newLaporanStatus ? ($laporanLabels[$newLaporanStatus] ?? $newLaporanStatus) : 'Belum Ada Laporan';
                $pesanLaporan = 'Status laporan WFH tanggal ' . $tglWfhL . ' diubah oleh HR menjadi "' . $labelBaru . '".';
                $notifLaporan = new \App\Notifications\WfhStatusChanged(
                    $wfh,
                    (string) ($oldLaporanStatus ?? ''),
                    (string) ($newLaporanStatus ?? ''),
                    $pesanLaporan
                );
                $karyawanLaporan->notify($notifLaporan);

                app(\App\Services\Shared\WebPushService::class)->send(
                    $wfh->nik,
                    'Status Laporan WFH',
                    $pesanLaporan,
                    '/wfh',
                    'wfh-laporan-status-' . $wfh->id
                );
            }
            cache()->forget('pending_wfh_admin_count');
            cache()->forget('pending_laporan_admin_count');
        }

        return redirect()->back()->with('success', 'Data WFH berhasil diperbarui');
    }
}
