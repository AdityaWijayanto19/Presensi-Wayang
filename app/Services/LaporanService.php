<?php

namespace App\Services;

use App\Models\Cuti;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Lembur;
use App\Models\Wfh;
use App\Models\Unitperusahaan;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

class LaporanService
{
    public const NAMA_BULAN = [
        "", "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember",
    ];

    private const NAMA_HARI = [
        1 => "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu", "Minggu",
    ];

    public static function getCutoffDates(int $bulan, int $tahun): array
    {
        $startDate = Carbon::create($tahun, $bulan, 21)->subMonth()->startOfDay();
        $endDate = Carbon::create($tahun, $bulan, 20)->endOfDay();
        return [$startDate, $endDate];
    }

    public static function getLaporanPageData(): array
    {
        $namabulan = self::NAMA_BULAN;
        $unit = Unitperusahaan::orderBy('perusahaan')->get();
        $karyawan = Karyawan::orderBy('nama_lengkap')->get();

        return compact('namabulan', 'karyawan', 'unit');
    }

    public static function cetakLaporan(Request $request)
    {
        if ($request->tipe_export === 'perusahaan') {
            $data = self::buildUnitLaporanData($request);
            if ($data instanceof \Illuminate\Http\RedirectResponse) {
                return $data;
            }
            $pdf = Pdf::loadView('admin.presensi.cetaklaporan-unit', $data);
            return $pdf->download('Laporan_Presensi_' . $data['unitData']->perusahaan . '.pdf');
        }

        $data = self::buildLaporanData($request);
        if ($data instanceof \Illuminate\Http\RedirectResponse) {
            return $data;
        }
        $pdf = Pdf::loadView('admin.presensi.cetaklaporan', $data);
        return $pdf->download('Laporan_Presensi_' . $data['karyawan']->nama_lengkap . '.pdf');
    }

    public static function previewLaporan(Request $request)
    {
        if ($request->tipe_export === 'perusahaan') {
            $data = self::buildUnitLaporanData($request);
            if ($data instanceof \Illuminate\Http\RedirectResponse) {
                return $data;
            }
            $pdf = Pdf::loadView('admin.presensi.cetaklaporan-unit', $data);
            return $pdf->stream('Laporan_Presensi_' . $data['unitData']->perusahaan . '.pdf');
        }

        $data = self::buildLaporanData($request);
        if ($data instanceof \Illuminate\Http\RedirectResponse) {
            return $data;
        }
        $pdf = Pdf::loadView('admin.presensi.cetaklaporan', $data);
        return $pdf->stream('Laporan_Presensi_' . $data['karyawan']->nama_lengkap . '.pdf');
    }

    /**
     * Baris data Excel gabungan per hari — dibangun dari builder yang SAMA
     * dengan PDF (buildLaporanData) agar isi laporan selalu konsisten.
     *
     * @return array{rows: array<int, array<string, mixed>>, nama: string, judul: string, subjudul: string}
     *         | \Illuminate\Http\RedirectResponse
     */
    public static function barisExcel(Request $request): array|\Illuminate\Http\RedirectResponse
    {
        $perPageusahaan = $request->tipe_export === 'perusahaan';

        if (empty($request->bulan) || empty($request->tahun) || empty($request->unit)) {
            return Redirect::back()->with('warning', 'Harap lengkapi seluruh filter terlebih dahulu');
        }

        $unitData = Unitperusahaan::where('unit', $request->unit)->first();
        if (!$unitData) {
            return Redirect::back()->with('warning', 'Data unit perusahaan tidak ditemukan');
        }

        if ($perPageusahaan) {
            $targets = Karyawan::where('unit', $request->unit)->orderBy('nama_lengkap')->get();
            if ($targets->isEmpty()) {
                return Redirect::back()->with('warning', 'Tidak ada karyawan di unit ini');
            }
        } else {
            $nik = $request->input('nik_laporan') ?: $request->input('nik');
            if (empty($nik)) {
                return Redirect::back()->with('warning', 'Harap lengkapi seluruh filter terlebih dahulu');
            }
            $targets = Karyawan::where('nik', $nik)->get();
            if ($targets->isEmpty()) {
                return Redirect::back()->with('warning', 'Data karyawan tidak ditemukan');
            }
        }

        $rows = [];
        foreach ($targets as $k) {
            // Panggil builder PDF untuk tiap karyawan (sinkron sumber data).
            $req = Request::create('/presensi/cetaklaporan', 'POST', array_merge($request->all(), [
                'nik' => $k->nik,
                'tipe_export' => 'karyawan',
            ]));
            $data = self::buildLaporanData($req);
            if ($data instanceof \Illuminate\Http\RedirectResponse) {
                continue;
            }

            foreach ($data['days'] as $day) {
                $p = $day['presensi'];
                $jamKerja = '-';
                if ($p && $p->jam_out != null) {
                    $menit = (strtotime($p->jam_out) - strtotime($p->jam_in)) / 60;
                    $jamKerja = round($menit / 60, 2);
                }

                $rows[] = [
                    'nik' => $k->nik,
                    'nama' => $k->nama_lengkap,
                    'unit' => $k->unitperusahaan->perusahaan ?? $k->unit,
                    'tanggal' => $day['tanggal']->format('d-m-Y'),
                    'jam_masuk' => ($p && $p->jam_in) ? substr((string) $p->jam_in, 0, 5) : '-',
                    'jam_pulang' => ($p && $p->jam_out) ? substr((string) $p->jam_out, 0, 5) : '-',
                    'jam_kerja' => $jamKerja,
                    'keterangan' => $day['keterangan'],
                ];
            }
        }

        [$startDate, $endDate] = self::getCutoffDates((int) $request->bulan, (int) $request->tahun);
        $subjudul = 'Periode ' . $startDate->format('d M Y') . ' - ' . $endDate->format('d M Y');

        return [
            'rows' => $rows,
            'nama' => $perPageusahaan
                ? $unitData->perusahaan
                : $targets->first()->nama_lengkap,
            'judul' => 'Laporan Presensi ' . ($perPageusahaan ? $unitData->perusahaan : $targets->first()->nama_lengkap),
            'subjudul' => $subjudul,
        ];
    }

    private static function buildLaporanData(Request $request): array|\Illuminate\Http\RedirectResponse
    {
        // Form laporan memakai field "nik_laporan" (hindari bentrok dengan
        // dropdown "nik" lain di halaman monitoring); tetap dukung "nik" lama.
        $nik = $request->input('nik_laporan') ?: $request->input('nik');
        $bulan = $request->bulan;
        $tahun = $request->tahun;
        $unit = $request->unit;

        if (empty($bulan) || empty($tahun) || empty($unit) || empty($nik)) {
            return Redirect::back()->with('warning', 'Harap lengkapi seluruh filter terlebih dahulu');
        }

        $namabulan = self::NAMA_BULAN;
        [$startDate, $endDate] = self::getCutoffDates((int) $bulan, (int) $tahun);

        $karyawan = Karyawan::with('unitperusahaan')
            ->where('nik', $nik)
            ->first();

        if (!$karyawan) {
            return Redirect::back()->with('warning', 'Data karyawan tidak ditemukan');
        }

        $presensi = Presensi::where('nik', $nik)
            ->whereBetween('tgl_presensi', [$startDate, $endDate])
            ->get()
            ->keyBy(fn ($item) => $item->tgl_presensi->format('Y-m-d'));

        $totalMenitKerja = 0;
        foreach ($presensi as $p) {
            if ($p->jam_out != null) {
                $awal = strtotime($p->jam_in);
                $akhir = strtotime($p->jam_out);
                $selisih = ($akhir - $awal) / 60;
                $totalMenitKerja += $selisih;
            }
        }

        $totalJamKerja = floor($totalMenitKerja / 60);
        $sisaMenitKerja = $totalMenitKerja % 60;

        // Lembur dikelompokkan per hari: total gabungan semua sesi lembur pada tanggal
        // yang sama. Total harian > 5 jam = Prorate (1x per hari, jam tidak dihitung).
        $lembur = Lembur::where('nik', $nik)
            ->where('status', 'approved')
            ->where('laporan_status', 'approved')
            ->whereBetween('tgl_lembur', [$startDate, $endDate])
            ->get()
            ->groupBy(fn ($item) => $item->tgl_lembur->format('Y-m-d'));

        $lemburHarian = [];
        $totalLembur = 0;
        $totalProrateLembur = 0;
        foreach ($lembur as $tgl => $group) {
            $harian = LemburService::summarizeDaily($group);
            $lemburHarian[$tgl] = $harian;
            if ($harian['is_prorate']) {
                $totalProrateLembur++;
            } else {
                $totalLembur += $harian['jam'];
            }
        }

        $izin = Izin::where('nik', $nik)
            ->where('status', 'approved')
            ->whereBetween('tgl_izin', [$startDate, $endDate])
            ->get()
            ->keyBy(fn ($item) => $item->tgl_izin->format('Y-m-d'));

        $wfh = Wfh::where('nik', $nik)
            ->whereIn('status', ['approved', 'rejected', 'unpaid'])
            ->whereBetween('tgl_wfh', [$startDate, $endDate])
            ->get()
            ->keyBy(fn ($item) => $item->tgl_wfh->format('Y-m-d'));

        $cutiDates = [];
        $startKey = $startDate->format('Y-m-d');
        $endKey = $endDate->format('Y-m-d');
        // Hanya cuti yang sudah disetujui yang tampil di laporan.
        foreach (Cuti::where('nik', $nik)
            ->where('status', \App\Enums\CutiStatus::Approved)
            ->get() as $cuti) {
            foreach ((array) $cuti->tanggal_cuti as $tgl) {
                $ts = strtotime($tgl);
                if ($ts === false) {
                    continue;
                }
                $key = date('Y-m-d', $ts);
                if ($key >= $startKey && $key <= $endKey) {
                    $cutiDates[$key] = true;
                }
            }
        }

        $totalWfh = $wfh->filter(fn ($item) => $item->status->value === 'approved')->count();

        $days = [];
        $cursor = $startDate->copy()->startOfDay();
        $last = $endDate->copy()->startOfDay();
        while ($cursor->lte($last)) {
            $key = $cursor->format('Y-m-d');
            $p = $presensi->get($key);
            $l = $lembur->get($key);
            $lHarian = $lemburHarian[$key] ?? null;
            $i = $izin->get($key);
            $w = $wfh->get($key);
            $isMinggu = $cursor->dayOfWeek === Carbon::SUNDAY;
            $isCuti = isset($cutiDates[$key]);

            if ($p) {
                if ($p->jam_out == null) {
                    $keterangan = 'Belum Absen Pulang';
                } elseif ($p->terlambat > 0) {
                    $keterangan = 'Terlambat ' . $p->terlambat . ' Menit';
                } else {
                    $keterangan = 'Tepat Waktu';
                }
            } elseif ($i) {
                $keterangan = $i->jenis_izin->label();
            } elseif ($w && $w->status->value === 'approved') {
                $keterangan = 'WFH';
            } elseif ($isCuti) {
                $keterangan = 'Cuti';
            } elseif ($isMinggu) {
                $keterangan = 'Libur';
            } else {
                $keterangan = 'Tidak Masuk Kerja';
            }

            $days[] = [
                'tanggal' => $cursor->copy(),
                'hari' => self::NAMA_HARI[$cursor->dayOfWeekIso],
                'is_minggu' => $isMinggu,
                'presensi' => $p,
                'lembur' => $l?->first(),
                'lembur_jam' => $lHarian && !$lHarian['is_prorate'] ? self::formatJam($lHarian['jam']) : null,
                'lembur_prorate' => (bool) ($lHarian['is_prorate'] ?? false),
                'izin' => $i,
                'wfh' => $w,
                'is_cuti' => $isCuti,
                'keterangan' => $keterangan,
            ];

            $cursor->addDay();
        }

        // Ringkasan jumlah hari cuti approved pada periode (setara kolom Total Cuti di rekap unit).
        $totalCuti = count($cutiDates);

        return compact(
            'bulan', 'tahun', 'namabulan', 'karyawan', 'days',
            'lembur', 'wfh', 'totalLembur', 'totalProrateLembur', 'totalWfh', 'totalCuti',
            'sisaMenitKerja', 'totalJamKerja', 'startDate', 'endDate'
        );
    }

    private static function formatJam(float $jam): string
    {
        $formatted = rtrim(rtrim(number_format($jam, 1, '.', ''), '0'), '.');

        return str_replace('.', ',', $formatted);
    }

    private static function buildUnitLaporanData(Request $request): array|\Illuminate\Http\RedirectResponse
    {
        $bulan = $request->bulan;
        $tahun = $request->tahun;
        $unit = $request->unit;

        if (empty($bulan) || empty($tahun) || empty($unit)) {
            return Redirect::back()->with('warning', 'Harap lengkapi seluruh filter terlebih dahulu');
        }

        $namabulan = self::NAMA_BULAN;
        [$startDate, $endDate] = self::getCutoffDates((int) $bulan, (int) $tahun);

        $unitData = Unitperusahaan::where('unit', $unit)->first();
        if (!$unitData) {
            return Redirect::back()->with('warning', 'Data unit perusahaan tidak ditemukan');
        }

        $karyawans = Karyawan::where('unit', $unit)->orderBy('nama_lengkap')->get();

        if ($karyawans->isEmpty()) {
            return Redirect::back()->with('warning', 'Tidak ada karyawan di unit ini');
        }

        $niks = $karyawans->pluck('nik');
        $startKey = $startDate->format('Y-m-d');
        $endKey = $endDate->format('Y-m-d');

        $presensis = Presensi::whereIn('nik', $niks)
            ->whereBetween('tgl_presensi', [$startDate, $endDate])
            ->get()
            ->groupBy('nik');

        $lemburs = Lembur::whereIn('nik', $niks)
            ->where('status', 'approved')
            ->where('laporan_status', 'approved')
            ->whereBetween('tgl_lembur', [$startDate, $endDate])
            ->get()
            ->groupBy('nik');

        $wfhs = Wfh::whereIn('nik', $niks)
            ->where('status', 'approved')
            ->whereBetween('tgl_wfh', [$startDate, $endDate])
            ->get()
            ->groupBy('nik');

        $wfhUnpaid = Wfh::whereIn('nik', $niks)
            ->where('status', 'unpaid')
            ->whereBetween('tgl_wfh', [$startDate, $endDate])
            ->get()
            ->groupBy('nik');

        $izinGroups = Izin::whereIn('nik', $niks)
            ->where('status', 'approved')
            ->whereBetween('tgl_izin', [$startDate, $endDate])
            ->get()
            ->groupBy('nik');

        $cutiDates = [];
        // Hanya cuti yang sudah disetujui yang tampil di rekap unit.
        foreach (Cuti::whereIn('nik', $niks)
            ->where('status', \App\Enums\CutiStatus::Approved)
            ->get() as $cuti) {
            foreach ((array) $cuti->tanggal_cuti as $tgl) {
                $ts = strtotime($tgl);
                if ($ts === false) {
                    continue;
                }
                $key = date('Y-m-d', $ts);
                if ($key >= $startKey && $key <= $endKey) {
                    $cutiDates[$cuti->nik][$key] = true;
                }
            }
        }

        $dataKaryawan = [];
        $grand = [
            'totalHadir' => 0,
            'totalMenitKerja' => 0,
            'totalLembur' => 0.0,
            'totalProrate' => 0,
            'totalWfh' => 0,
            'totalTerlambatMenit' => 0,
            'totalIzin' => 0,
            'totalSakit' => 0,
            'totalUnpaid' => 0,
            'totalCuti' => 0,
        ];

        foreach ($karyawans as $k) {
            $nikCuti = $cutiDates[$k->nik] ?? [];
            $isCutiDate = fn (string $key): bool => isset($nikCuti[$key]);

            $totalHadir = 0;
            $totalMenitKerja = 0;
            $totalTerlambatMenit = 0;

            foreach ($presensis->get($k->nik, collect()) as $p) {
                if ($isCutiDate($p->tgl_presensi->format('Y-m-d'))) {
                    continue;
                }

                $totalHadir++;
                $totalTerlambatMenit += (int) $p->terlambat;

                if ($p->jam_out != null) {
                    $awal = strtotime($p->jam_in);
                    $akhir = strtotime($p->jam_out);
                    $selisih = ($akhir - $awal) / 60;
                    $totalMenitKerja += $selisih;
                }
            }

            $totalJamKerja = floor($totalMenitKerja / 60);
            $sisaMenitKerja = $totalMenitKerja % 60;

            // Rekap lembur per hari: total gabungan semua sesi pada tanggal yang sama.
            // Total harian > 5 jam = 1x Prorate, jam hari itu tidak dihitung.
            $totalLembur = 0;
            $totalProrate = 0;
            $lemburPerHari = $lemburs->get($k->nik, collect())
                ->groupBy(fn ($item) => $item->tgl_lembur->format('Y-m-d'));
            foreach ($lemburPerHari as $group) {
                $harian = LemburService::summarizeDaily($group);
                if ($harian['is_prorate']) {
                    $totalProrate++;
                } else {
                    $totalLembur += $harian['jam'];
                }
            }

            $totalWfh = $wfhs->get($k->nik, collect())->count();
            $totalUnpaid = $wfhUnpaid->get($k->nik, collect())->count();

            $totalIzin = 0;
            $totalSakit = 0;
            foreach ($izinGroups->get($k->nik, collect()) as $item) {
                if ($item->jenis_izin->value === 'sakit') {
                    $totalSakit++;
                } else {
                    $totalIzin++;
                }
            }

            $totalCuti = count($nikCuti);

            $dataKaryawan[] = [
                'nik' => $k->nik,
                'nama_lengkap' => $k->nama_lengkap,
                'jabatan' => $k->jabatan,
                'totalHadir' => $totalHadir,
                'totalJamKerja' => $totalJamKerja,
                'sisaMenitKerja' => $sisaMenitKerja,
                'totalLembur' => $totalLembur,
                'totalProrate' => $totalProrate,
                'totalWfh' => $totalWfh,
                'totalTerlambatMenit' => $totalTerlambatMenit,
                'totalIzin' => $totalIzin,
                'totalSakit' => $totalSakit,
                'totalUnpaid' => $totalUnpaid,
                'totalCuti' => $totalCuti,
            ];

            $grand['totalHadir'] += $totalHadir;
            $grand['totalMenitKerja'] += $totalMenitKerja;
            $grand['totalLembur'] += $totalLembur;
            $grand['totalProrate'] += $totalProrate;
            $grand['totalWfh'] += $totalWfh;
            $grand['totalTerlambatMenit'] += $totalTerlambatMenit;
            $grand['totalIzin'] += $totalIzin;
            $grand['totalSakit'] += $totalSakit;
            $grand['totalUnpaid'] += $totalUnpaid;
            $grand['totalCuti'] += $totalCuti;
        }

        $grandTotal = [
            'totalHadir' => $grand['totalHadir'],
            'totalJamKerja' => (int) floor($grand['totalMenitKerja'] / 60),
            'sisaMenitKerja' => (int) ($grand['totalMenitKerja'] % 60),
            'totalLembur' => $grand['totalLembur'],
            'totalProrate' => $grand['totalProrate'],
            'totalWfh' => $grand['totalWfh'],
            'totalTerlambatMenit' => $grand['totalTerlambatMenit'],
            'totalIzin' => $grand['totalIzin'],
            'totalSakit' => $grand['totalSakit'],
            'totalUnpaid' => $grand['totalUnpaid'],
            'totalCuti' => $grand['totalCuti'],
        ];

        return compact(
            'namabulan', 'bulan', 'tahun', 'unitData', 'dataKaryawan', 'grandTotal',
            'startDate', 'endDate'
        );
    }
}
