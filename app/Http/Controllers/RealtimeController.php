<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Models\Wfh;
use App\Models\Presensi;
use App\Models\Unitperusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RealtimeController extends Controller
{
    public function admin(Request $request)
    {
        $pendingWfh = Wfh::where('status', 'pending_admin')->count();
        $pendingLaporan = Wfh::where('laporan_status', 'pending_admin')->count();
        $pendingLembur = \App\Models\Lembur::where('status', 'pending_admin')->count();
        $pendingLaporanLembur = \App\Models\Lembur::where('laporan_status', 'pending_admin')->count();
        $pendingIzin = \App\Models\Izin::where('status', 'pending_admin')->count();
        $pendingCuti = \App\Models\Cuti::where('status', \App\Enums\CutiStatus::PendingAdmin->value)->count();

        $payload = [
            'pending_wfh' => $pendingWfh,
            'pending_laporan' => $pendingLaporan,
            'pending_lembur' => $pendingLembur,
            'pending_laporan_lembur' => $pendingLaporanLembur,
            'pending_izin' => $pendingIzin,
            'pending_cuti' => $pendingCuti,
            'total_pending' => $pendingWfh + $pendingLaporan + $pendingLembur + $pendingLaporanLembur + $pendingIzin + $pendingCuti,
        ];

        // Angka chip "state approval" di halaman panel — hanya dihitung saat diminta
        // (polling layout mengirim ?state_counts=1 hanya ketika halaman punya chip).
        if ($request->filled('state_counts')) {
            $payload['state_counts'] = [
                'wfh-pengajuan_atasan' => Wfh::where('status', 'pending_atasan')->count(),
                'wfh-pengajuan_hr' => $pendingWfh,
                'wfh-laporan_atasan' => Wfh::where('laporan_status', 'pending_atasan')->count(),
                'wfh-laporan_hr' => $pendingLaporan,
                'lembur-pengajuan_atasan' => \App\Models\Lembur::where('status', 'pending_atasan')->count(),
                'lembur-pengajuan_hr' => $pendingLembur,
                'lembur-laporan_atasan' => \App\Models\Lembur::where('laporan_status', 'pending_atasan')->count(),
                'lembur-laporan_hr' => $pendingLaporanLembur,
                'izin-pengajuan_atasan' => \App\Models\Izin::where('status', 'pending_atasan')->count(),
                'izin-pengajuan_hr' => $pendingIzin,
                'cuti-pengajuan_hr' => \App\Models\Cuti::where('status', \App\Enums\CutiStatus::PendingAdmin->value)->count(),
            ];
        }

        return response()->json($payload);
    }

    public function adminWfhCheck(Request $request)
    {
        $lastId = is_numeric($request->last_id) ? (int) $request->last_id : 0;
        $lastCheck = $request->last_check
            ? \Carbon\Carbon::parse($request->last_check)->tz('Asia/Jakarta')->subSecond()
            : now('Asia/Jakarta')->subSeconds(10);

        $stats = Wfh::selectRaw('
            MAX(id) as latest_id,
            SUM(CASE WHEN id > ? THEN 1 ELSE 0 END) as new_count,
            SUM(CASE WHEN dikirim_tanggal > ? OR updated_at > ? THEN 1 ELSE 0 END) as updated_count
        ')->setBindings([$lastId, $lastCheck, $lastCheck])->first();

        return response()->json([
            'new_data' => $lastId > 0 && ($stats->new_count ?? 0) > 0,
            'updated_data' => ($stats->updated_count ?? 0) > 0,
            'latest_id' => $stats->latest_id ?? 0,
        ]);
    }

    public function adminWfhData(Request $request)
    {
        $query = Wfh::with(['karyawan.unitperusahaan', 'atasan']);

        if (!empty($request->nama_karyawan)) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('nama_lengkap', 'like', '%' . $request->nama_karyawan . '%');
            });
        }
        if (!empty($request->unit)) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('unit', $request->unit);
            });
        }
        if (!empty($request->tanggal)) {
            $query->where('tgl_wfh', $request->tanggal);
        }
        if (!empty($request->status)) {
            $query->where('status', $request->status);
        }
        if (!empty($request->laporan_status)) {
            $query->where('laporan_status', $request->laporan_status);
        }

        $datawfh = $query->orderBy('tgl_wfh', 'desc')->paginate(10)->withQueryString();
        $html = view('admin.wfh._rows', compact('datawfh'))->render();
        $pagination = $datawfh->setPath('/panel/wfh')->appends($request->query())->links()->render();

        return response()->json([
            'html' => $html,
            'pagination' => $pagination,
            'total' => $datawfh->total(),
        ]);
    }

    public function adminLemburCheck(Request $request)
    {
        $lastId = is_numeric($request->last_id) ? (int) $request->last_id : 0;
        $lastCheck = $request->last_check
            ? \Carbon\Carbon::parse($request->last_check)->tz('Asia/Jakarta')->subSecond()
            : now('Asia/Jakarta')->subSeconds(10);

        $stats = \App\Models\Lembur::selectRaw('
            MAX(id) as latest_id,
            SUM(CASE WHEN id > ? THEN 1 ELSE 0 END) as new_count,
            SUM(CASE WHEN dikirim_tanggal > ? OR updated_at > ? THEN 1 ELSE 0 END) as updated_count
        ')->setBindings([$lastId, $lastCheck, $lastCheck])->first();

        return response()->json([
            'new_data' => ($stats->new_count ?? 0) > 0,
            'updated_data' => ($stats->updated_count ?? 0) > 0,
            'latest_id' => $stats->latest_id ?? 0,
        ]);
    }

    public function adminLemburData(Request $request)
    {
        $query = \App\Models\Lembur::with(['karyawan.unitperusahaan', 'atasan']);

        if (!empty($request->nama_karyawan)) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('nama_lengkap', 'like', '%' . $request->nama_karyawan . '%');
            });
        }
        if (!empty($request->unit)) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('unit', $request->unit);
            });
        }
        if (!empty($request->tanggal)) {
            $query->where('tgl_lembur', $request->tanggal);
        }
        if (!empty($request->status)) {
            $query->where('status', $request->status);
        }
        if (!empty($request->laporan_status)) {
            $query->where('laporan_status', $request->laporan_status);
        }

        $datalembur = $query->orderBy('tgl_lembur', 'desc')->paginate(10)->withQueryString();
        $html = view('admin.lembur._rows', compact('datalembur'))->render();
        $pagination = $datalembur->setPath('/panel/lembur')->appends($request->query())->links()->render();

        return response()->json([
            'html' => $html,
            'pagination' => $pagination,
            'total' => $datalembur->total(),
        ]);
    }

    public function adminIzinCheck(Request $request)
    {
        $lastId = is_numeric($request->last_id) ? (int) $request->last_id : 0;
        $lastCheck = $request->last_check
            ? \Carbon\Carbon::parse($request->last_check)->tz('Asia/Jakarta')->subSecond()
            : now('Asia/Jakarta')->subSeconds(10);

        $stats = \App\Models\Izin::selectRaw('
            MAX(id) as latest_id,
            SUM(CASE WHEN id > ? THEN 1 ELSE 0 END) as new_count,
            SUM(CASE WHEN dikirim_tanggal > ? OR updated_at > ? THEN 1 ELSE 0 END) as updated_count
        ')->setBindings([$lastId, $lastCheck, $lastCheck])->first();

        return response()->json([
            'new_data' => ($stats->new_count ?? 0) > 0,
            'updated_data' => ($stats->updated_count ?? 0) > 0,
            'latest_id' => $stats->latest_id ?? 0,
        ]);
    }

    public function adminIzinData(Request $request)
    {
        $query = \App\Models\Izin::with(['karyawan.unitperusahaan', 'atasan']);

        if (!empty($request->nama_karyawan)) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('nama_lengkap', 'like', '%' . $request->nama_karyawan . '%');
            });
        }
        if (!empty($request->unit)) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('unit', $request->unit);
            });
        }
        if (!empty($request->jenis_izin)) {
            $query->where('jenis_izin', $request->jenis_izin);
        }
        if (!empty($request->status)) {
            $query->where('status', $request->status);
        }
        if (!empty($request->tanggal)) {
            $query->where('tgl_izin', $request->tanggal);
        }

        $dataizin = $query->orderBy('tgl_izin', 'desc')->paginate(10)->withQueryString();
        $html = view('admin.izin._rows', compact('dataizin'))->render();
        $pagination = $dataizin->setPath('/panel/izin')->appends($request->query())->links()->render();

        return response()->json([
            'html' => $html,
            'pagination' => $pagination,
            'total' => $dataizin->total(),
        ]);
    }

    /**
     * Pemeriksaan ringan untuk polling tabel cuti (tanpa render baris):
     * apakah ada data baru/berubah sejak pemeriksaan terakhir.
     */
    public function adminCutiCheck(Request $request)
    {
        $lastId = is_numeric($request->last_id) ? (int) $request->last_id : 0;
        $lastCheck = $request->last_check
            ? \Carbon\Carbon::parse($request->last_check)->tz('Asia/Jakarta')->subSecond()
            : now('Asia/Jakarta')->subSeconds(10);

        $stats = \App\Models\Cuti::selectRaw('
            MAX(id) as latest_id,
            SUM(CASE WHEN id > ? THEN 1 ELSE 0 END) as new_count,
            SUM(CASE WHEN dikirim_tanggal > ? OR updated_at > ? THEN 1 ELSE 0 END) as updated_count
        ')->setBindings([$lastId, $lastCheck, $lastCheck])->first();

        return response()->json([
            'new_data' => ($stats->new_count ?? 0) > 0,
            'updated_data' => ($stats->updated_count ?? 0) > 0,
            'latest_id' => $stats->latest_id ?? 0,
            'pending_admin' => (int) \App\Models\Cuti::where('status', \App\Enums\CutiStatus::PendingAdmin->value)->count(),
        ]);
    }

    public function adminCutiData(Request $request)
    {
        $datacuti = app(\App\Services\CutiService::class)->getDataCutiAdmin($request);
        $html = view('admin.cuti._rows', compact('datacuti'))->render();
        $pagination = $datacuti->setPath('/panel/cuti')->appends($request->query())->links()->render();

        return response()->json([
            'html' => $html,
            'pagination' => $pagination,
            'total' => $datacuti->total(),
        ]);
    }

    public function dashboard()
    {
        $nik = Auth::guard('karyawan')->user()->nik;
        $hariini = now('Asia/Jakarta')->format('Y-m-d');
        $bulanini = (int) now('Asia/Jakarta')->format('m');
        $tahunini = now('Asia/Jakarta')->format('Y');

        $presensi = Presensi::where('nik', $nik)->where('tgl_presensi', $hariini)
            ->select('id', 'nik', 'tgl_presensi', 'jam_in', 'jam_out', 'foto_in', 'foto_out', 'terlambat')
            ->first();

        if ($presensi) {
            $tgl = $presensi->tgl_presensi instanceof \Carbon\Carbon
                ? $presensi->tgl_presensi->format('Y-m-d')
                : $presensi->tgl_presensi;
            $presensi = $presensi->toArray();
            $presensi['tgl_presensi'] = $tgl;
        }

        $rekap = [
            'hadir' => Presensi::where('nik', $nik)
                ->whereMonth('tgl_presensi', $bulanini)
                ->whereYear('tgl_presensi', $tahunini)
                ->count(),
            'wfh' => Wfh::where('nik', $nik)
                ->whereMonth('tgl_wfh', $bulanini)
                ->whereYear('tgl_wfh', $tahunini)
                ->count(),
            'lembur' => \App\Models\Lembur::where('nik', $nik)
                ->whereMonth('tgl_lembur', $bulanini)
                ->whereYear('tgl_lembur', $tahunini)
                ->count(),
            'izin' => \App\Models\Izin::where('nik', $nik)
                ->whereMonth('tgl_izin', $bulanini)
                ->whereYear('tgl_izin', $tahunini)
                ->whereIn('jenis_izin', ['tidak_masuk', 'terlambat', 'setengah_hari', 'pulang_cepat', 'sakit'])
                ->count(),
        ];

        $histori = Presensi::where('nik', $nik)
            ->whereMonth('tgl_presensi', $bulanini)
            ->whereYear('tgl_presensi', $tahunini)
            ->select('tgl_presensi', 'jam_in', 'jam_out', 'foto_in', 'foto_out', 'terlambat')
            ->orderBy('tgl_presensi', 'desc')
            ->limit(15)
            ->get()
            ->map(function ($d) {
                $tgl = $d->tgl_presensi instanceof \Carbon\Carbon
                    ? $d->tgl_presensi->format('Y-m-d')
                    : $d->tgl_presensi;
                $arr = $d->toArray();
                $arr['tgl_presensi'] = $tgl;
                return $arr;
            });

        $wfhSaya = Wfh::where('nik', $nik)
            ->where(function ($q) {
                $q->whereIn('status', ['pending_atasan', 'pending_admin', 'rejected'])
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'approved')
                            ->where(function ($q3) {
                                $q3->whereNull('laporan_deskripsi')
                                    ->orWhere('laporan_deskripsi', '')
                                    ->orWhere('laporan_status', '!=', 'approved');
                            });
                    });
            })
            ->orderBy('tgl_wfh', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($w) use ($hariini) {
                $tgl = $w->tgl_wfh instanceof \Carbon\Carbon
                    ? $w->tgl_wfh->format('Y-m-d')
                    : $w->tgl_wfh;
                $arr = $w->toArray();
                $arr['tgl_wfh'] = $tgl;
                $arr['is_today'] = ($tgl === $hariini);
                return $arr;
            });

        $karyawan = Karyawan::where('nik', $nik)->first();
        $pendingAtasan = collect();
        $pendingLaporanAtasan = collect();
        $pendingAtasanLembur = collect();
        $pendingLaporanLemburAtasan = collect();
        $pendingAtasanIzin = collect();

        if (!empty($karyawan->role_approved)) {
            $pendingAtasan = Wfh::with(['karyawan.unitperusahaan'])
                ->where('atasan_nik', $nik)
                ->where('status', 'pending_atasan')
                ->orderBy('tgl_wfh', 'desc')
                ->get()
                ->map(function ($w) {
                    $tgl = $w->tgl_wfh instanceof \Carbon\Carbon
                        ? $w->tgl_wfh->format('Y-m-d')
                        : $w->tgl_wfh;
                    $arr = $w->toArray();
                    $arr['tgl_wfh'] = $tgl;
                    return $arr;
                });

            $pendingLaporanAtasan = Wfh::with(['karyawan.unitperusahaan'])
                ->where('laporan_atasan_nik', $nik)
                ->where('laporan_status', 'pending_atasan')
                ->orderBy('tgl_wfh', 'desc')
                ->get()
                ->map(function ($w) {
                    $tgl = $w->tgl_wfh instanceof \Carbon\Carbon
                        ? $w->tgl_wfh->format('Y-m-d')
                        : $w->tgl_wfh;
                    $arr = $w->toArray();
                    $arr['tgl_wfh'] = $tgl;
                    return $arr;
                });

            $pendingAtasanLembur = \App\Models\Lembur::with(['karyawan.unitperusahaan'])
                ->where('atasan_nik', $nik)
                ->where('status', 'pending_atasan')
                ->orderBy('tgl_lembur', 'desc')
                ->get()
                ->map(function ($l) {
                    $tgl = $l->tgl_lembur instanceof \Carbon\Carbon
                        ? $l->tgl_lembur->format('Y-m-d')
                        : $l->tgl_lembur;
                    $arr = $l->toArray();
                    $arr['tgl_lembur'] = $tgl;
                    return $arr;
                });

            $pendingLaporanLemburAtasan = \App\Models\Lembur::with(['karyawan.unitperusahaan'])
                ->where('laporan_atasan_nik', $nik)
                ->where('laporan_status', 'pending_atasan')
                ->orderBy('tgl_lembur', 'desc')
                ->get()
                ->map(function ($l) {
                    $tgl = $l->tgl_lembur instanceof \Carbon\Carbon
                        ? $l->tgl_lembur->format('Y-m-d')
                        : $l->tgl_lembur;
                    $arr = $l->toArray();
                    $arr['tgl_lembur'] = $tgl;
                    return $arr;
                });

            $pendingAtasanIzin = \App\Models\Izin::with(['karyawan.unitperusahaan'])
                ->where('atasan_nik', $nik)
                ->where('status', 'pending_atasan')
                ->orderBy('tgl_izin', 'desc')
                ->get()
                ->map(function ($i) {
                    $tgl = $i->tgl_izin instanceof \Carbon\Carbon
                        ? $i->tgl_izin->format('Y-m-d')
                        : $i->tgl_izin;
                    $arr = $i->toArray();
                    $arr['tgl_izin'] = $tgl;
                    return $arr;
                });
        }

        $lemburSaya = \App\Models\Lembur::where('nik', $nik)
            ->where(function ($q) {
                $q->whereIn('status', ['pending_atasan', 'pending_admin', 'rejected', 'upload_laporan'])
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'approved')
                            ->where(function ($q3) {
                                $q3->whereNull('laporan_deskripsi')
                                    ->orWhere('laporan_deskripsi', '')
                                    ->orWhere('laporan_status', '!=', 'approved');
                            });
                    });
            })
            ->orderBy('tgl_lembur', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($l) use ($hariini) {
                $tgl = $l->tgl_lembur instanceof \Carbon\Carbon
                    ? $l->tgl_lembur->format('Y-m-d')
                    : $l->tgl_lembur;
                $arr = $l->toArray();
                $arr['tgl_lembur'] = $tgl;
                $arr['is_today'] = ($tgl === $hariini);
                return $arr;
            });

        $izinSaya = \App\Models\Izin::where('nik', $nik)
            ->whereIn('status', ['pending_atasan', 'pending_admin', 'rejected'])
            ->orderBy('tgl_izin', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($i) use ($hariini) {
                $tgl = $i->tgl_izin instanceof \Carbon\Carbon
                    ? $i->tgl_izin->format('Y-m-d')
                    : $i->tgl_izin;
                $arr = $i->toArray();
                $arr['tgl_izin'] = $tgl;
                $arr['is_today'] = ($tgl === $hariini);
                return $arr;
            });

        $notifications = $karyawan->notifications()->latest()->take(10)->get()->map(fn ($n) => [
            'id' => $n->id,
            'data' => $n->data,
            'read_at' => $n->read_at,
            'created_at' => $n->created_at->diffForHumans(),
        ]);
        $unreadCount = $karyawan->notifications()->whereNull('read_at')->count();

        return response()->json([
            'presensi' => $presensi,
            'rekap' => $rekap,
            'histori' => $histori,
            'wfhSaya' => $wfhSaya,
            'lemburSaya' => $lemburSaya,
            'izinSaya' => $izinSaya,
            'pendingAtasan' => $pendingAtasan,
            'pendingLaporanAtasan' => $pendingLaporanAtasan,
            'pendingAtasanLembur' => $pendingAtasanLembur,
            'pendingLaporanLemburAtasan' => $pendingLaporanLemburAtasan,
            'pendingAtasanIzin' => $pendingAtasanIzin,
            'notifications' => $notifications,
            'unread_count' => $unreadCount,
        ]);
    }
}
