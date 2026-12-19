<?php

namespace App\Services;

use App\Enums\Jabatan;
use App\Enums\LemburStatus;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\Presensi;
use App\Models\Unitperusahaan;
use App\Services\Shared\PdfService;
use App\Services\Shared\WebPushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class LemburService
{
    public function __construct(
        private PdfService $pdf,
        private WebPushService $push,
    ) {}

    public static function initialStatus(Karyawan $karyawan): array
    {
        if ($karyawan->role_approved === 'Direktur' || empty($karyawan->role_approved) || empty($karyawan->atasan_nik)) {
            return [
                'status' => LemburStatus::PendingAdmin->value,
                'atasan_status' => 'pending',
                'admin_status' => 'pending',
            ];
        }
        return [
            'status' => LemburStatus::PendingAtasan->value,
            'atasan_status' => 'pending',
            'admin_status' => 'pending',
        ];
    }

    /**
     * Status awal laporan saat pertama dikirim.
     *
     * @param bool $lewatiAtasan true untuk pengiriman lewat jalur status "upload_laporan":
     *                           laporan langsung ke antrean super_admin (pending_admin) tanpa
     *                           melibatkan atasan. laporan_atasan_status 'approved' menandai
     *                           tahap atasan terlewat — pasangan laporan_atasan_nik = null
     *                           yang diset di storeLaporanLembur.
     */
    public static function initialLaporanStatus(Karyawan $karyawan, bool $lewatiAtasan = false): array
    {
        if ($lewatiAtasan) {
            return [
                'laporan_status' => LemburStatus::PendingAdmin->value,
                'laporan_atasan_status' => 'approved',
                'laporan_admin_status' => 'pending',
            ];
        }

        if ($karyawan->role_approved === 'Direktur' || empty($karyawan->role_approved) || empty($karyawan->atasan_nik)) {
            return [
                'laporan_status' => LemburStatus::PendingAdmin->value,
                'laporan_atasan_status' => 'pending',
                'laporan_admin_status' => 'pending',
            ];
        }
        return [
            'laporan_status' => LemburStatus::PendingAtasan->value,
            'laporan_atasan_status' => 'pending',
            'laporan_admin_status' => 'pending',
        ];
    }

    public static function determineAtasanNik(Karyawan $karyawan): ?string
    {
        if ($karyawan->role_approved === 'Direktur' || empty($karyawan->role_approved) || empty($karyawan->atasan_nik)) {
            return null;
        }
        return $karyawan->atasan_nik;
    }

    private static function tglLembur(Lembur $lembur): string
    {
        return $lembur->tgl_lembur instanceof \Carbon\Carbon
            ? $lembur->tgl_lembur->format('Y-m-d')
            : (string) $lembur->tgl_lembur;
    }

    private static function isTanggalLemburLewat(Lembur $lembur): bool
    {
        return self::tglLembur($lembur) < now('Asia/Jakarta')->format('Y-m-d');
    }

    private static function isHariHLembur(Lembur $lembur): bool
    {
        return self::tglLembur($lembur) === now('Asia/Jakarta')->format('Y-m-d');
    }

    // Recovery HR: lembur yang di-approve ulang setelah hari-H (approved_at > tgl_lembur)
    // melewati aturan hard cutoff hari-H (pola sama dengan WFH admin recovery).
    private static function isRecoveryAdmin(Lembur $lembur): bool
    {
        if (empty($lembur->approved_at)) {
            return false;
        }
        $approvedAt = $lembur->approved_at instanceof \Carbon\Carbon
            ? $lembur->approved_at->format('Y-m-d')
            : (string) $lembur->approved_at;

        return $approvedAt !== '' && $approvedAt > self::tglLembur($lembur);
    }

    /**
     * Catat penolakan business-rule ke log. Sebelumnya penolakan hanya dikembalikan
     * ke layar sehingga penyebab submit gagal di production tidak tersimpan di mana pun.
     */
    private static function logTolakan(string $alasan, ?int $id = null, ?string $nik = null, array $context = []): void
    {
        Log::warning('Lembur ditolak: ' . $alasan, array_merge([
            'lembur_id' => $id,
            'nik' => $nik,
        ], $context));
    }

    // ======================================================================
    // Kalkulasi harian (gabungan maksimal 2 sesi lembur pada 1 tanggal)
    // ======================================================================

    /**
     * Total menit efektif 1 record: pakai durasi_jam (dibulatkan ke kelipatan 30 menit
     * saat foto selesai) sebagai sumber resmi supaya tabel admin, PDF laporan, cetak
     * laporan lembur, dan rekap presensi menampilkan akumulasi yang sama.
     * Fallback ke durasi_menit (mentah) hanya untuk data lama yang durasi_jam-nya masih 0.
     */
    private static function menitRecord(object $lembur): int
    {
        if (!empty($lembur->durasi_jam)) {
            return (int) round(((float) $lembur->durasi_jam) * 60);
        }

        return (int) ($lembur->durasi_menit ?? 0);
    }

    /**
     * Kalkulasi gabungan 1 tanggal: total menit/jam semua sesi + penanda Prorate.
     * Aturan: total > 5 jam dalam sehari = Prorate (1x prorate per hari,
     * jamnya tidak dihitung ke total lembur di rekap/laporan).
     */
    public static function summarizeDaily(iterable $lemburs): array
    {
        $totalMenit = 0;
        $jumlah = 0;

        foreach ($lemburs as $lembur) {
            $totalMenit += self::menitRecord($lembur);
            $jumlah++;
        }

        $jam = $totalMenit / 60;
        $isProrate = $jam > Lembur::BATAS_PRORATE_JAM;

        return [
            'menit' => $totalMenit,
            'jam' => $jam,
            'is_prorate' => $isProrate,
            'jumlah' => $jumlah,
            'formatted' => $totalMenit <= 0
                ? null
                : ($isProrate ? 'prorate' : Lembur::formatJam($jam)),
        ];
    }

    /**
     * Kalkulasi harian untuk 1 karyawan pada 1 tanggal (dipakai PDF laporan, form, dll).
     * Hanya sesi dengan pengajuan disetujui yang dihitung (pending/ditolak tidak).
     */
    public static function dailySummaryFor(Lembur $lembur): array
    {
        $rows = Lembur::where('nik', $lembur->nik)
            ->where('tgl_lembur', self::tglLembur($lembur))
            ->whereIn('status', [LemburStatus::Approved->value, LemburStatus::UploadLaporan->value])
            ->get(['id', 'nik', 'tgl_lembur', 'durasi_menit', 'durasi_jam']);

        return self::summarizeDaily($rows);
    }

    /**
     * Ringkasan rencana lembur (pakai durasi_jam rencana) untuk 1 karyawan pada 1 tanggal.
     * Dipakai form pengajuan untuk menampilkan info total rencana hari itu.
     */
    public static function plannedSummary(string $nik, string $tglLembur): array
    {
        $rows = Lembur::where('nik', $nik)
            ->where('tgl_lembur', $tglLembur)
            ->get(['id', 'nik', 'tgl_lembur', 'durasi_menit', 'durasi_jam']);

        return self::summarizeDaily($rows);
    }

    /**
     * Anotasi total harian untuk 1 record: query sibling sesi pada tanggal yang sama.
     */
    public static function attachDailySummaryFor(Lembur $lembur): array
    {
        $summary = self::dailySummaryFor($lembur);

        $lembur->setAttribute('durasi_harian_menit', $summary['menit']);
        $lembur->setAttribute('durasi_harian_jam', $summary['jam']);
        $lembur->setAttribute('durasi_harian_formatted', $summary['formatted']);
        $lembur->setAttribute('is_prorate_harian', $summary['is_prorate']);
        $lembur->setAttribute('jumlah_sesi_harian', $summary['jumlah']);

        return $summary;
    }

    /**
     * Anotasi total harian ke collection lembur (per nik+tanggal).
     * Kalkulasi diambil dari DB (semua sesi pada tanggal tersebut, termasuk yang
     * tidak ada di collection) supaya total harian akurat walau collection ter-filter.
     * Set attribute: durasi_harian_menit, durasi_harian_jam, durasi_harian_formatted,
     * is_prorate_harian, jumlah_sesi_harian.
     */
    public static function attachDailyTotals(iterable $lemburs): void
    {
        $keys = [];
        foreach ($lemburs as $lembur) {
            $keys[$lembur->nik . '|' . self::tglLembur($lembur)] = ['nik' => $lembur->nik, 'tgl' => self::tglLembur($lembur)];
        }

        if (empty($keys)) {
            return;
        }

        // Ambil semua sesi pada tanggal-tanggal tersebut dari DB.
        $rows = Lembur::where(function ($q) use ($keys) {
            foreach ($keys as $info) {
                $q->orWhere(fn ($sub) => $sub->where('nik', $info['nik'])->where('tgl_lembur', $info['tgl']));
            }
        })->get(['id', 'nik', 'tgl_lembur', 'status', 'durasi_menit', 'durasi_jam']);

        $perHari = [];
        foreach ($rows as $row) {
            $perHari[$row->nik . '|' . self::tglLembur($row)][] = $row;
        }

        foreach ($lemburs as $lembur) {
            $key = $lembur->nik . '|' . self::tglLembur($lembur);
            $group = $perHari[$key] ?? [$lembur];

            // Total harian hanya menghitung sesi dengan pengajuan disetujui
            // (termasuk status jembatan upload_laporan yang masih "disetujui" fungsinya).
            // Kalau tidak ada (mis. semua pending/ditolak), pakai seluruh sesi di grup.
            $statusYangDihitung = [LemburStatus::Approved->value, LemburStatus::UploadLaporan->value];
            $disetujui = array_values(array_filter(
                $group,
                fn ($l) => in_array(
                    $l->status instanceof LemburStatus ? $l->status->value : $l->status,
                    $statusYangDihitung,
                    true
                )
            ));
            $summary = self::summarizeDaily($disetujui ?: $group);

            $lembur->setAttribute('durasi_harian_menit', $summary['menit']);
            $lembur->setAttribute('durasi_harian_jam', $summary['jam']);
            $lembur->setAttribute('durasi_harian_formatted', $summary['formatted']);
            $lembur->setAttribute('is_prorate_harian', $summary['is_prorate']);
            $lembur->setAttribute('jumlah_sesi_harian', $summary['jumlah']);
        }
    }

    public function canSubmit(Karyawan $karyawan, ?string $tglLembur = null): array
    {
        $hariIni = now('Asia/Jakarta')->format('Y-m-d');
        $besok = now('Asia/Jakarta')->addDay()->format('Y-m-d');
        $tgl = $tglLembur ?? $hariIni;

        // Pengajuan hanya boleh current day (hari ini) atau next day (besok). Backday dilarang.
        if (!in_array($tgl, [$hariIni, $besok], true)) {
            return ['can' => false, 'message' => 'Pengajuan lembur hanya bisa untuk hari ini atau besok. Tanggal lampau tidak diperkenankan.'];
        }

        $jml = Lembur::where('nik', $karyawan->nik)
            ->where('tgl_lembur', $tgl)
            ->count();
        if ($jml >= Lembur::MAKS_PER_HARI) {
            return ['can' => false, 'message' => $tgl === $hariIni
                ? 'Anda sudah mengajukan lembur ' . Lembur::MAKS_PER_HARI . 'x hari ini.'
                : 'Anda sudah mengajukan lembur ' . Lembur::MAKS_PER_HARI . 'x pada tanggal tersebut.'];
        }

        // Syarat absen pulang + window jam hanya berlaku untuk pengajuan current day.
        // Pengajuan next day bebas kapan saja (belum ada presensi untuk besok).
        if ($tgl !== $hariIni) {
            return ['can' => true];
        }

        $jamSekarang = now('Asia/Jakarta');
        $jam = (int) $jamSekarang->format('H');
        $menit = (int) $jamSekarang->format('i');
        $totalMenit = $jam * 60 + $menit;

        // Syarat di atas: sudah absen pulang hari ini (kecuali tanpa data presensi hari ini)
        // 00:01 - 17:30 = window pagi
        // 18:00 - 23:59 = window malam
        // 17:31 - 17:59 = GAP, tidak boleh mengajukan
        // 00:00 = tidak ada lembur (reset harian)
        $dalamWindowPagi = ($totalMenit >= 1 && $totalMenit <= 1050);   // 00:01 - 17:30
        $dalamWindowMalam = ($totalMenit >= 1080 && $totalMenit <= 1439); // 18:00 - 23:59

        if (!$dalamWindowPagi && !$dalamWindowMalam) {
            return ['can' => false, 'message' => 'Pengajuan lembur hanya bisa dilakukan pada pukul 00:01-17:30 atau 18:00-23:59.'];
        }

        return ['can' => true];
    }

    // Riwayat karyawan hanya menampilkan data FINAL:
    // pengajuan ditolak, unpaid, laporan disetujui, atau laporan ditolak.
    // Data in-progress (pending pengajuan, approved belum kirim laporan,
    // laporan menunggu approval atasan/HR) tampil di dashboard "Lembur Saya".
    public function getLemburHistory(string $nik)
    {
        $data = Lembur::with('atasan')
            ->where('nik', $nik)
            ->where(function ($q) {
                $q->where('status', LemburStatus::Rejected->value)
                  ->orWhere('status', LemburStatus::Unpaid->value)
                  ->orWhere('laporan_status', LemburStatus::Approved->value)
                  ->orWhere('laporan_status', LemburStatus::Rejected->value);
            })
            ->orderBy('tgl_lembur', 'desc')
            ->get();

        self::attachDailyTotals($data);

        return $data;
    }

    public function getDataLemburAdmin(Request $request): array
    {
        $query = Lembur::with(['karyawan.unitperusahaan', 'atasan']);

        if (!empty($request->nama_karyawan)) {
            $safeNama = addcslashes($request->nama_karyawan, '%_');
            $query->whereHas('karyawan', function ($q) use ($safeNama) {
                $q->where('nama_lengkap', 'like', '%' . $safeNama . '%');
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
        self::attachDailyTotals($datalembur);
        $unitperusahaan = Unitperusahaan::orderBy('unit')->get();
        $pendingLemburAdmin = Lembur::where('status', LemburStatus::PendingAdmin->value)->count();
        $pendingLaporanAdmin = Lembur::where('laporan_status', LemburStatus::PendingAdmin->value)->count();

        // 4 state approval: pengajuan (atasan/HR) + laporan (atasan/HR)
        $pendingPengajuanAtasan = Lembur::where('status', LemburStatus::PendingAtasan->value)->count();
        $pendingPengajuanHr = $pendingLemburAdmin;
        $pendingLaporanAtasan = Lembur::where('laporan_status', LemburStatus::PendingAtasan->value)->count();
        $pendingLaporanHr = $pendingLaporanAdmin;

        return compact('datalembur', 'unitperusahaan', 'pendingLemburAdmin', 'pendingLaporanAdmin', 'pendingPengajuanAtasan', 'pendingPengajuanHr', 'pendingLaporanAtasan', 'pendingLaporanHr');
    }

    public function storePengajuan(Request $request, Karyawan $karyawan): array
    {
        $nik = $karyawan->nik;
        $karyawanFresh = Karyawan::with('unitperusahaan')->where('nik', $nik)->first();

        $tglLembur = $request->tgl_lembur ?? now('Asia/Jakarta')->format('Y-m-d');

        $canSubmit = $this->canSubmit($karyawanFresh, $tglLembur);
        if (!$canSubmit['can']) {
            self::logTolakan('storePengajuan: ' . $canSubmit['message'], null, $nik, ['tgl_lembur' => $tglLembur, 'durasi_jam' => $request->durasi_jam]);
            return ['success' => false, 'message' => $canSubmit['message']];
        }

        $atasanNik = self::determineAtasanNik($karyawanFresh);
        $jabatan = $karyawanFresh->jabatan instanceof Jabatan ? $karyawanFresh->jabatan->value : $karyawanFresh->jabatan;
        $posisi = $karyawanFresh->posisi;
        $perusahaan = $karyawanFresh->unitperusahaan?->perusahaan ?? '-';
        $atasan = $atasanNik ? Karyawan::where('nik', $atasanNik)->first() : null;

        $initial = self::initialStatus($karyawanFresh);

        $isProrate = $request->durasi_jam === 'prorate';
        $durasiJam = $isProrate ? 5.5 : (float) $request->durasi_jam;
        $jamMulai = $request->jam_mulai;

        // Jam mulai bebas menit (format HH:MM dijamin StoreLemburRequest date_format:H:i),
        // mis. 18:45. Rencana jam selesai dihitung otomatis dari jam mulai + durasi.
        $rencanaMulai = \Carbon\Carbon::parse($tglLembur . ' ' . $jamMulai);
        $rencanaSelesai = $isProrate
            ? null
            : $rencanaMulai->copy()->addMinutes((int) ($durasiJam * 60));
        // Batas akhir untuk validasi tumpang tindih: prorate (tanpa jam selesai) dianggap
        // berakhir sesuai batas durasi tersimpan (5,5 jam).
        $batasSelesai = $rencanaSelesai ?? $rencanaMulai->copy()->addMinutes((int) ($durasiJam * 60));

        $pdfData = [
            'headerSuratPath' => 'assets/img/header-surat.png',
            'nik' => $nik,
            'nama_lengkap' => $karyawanFresh->nama_lengkap,
            'jabatan' => $jabatan,
            'posisi' => $posisi ?? '-',
            'perusahaan' => $perusahaan,
            'keterangan' => $request->keterangan,
            'tgl_lembur' => $tglLembur,
            'jam_mulai' => $jamMulai,
            'jam_selesai' => $rencanaSelesai?->format('H:i') ?? 'Menyesuaikan',
            'durasi_jam' => $durasiJam,
            'is_prorate' => $isProrate,
            'nama_atasan' => $atasan?->nama_lengkap ?? '-',
            'jabatan_atasan' => $atasan?->jabatan instanceof Jabatan ? $atasan->jabatan->value : ($atasan?->jabatan ?? '-'),
        ];

        $stempelPath = $this->pdf->getStempelPath();

        DB::beginTransaction();
        try {
            $sehariIni = Lembur::where('nik', $nik)
                ->where('tgl_lembur', $tglLembur)
                ->lockForUpdate()
                ->get();

            if ($sehariIni->count() >= Lembur::MAKS_PER_HARI) {
                DB::rollBack();
                self::logTolakan('storePengajuan: melebihi ' . Lembur::MAKS_PER_HARI . 'x per hari', null, $nik, ['tgl_lembur' => $tglLembur]);
                return ['success' => false, 'message' => 'Anda sudah mengajukan lembur ' . Lembur::MAKS_PER_HARI . 'x pada tanggal tersebut!'];
            }

            // Validasi jam sesi baru tidak boleh tumpang tindih dengan sesi yang sudah ada.
            foreach ($sehariIni as $sesi) {
                if (empty($sesi->rencana_mulai)) {
                    continue;
                }
                $sesiMulai = $sesi->rencana_mulai instanceof \Carbon\Carbon
                    ? $sesi->rencana_mulai->copy()
                    : \Carbon\Carbon::parse($sesi->rencana_mulai);
                $sesiSelesai = !empty($sesi->rencana_selesai)
                    ? ($sesi->rencana_selesai instanceof \Carbon\Carbon
                        ? $sesi->rencana_selesai->copy()
                        : \Carbon\Carbon::parse($sesi->rencana_selesai))
                    : $sesiMulai->copy()->addMinutes((int) round(((float) $sesi->durasi_jam) * 60));

                if ($rencanaMulai->lt($sesiSelesai) && $batasSelesai->gt($sesiMulai)) {
                    DB::rollBack();
                    self::logTolakan('storePengajuan: tumpang tindih dengan sesi lain', null, $nik, [
                        'tgl_lembur' => $tglLembur,
                        'sesi_lama' => $sesiMulai->format('H:i') . '-' . $sesiSelesai->format('H:i'),
                        'sesi_baru' => $rencanaMulai->format('H:i') . '-' . $batasSelesai->format('H:i'),
                    ]);
                    return ['success' => false, 'message' => 'Jam lembur bertabrakan dengan sesi lembur Anda yang sudah ada pada tanggal tersebut (' . $sesiMulai->format('H:i') . ' - ' . $sesiSelesai->format('H:i') . ').'];
                }
            }

            $lembur = Lembur::create([
                'nik' => $nik,
                'tgl_lembur' => $tglLembur,
                'keterangan' => $request->keterangan,
                'durasi_jam' => $durasiJam,
                'rencana_mulai' => $rencanaMulai,
                'rencana_selesai' => $rencanaSelesai,
                'status' => $initial['status'],
                'atasan_nik' => $atasanNik,
                'atasan_status' => $initial['atasan_status'],
                'admin_status' => $initial['admin_status'],
                'dikirim_tanggal' => now('Asia/Jakarta'),
            ]);

            $pdfPath = $this->generatePdf($pdfData, $stempelPath);
            $lembur->update(['pdf_form_path' => $pdfPath]);

            if ($atasanNik) {
                try {
                    $atasanUser = Karyawan::where('nik', $atasanNik)->first();
                    if ($atasanUser) {
                        $atasanUser->notify(new \App\Notifications\LemburSubmitted($lembur, $karyawanFresh));
                        $this->push->send($atasanNik, 'Pengajuan Lembur Baru', $karyawanFresh->nama_lengkap . ' mengajukan lembur', '/dashboard', 'lembur-submitted-' . $lembur->id);
                    }
                } catch (\Exception $e) {
                    Log::warning('Lembur atasan notification failed: ' . $e->getMessage());
                }
            }

            DB::commit();
            cache()->forget('pending_lembur_count');
            cache()->forget('pending_lembur_admin_count');
            return ['success' => true, 'message' => 'Pengajuan lembur berhasil! Silahkan menunggu persetujuan.'];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('storePengajuan lembur failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal mengajukan lembur. Silakan coba lagi.'];
        }
    }

    public function deleteLembur(int $id, string $nik): array
    {
        $lembur = Lembur::where('id', $id)->where('nik', $nik)->first();
        if (!$lembur) {
            return ['success' => false, 'message' => 'Data tidak ditemukan!'];
        }

        if (!in_array($lembur->status, [LemburStatus::PendingAtasan])) {
            return ['success' => false, 'message' => 'Lembur yang sudah disetujui atau masuk ke admin tidak bisa dihapus!'];
        }

        self::deleteLemburFiles($lembur);
        $lembur->delete();
        cache()->forget('pending_lembur_count');
        cache()->forget('pending_lembur_admin_count');
        cache()->forget('pending_laporan_lembur_admin_count');

        return ['success' => true, 'message' => 'Data lembur berhasil dihapus!'];
    }

    public function deleteLemburAdmin(int $id): array
    {
        $lembur = Lembur::find($id);
        if (!$lembur) return ['success' => false, 'message' => 'Data tidak ditemukan'];

        if (!in_array($lembur->status, [LemburStatus::PendingAdmin, LemburStatus::Rejected])) {
            return ['success' => false, 'message' => 'Hanya data dengan status pending atau ditolak yang bisa dihapus!'];
        }

        DB::beginTransaction();
        try {
            self::deleteLemburFiles($lembur);
            $lembur->delete();
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('deleteLemburAdmin failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menghapus data lembur'];
        }

        cache()->forget('pending_lembur_count');
        cache()->forget('pending_lembur_admin_count');
        cache()->forget('pending_laporan_lembur_admin_count');

        return ['success' => true, 'message' => 'Data lembur berhasil dihapus!'];
    }

    public function approveLemburAtasan(int $id, Karyawan $karyawan): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->atasan_nik !== $karyawan->nik) { DB::rollBack(); return ['success' => false, 'message' => 'Anda bukan atasan untuk pengajuan ini']; }
            if ($lembur->status !== LemburStatus::PendingAtasan) { DB::rollBack(); return ['success' => false, 'message' => 'Status tidak valid']; }
            if (self::isTanggalLemburLewat($lembur)) { DB::rollBack(); return ['success' => false, 'message' => 'Tanggal lembur sudah lewat. Pengajuan ini hanya bisa ditolak.']; }

            $lembur->update([
                'atasan_status' => 'approved',
                'status' => LemburStatus::PendingAdmin->value,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('approveLemburAtasan failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menyetujui lembur'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LemburApprovedByAtasan($lembur, $karyawan));
                $this->push->send($lembur->nik, 'Lembur Disetujui', 'Lembur disetujui, menunggu Persetujuan Pengajuan HR', null, 'lembur-approved-atasan-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Lembur atasan approval notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_lembur_count');
        cache()->forget('pending_lembur_admin_count');

        return ['success' => true, 'message' => 'Lembur disetujui, diteruskan ke Admin'];
    }

    public function rejectLemburAtasan(int $id, string $rejectedReason, Karyawan $karyawan): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->atasan_nik !== $karyawan->nik) { DB::rollBack(); return ['success' => false, 'message' => 'Anda bukan atasan untuk pengajuan ini']; }
            if ($lembur->status !== LemburStatus::PendingAtasan) { DB::rollBack(); return ['success' => false, 'message' => 'Status tidak valid untuk penolakan']; }

            $lembur->update([
                'atasan_status' => 'rejected',
                'status' => LemburStatus::Rejected->value,
                'rejected_reason' => $rejectedReason,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('rejectLemburAtasan failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menolak lembur'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LemburRejected($lembur, $rejectedReason));
                $this->push->send($lembur->nik, 'Lembur Ditolak', 'Lembur ditolak: ' . $rejectedReason, null, 'lembur-rejected-atasan-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Lembur atasan rejection notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_lembur_count');
        cache()->forget('pending_lembur_admin_count');

        return ['success' => true, 'message' => 'Lembur ditolak'];
    }

    public function approveLemburAdmin(int $id): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->status !== LemburStatus::PendingAdmin) { DB::rollBack(); return ['success' => false, 'message' => 'Status tidak valid untuk persetujuan']; }
            if ($lembur->admin_status !== 'pending') { DB::rollBack(); return ['success' => false, 'message' => 'Lembur ini sudah diproses']; }
            if (self::isTanggalLemburLewat($lembur)) { DB::rollBack(); return ['success' => false, 'message' => 'Tanggal lembur sudah lewat. Pengajuan ini hanya bisa ditolak.']; }

            $lembur->update([
                'admin_status' => 'approved',
                'status' => LemburStatus::Approved->value,
                'approved_at' => now('Asia/Jakarta'),
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('approveLemburAdmin failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menyetujui lembur'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LemburApproved($lembur));
                $this->push->send($lembur->nik, 'Lembur Disetujui', 'Lembur disetujui! Silakan ambil foto dan upload laporan.', '/lembur/' . $id . '/foto', 'lembur-approved-admin-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Lembur admin approval notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_lembur_count');
        cache()->forget('pending_lembur_admin_count');

        return ['success' => true, 'message' => 'Lembur disetujui. Karyawan bisa mengambil foto dan upload laporan.'];
    }

    public function rejectLemburAdmin(int $id, string $rejectedReason): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->status !== LemburStatus::PendingAdmin) { DB::rollBack(); return ['success' => false, 'message' => 'Status tidak valid untuk penolakan']; }
            if ($lembur->admin_status !== 'pending') { DB::rollBack(); return ['success' => false, 'message' => 'Lembur ini sudah diproses']; }

            $lembur->update([
                'admin_status' => 'rejected',
                'status' => LemburStatus::Rejected->value,
                'rejected_reason' => $rejectedReason,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('rejectLemburAdmin failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menolak lembur'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LemburRejected($lembur, $rejectedReason));
                $this->push->send($lembur->nik, 'Lembur Ditolak', 'Lembur ditolak Admin', null, 'lembur-rejected-admin-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Lembur admin rejection notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_lembur_count');
        cache()->forget('pending_lembur_admin_count');

        return ['success' => true, 'message' => 'Lembur ditolak'];
    }

    public function getFotoData(int $id, string $nik): ?object
    {
        $lembur = Lembur::where('id', $id)->where('nik', $nik)->where('status', LemburStatus::Approved->value)->first();
        if (!$lembur) return null;

        $karyawan = Karyawan::where('nik', $nik)->first();
        if (!$karyawan) return null;

        if (!self::isHariHLembur($lembur) && !self::isRecoveryAdmin($lembur)) {
            return (object) ['error' => 'Foto lembur hanya bisa diambil pada tanggal lembur (' . self::tglLembur($lembur) . '). Hari ini: ' . now('Asia/Jakarta')->format('d M Y') . '.'];
        }

        self::attachDailySummaryFor($lembur);

        return (object) [
            'lembur' => $lembur,
            'karyawan' => $karyawan,
            'has_mulai' => !empty($lembur->foto_mulai),
            'has_selesai' => !empty($lembur->foto_selesai),
        ];
    }

    public function storeFoto(Request $request, int $id, string $nik): array
    {
        $lembur = Lembur::where('id', $id)->where('nik', $nik)->where('status', LemburStatus::Approved->value)->first();
        if (!$lembur) {
            self::logTolakan('storeFoto: akses ditolak (bukan milik karyawan / status bukan approved)', $id, $nik);
            return ['success' => false, 'message' => 'Akses ditolak'];
        }

        if (!self::isHariHLembur($lembur) && !self::isRecoveryAdmin($lembur)) {
            self::logTolakan('storeFoto: di luar hari-H', $id, $nik, ['tgl_lembur' => self::tglLembur($lembur)]);
            return ['success' => false, 'message' => 'Foto lembur hanya bisa diambil pada tanggal lembur (' . self::tglLembur($lembur) . ').'];
        }

        $type = $request->type;
        $fieldFoto = $type === 'mulai' ? 'foto_mulai' : 'foto_selesai';
        $fieldWaktu = $type === 'mulai' ? 'waktu_mulai' : 'waktu_selesai';

        if (!empty($lembur->{$fieldFoto})) {
            self::logTolakan('storeFoto: foto ' . $type . ' sudah ada', $id, $nik);
            return ['success' => false, 'message' => 'Foto ' . $type . ' lembur sudah ada!'];
        }

        if ($type === 'selesai') {
            if (empty($lembur->waktu_mulai)) {
                self::logTolakan('storeFoto: foto selesai sebelum foto mulai', $id, $nik);
                return ['success' => false, 'message' => 'Foto mulai belum diambil. Silakan ambil foto mulai terlebih dahulu.'];
            }
            $selisih = \Carbon\Carbon::parse($lembur->waktu_mulai)->diffInMinutes(now('Asia/Jakarta'));
            if ($selisih < 60) {
                $sisa = 60 - $selisih;
                $sisaJam = floor($sisa / 60);
                $sisaMenit = $sisa % 60;
                $sisaStr = '';
                if ($sisaJam > 0) $sisaStr .= $sisaJam . ' jam ';
                if ($sisaMenit > 0) $sisaStr .= $sisaMenit . ' menit';
                self::logTolakan('storeFoto: foto selesai kurang dari 1 jam setelah foto mulai', $id, $nik, ['selisih_menit' => $selisih]);
                return ['success' => false, 'message' => 'Foto selesai baru bisa diambil setelah 1 jam foto mulai. Sisa waktu: ' . trim($sisaStr) . '.'];
            }
        }

        $imageService = app(ImageService::class);
        // Nama file unik per record lembur (id): pola lama {nik}_{tanggal}_{type} tabrakan
        // untuk 2 sesi lembur pada tanggal yang sama — foto sesi ke-2 menimpa sesi ke-1
        // sehingga tampilan modal detail & PDF tidak sinkron.
        $namaFoto = $nik . '_' . now('Asia/Jakarta')->format('Y-m-d') . '_lembur_' . $type . '_' . $lembur->id;
        $path = $imageService->processBase64($request->image, $nik, 'lembur_' . $type, 'lembur', $namaFoto);
        if (!$path) {
            self::logTolakan('storeFoto: gagal menyimpan foto (decode/simpan file)', $id, $nik, ['type' => $type]);
            return ['success' => false, 'message' => 'Gagal menyimpan foto.'];
        }

        $fileName = basename($path);
        $updateData = [
            $fieldFoto => $fileName,
            $fieldWaktu => now('Asia/Jakarta'),
        ];

        if ($type === 'selesai' && !empty($lembur->waktu_mulai)) {
            $mulai = \Carbon\Carbon::parse($lembur->waktu_mulai);
            $selesai = now('Asia/Jakarta');
            $totalMenit = (int) $mulai->diffInMinutes($selesai);
            $jamTebulat = round($totalMenit / 30) * 30 / 60;
            $jamTebulat = max(0.5, $jamTebulat);
            $updateData['durasi_menit'] = $totalMenit;
            $updateData['durasi_jam'] = $jamTebulat;
        }

        // Klaim atomis: hanya request pertama yang berhasil mengisi field foto ini.
        // Double-submit paralel untuk type yang sama tidak lagi saling menimpa
        // (yang kalah berhenti dan file foto-nya dibersihkan).
        $claimed = Lembur::where('id', $lembur->id)
            ->whereNull($fieldFoto)
            ->update($updateData);
        if (!$claimed) {
            try { Storage::disk('public')->delete($path); } catch (\Exception $e) {
                Log::warning('storeFoto: gagal membersihkan foto yang kalah klaim: ' . $e->getMessage());
            }
            self::logTolakan('storeFoto: foto ' . $type . ' sudah terisi saat klaim', $id, $nik);
            return ['success' => false, 'message' => 'Foto ' . $type . ' lembur sudah ada!'];
        }
        $lembur->refresh();

        return ['success' => true, 'message' => 'Foto ' . $type . ' lembur berhasil disimpan!', 'type' => $type];
    }

    public function getLaporanData(int $id, string $nik, bool $isEdit = false): ?object
    {
        $lembur = Lembur::where('id', $id)->where('nik', $nik)
            ->whereIn('status', [LemburStatus::Approved->value, LemburStatus::Unpaid->value, LemburStatus::UploadLaporan->value])
            ->first();
        if (!$lembur) return null;

        if ($isEdit) {
            if ($lembur->laporan_status !== LemburStatus::Rejected) {
                return (object) ['error' => 'Laporan ini tidak dalam status ditolak.'];
            }
        } else {
            if ($lembur->laporan_status !== null) {
                return (object) ['error' => 'Laporan sudah pernah dikirim. Gunakan Edit Laporan.'];
            }
            // Jalur "upload_laporan": super_admin meminta laporan tanpa foto, jadi hard cutoff
            // hari-H dan syarat foto mulai/selesai tidak berlaku untuk status ini saja.
            $tanpaSyaratFoto = $lembur->status === LemburStatus::UploadLaporan;

            if (!$tanpaSyaratFoto && !self::isHariHLembur($lembur) && !self::isRecoveryAdmin($lembur)) {
                return (object) ['error' => 'Laporan lembur hanya bisa dikirim pada tanggal lembur (' . self::tglLembur($lembur) . '). Hari ini: ' . now('Asia/Jakarta')->format('d M Y') . '.'];
            }
            if (!$tanpaSyaratFoto && (empty($lembur->foto_mulai) || empty($lembur->foto_selesai))) {
                return (object) ['error' => 'Anda harus mengambil foto mulai dan selesai lembur terlebih dahulu.'];
            }
        }

        $karyawan = Karyawan::where('nik', $nik)->first();
        if (!$karyawan) return null;

        $durasiFormatted = $lembur->durasi_formatted;
        $harian = self::attachDailySummaryFor($lembur);

        return (object) [
            'lembur' => $lembur,
            'karyawan' => $karyawan,
            'durasi_formatted' => $durasiFormatted,
            'durasi_harian_formatted' => $harian['formatted'],
            'is_prorate_harian' => $harian['is_prorate'],
            'jumlah_sesi_harian' => $harian['jumlah'],
        ];
    }

    /**
     * Data standar untuk blade laporan lembur (admin.presensi.laporan-lembur-pdf).
     * Dipakai oleh storeLaporanLembur & cetak laporan gabungan agar hasilnya identik.
     */
    public static function buildLaporanPdfData(Lembur $lembur): array
    {
        $karyawan = $lembur->karyawan ?? Karyawan::where('nik', $lembur->nik)->first();
        if (!$karyawan) {
            return [];
        }

        $atasanNik = $lembur->laporan_atasan_nik;
        $atasan = $atasanNik ? Karyawan::where('nik', $atasanNik)->first() : null;

        $jabatan = $karyawan->jabatan instanceof Jabatan ? $karyawan->jabatan->value : $karyawan->jabatan;
        $perusahaan = Unitperusahaan::where('unit', $karyawan->unit)->value('perusahaan') ?? '-';

        $harian = self::dailySummaryFor($lembur);

        return [
            'headerSuratPath' => 'assets/img/header-surat.png',
            'nik' => $lembur->nik,
            'nama_lengkap' => $karyawan->nama_lengkap,
            'jabatan' => $jabatan,
            'posisi' => $karyawan->posisi ?? '-',
            'perusahaan' => $perusahaan,
            'tgl_lembur' => $lembur->tgl_lembur,
            'keterangan' => $lembur->keterangan ?? '-',
            'jam_mulai' => $lembur->waktu_mulai instanceof \Carbon\Carbon
                ? $lembur->waktu_mulai->format('H:i')
                : '-',
            'jam_selesai' => $lembur->waktu_selesai instanceof \Carbon\Carbon
                ? $lembur->waktu_selesai->format('H:i')
                : '-',
            'durasi' => $lembur->durasi_formatted ?? '-',
            'durasi_harian' => $harian['formatted'] ?? '-',
            'is_prorate_harian' => $harian['is_prorate'],
            'jumlah_sesi_harian' => $harian['jumlah'],
            'deskripsi_pekerjaan' => $lembur->laporan_deskripsi ?? '-',
            'laporan_images' => $lembur->laporan_images ?? [],
            'foto_mulai' => $lembur->foto_mulai,
            'foto_selesai' => $lembur->foto_selesai,
            'nama_atasan' => $atasan?->nama_lengkap ?? '-',
            'jabatan_atasan' => $atasan?->jabatan instanceof Jabatan
                ? $atasan->jabatan->value
                : ($atasan?->jabatan ?? '-'),
        ];
    }

    public function storeLaporanLembur(Request $request, int $id, string $nik, bool $isEdit = false): array
    {
        $lembur = Lembur::where('id', $id)->where('nik', $nik)
            ->whereIn('status', [LemburStatus::Approved->value, LemburStatus::Unpaid->value, LemburStatus::UploadLaporan->value])
            ->first();
        if (!$lembur) {
            self::logTolakan('storeLaporanLembur: akses ditolak (bukan milik karyawan / status tidak diizinkan)', $id, $nik);
            return ['success' => false, 'message' => 'Akses ditolak'];
        }

        // Jalur "upload_laporan": super_admin meminta laporan tanpa foto, jadi hard cutoff
        // hari-H dan syarat foto mulai/selesai tidak berlaku. Sekaligus penanda bahwa laporan
        // harus langsung ke antrean super_admin (atasan dilewati).
        $lewatiAtasan = $lembur->status === LemburStatus::UploadLaporan;

        if ($isEdit && $lembur->laporan_status !== LemburStatus::Rejected) {
            self::logTolakan('storeLaporanLembur: edit tapi laporan tidak berstatus ditolak', $id, $nik);
            return ['success' => false, 'message' => 'Laporan ini tidak dalam status ditolak'];
        }

        if (!$isEdit && $lembur->laporan_status !== null) {
            self::logTolakan('storeLaporanLembur: laporan sudah pernah dikirim', $id, $nik);
            return ['success' => false, 'message' => 'Laporan sudah pernah dikirim. Gunakan Edit Laporan.'];
        }

        if (!$isEdit && !$lewatiAtasan && !self::isHariHLembur($lembur) && !self::isRecoveryAdmin($lembur)) {
            self::logTolakan('storeLaporanLembur: di luar hari-H', $id, $nik, ['tgl_lembur' => self::tglLembur($lembur)]);
            return ['success' => false, 'message' => 'Laporan lembur hanya bisa dikirim pada tanggal lembur (' . self::tglLembur($lembur) . ').'];
        }

        if (!$isEdit && !$lewatiAtasan && (empty($lembur->foto_mulai) || empty($lembur->foto_selesai))) {
            self::logTolakan('storeLaporanLembur: foto belum lengkap', $id, $nik, [
                'foto_mulai' => $lembur->foto_mulai,
                'foto_selesai' => $lembur->foto_selesai,
                'waktu_mulai' => $lembur->waktu_mulai,
                'waktu_selesai' => $lembur->waktu_selesai,
            ]);
            return ['success' => false, 'message' => 'Foto mulai dan selesai lembur harus diupload terlebih dahulu.'];
        }

        $karyawan = Karyawan::where('nik', $nik)->first();
        if (!$karyawan) {
            self::logTolakan('storeLaporanLembur: data karyawan tidak ditemukan', $id, $nik);
            return ['success' => false, 'message' => 'Data karyawan tidak ditemukan'];
        }

        $initialLaporan = self::initialLaporanStatus($karyawan, $lewatiAtasan);
        // Tanpa atasan berarti antrian approval hanya di super_admin, dan notifikasi
        // ke atasan di bawah otomatis tidak terkirim (badge sidebar super_admin jadi indikatornya).
        $laporanAtasanNik = $lewatiAtasan ? null : $karyawan->atasan_nik;
        if ($karyawan->role_approved === 'Direktur' || empty($karyawan->role_approved) || empty($laporanAtasanNik)) {
            $laporanAtasanNik = null;
        }

        DB::beginTransaction();
        try {
            // Kunci baris & ulangi guard di dalam transaksi — anti double-submit:
            // request paralel yang kalah akan berhenti di sini (sebelum memproses file).
            $lembur = Lembur::where('id', $id)->where('nik', $nik)->lockForUpdate()->first();
            if (!$lembur
                || ($isEdit
                    ? $lembur->laporan_status !== LemburStatus::Rejected
                    : $lembur->laporan_status !== null)) {
                DB::rollBack();
                self::logTolakan('storeLaporanLembur: bentrok submit ganda / status berubah', $id, $nik);
                return ['success' => false, 'message' => 'Laporan sudah pernah dikirim. Gunakan Edit Laporan.'];
            }

            $imagePaths = [];
            $oldImages = ($isEdit && !empty($lembur->laporan_images) && is_array($lembur->laporan_images))
                ? $lembur->laporan_images
                : [];
            $oldLaporanFile = $isEdit ? $lembur->laporan_file : null;

            if ($request->hasFile('laporan_images')) {
                $imageService = app(ImageService::class);
                foreach ($request->file('laporan_images') as $file) {
                    $path = $imageService->processUpload($file, 'lembur/laporan');
                    if ($path) {
                        $imagePaths[] = $path;
                    }
                }
            }

            // Semua foto wajib terproses. processUpload mengembalikan null saat file gagal
            // di-decode — kalau dilewati diam-diam, laporan tersimpan tanpa sebagian foto
            // tanpa sepengetahuan karyawan. Lebih baik gagal dengan pesan jelas.
            $jumlahUpload = count($request->file('laporan_images') ?? []);
            if ($jumlahUpload > 0 && count($imagePaths) !== $jumlahUpload) {
                foreach ($imagePaths as $imgPath) {
                    Storage::disk('public')->delete($imgPath);
                }
                DB::rollBack();
                self::logTolakan('storeLaporanLembur: ada foto hasil kerja yang gagal diproses', $id, $nik, [
                    'jumlah_upload' => $jumlahUpload,
                    'jumlah_terproses' => count($imagePaths),
                ]);
                return ['success' => false, 'message' => 'Ada foto hasil kerja yang gagal diproses. Pastikan format foto JPG/JPEG/PNG/WebP dan coba kirim ulang.'];
            }

            $lembur->update([
                'laporan_deskripsi' => $request->deskripsi_pekerjaan,
                'laporan_images' => $imagePaths,
                'laporan_atasan_nik' => $laporanAtasanNik,
                'laporan_status' => $initialLaporan['laporan_status'],
                'laporan_atasan_status' => $initialLaporan['laporan_atasan_status'],
                'laporan_admin_status' => $initialLaporan['laporan_admin_status'],
                'laporan_rejected_reason' => null,
                // Status jembatan "upload_laporan" berakhir begitu laporan terkirim: kembali
                // ke Approved dalam transaksi yang sama supaya rekap bulanan, riwayat, dan
                // cron mark-unpaid membacanya sebagai lembur normal kembali.
                'status' => $lewatiAtasan
                    ? LemburStatus::Approved->value
                    : ($lembur->status instanceof LemburStatus ? $lembur->status->value : $lembur->status),
            ]);

            $pdfData = self::buildLaporanPdfData($lembur);

            $stempelPath = $this->pdf->getStempelPath();

            $pdfPath = $this->generateLaporanPdf($pdfData, $stempelPath);
            $lembur->update(['laporan_file' => $pdfPath]);

            DB::commit();
            cache()->forget('pending_laporan_lembur_admin_count');
        } catch (\Exception $e) {
            DB::rollBack();
            if (!empty($imagePaths)) {
                foreach ($imagePaths as $imgPath) {
                    Storage::disk('public')->delete($imgPath);
                }
            }
            Log::error('storeLaporanLembur failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal mengirim laporan lembur. Silakan coba lagi.'];
        }

        // Hapus file lama setelah commit agar link lama tidak mati jika generate gagal
        foreach ($oldImages as $oldPath) {
            if (!empty($oldPath)) {
                try { Storage::disk('public')->delete($oldPath); } catch (\Exception $e) {
                    Log::warning('Old lembur laporan image delete failed: ' . $e->getMessage());
                }
            }
        }
        if ($oldLaporanFile && $oldLaporanFile !== $lembur->fresh()->laporan_file) {
            try { Storage::disk('public')->delete($oldLaporanFile); } catch (\Exception $e) {
                Log::warning('Old lembur laporan file delete failed: ' . $e->getMessage());
            }
        }

        try {
            if ($laporanAtasanNik) {
                $atasanUser = Karyawan::where('nik', $laporanAtasanNik)->first();
                if ($atasanUser) {
                    $atasanUser->notify(new \App\Notifications\LaporanLemburSubmitted($lembur->fresh(), $karyawan));
                    $this->push->send($laporanAtasanNik, 'Laporan Lembur Diajukan', $karyawan->nama_lengkap . ' mengajukan laporan lembur', null, 'laporan-lembur-submitted-' . $id);
                }
            }
        } catch (\Exception $e) {
            Log::warning('Laporan lembur submission notification failed: ' . $e->getMessage());
        }

        return ['success' => true, 'message' => 'Laporan lembur berhasil dikirim! Silahkan menunggu persetujuan.'];
    }

    public function approveLaporanAtasan(int $id, Karyawan $karyawan): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->laporan_atasan_nik !== $karyawan->nik) { DB::rollBack(); return ['success' => false, 'message' => 'Anda bukan atasan untuk laporan ini']; }
            if ($lembur->laporan_status !== LemburStatus::PendingAtasan) { DB::rollBack(); return ['success' => false, 'message' => 'Status laporan tidak valid']; }

            $lembur->update([
                'laporan_atasan_status' => 'approved',
                'laporan_status' => LemburStatus::PendingAdmin->value,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('approveLaporanAtasan lembur failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menyetujui laporan'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LaporanLemburApprovedByAtasan($lembur, $karyawan));
                $this->push->send($lembur->nik, 'Laporan Disetujui Atasan', 'Laporan lembur disetujui atasan, menunggu Persetujuan Laporan HR', null, 'laporan-lembur-approved-atasan-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Laporan lembur atasan approval notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_laporan_lembur_admin_count');

        return ['success' => true, 'message' => 'Laporan disetujui atasan, diteruskan ke Admin'];
    }

    public function rejectLaporanAtasan(int $id, string $rejectedReason, Karyawan $karyawan): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur || $lembur->laporan_atasan_nik !== $karyawan->nik) { DB::rollBack(); return ['success' => false, 'message' => 'Akses ditolak']; }
            if ($lembur->laporan_status !== LemburStatus::PendingAtasan) { DB::rollBack(); return ['success' => false, 'message' => 'Status laporan tidak valid untuk penolakan']; }

            $lembur->update([
                'laporan_atasan_status' => 'rejected',
                'laporan_status' => LemburStatus::Rejected->value,
                'laporan_rejected_reason' => $rejectedReason,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('rejectLaporanAtasan lembur failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menolak laporan'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LaporanLemburRejected($lembur, $rejectedReason));
                $this->push->send($lembur->nik, 'Laporan Ditolak Atasan', 'Laporan lembur ditolak atasan: ' . $rejectedReason, null, 'laporan-lembur-rejected-atasan-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Laporan lembur atasan rejection notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_laporan_lembur_admin_count');

        return ['success' => true, 'message' => 'Laporan ditolak atasan'];
    }

    public function approveLaporanAdmin(int $id): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->laporan_status !== LemburStatus::PendingAdmin) { DB::rollBack(); return ['success' => false, 'message' => 'Status laporan tidak valid untuk persetujuan']; }
            if ($lembur->laporan_admin_status !== 'pending') { DB::rollBack(); return ['success' => false, 'message' => 'Laporan ini sudah diproses']; }

            $lembur->update([
                'laporan_admin_status' => 'approved',
                'laporan_status' => LemburStatus::Approved->value,
                'laporan_approved_at' => now('Asia/Jakarta'),
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('approveLaporanAdmin lembur failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menyetujui laporan'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LaporanLemburApproved($lembur));
                $this->push->send($lembur->nik, 'Laporan Disetujui HR', 'Laporan lembur telah disetujui.', null, 'laporan-lembur-approved-admin-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Laporan lembur admin approval notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_laporan_lembur_admin_count');

        return ['success' => true, 'message' => 'Laporan disetujui HR'];
    }

    public function rejectLaporanAdmin(int $id, string $rejectedReason): array
    {
        DB::beginTransaction();
        try {
            $lembur = Lembur::where('id', $id)->lockForUpdate()->first();
            if (!$lembur) { DB::rollBack(); return ['success' => false, 'message' => 'Data tidak ditemukan']; }
            if ($lembur->laporan_status !== LemburStatus::PendingAdmin) { DB::rollBack(); return ['success' => false, 'message' => 'Status laporan tidak valid untuk penolakan']; }
            if ($lembur->laporan_admin_status !== 'pending') { DB::rollBack(); return ['success' => false, 'message' => 'Laporan ini sudah diproses']; }

            $lembur->update([
                'laporan_admin_status' => 'rejected',
                'laporan_status' => LemburStatus::Rejected->value,
                'laporan_rejected_reason' => $rejectedReason,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('rejectLaporanAdmin lembur failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Gagal menolak laporan'];
        }

        $pengaju = Karyawan::where('nik', $lembur->nik)->first();
        try {
            if ($pengaju) {
                $pengaju->notify(new \App\Notifications\LaporanLemburRejected($lembur, $rejectedReason));
                $this->push->send($lembur->nik, 'Laporan Ditolak Admin', 'Laporan lembur ditolak Admin', null, 'laporan-lembur-rejected-admin-' . $lembur->id);
            }
        } catch (\Exception $e) {
            Log::warning('Laporan lembur admin rejection notification failed: ' . $e->getMessage());
        }
        cache()->forget('pending_laporan_lembur_admin_count');

        return ['success' => true, 'message' => 'Laporan ditolak Admin'];
    }

    public static function deleteLemburFiles(Lembur $lembur): void
    {
        try {
            if (!empty($lembur->pdf_form_path)) {
                Storage::disk('public')->delete($lembur->pdf_form_path);
            }
            if (!empty($lembur->foto_mulai)) {
                Storage::disk('public')->delete('uploads/lembur/' . $lembur->foto_mulai);
            }
            if (!empty($lembur->foto_selesai)) {
                Storage::disk('public')->delete('uploads/lembur/' . $lembur->foto_selesai);
            }
            if (!empty($lembur->laporan_file)) {
                Storage::disk('public')->delete($lembur->laporan_file);
            }
            if (!empty($lembur->laporan_images) && is_array($lembur->laporan_images)) {
                foreach ($lembur->laporan_images as $imagePath) {
                    if (!empty($imagePath)) {
                        Storage::disk('public')->delete($imagePath);
                    }
                }
            }
        } catch (\Exception $e) {
            Log::warning('Failed to delete lembur files: ' . $e->getMessage());
        }
    }

    public function generatePdf(array $data, ?string $stempelPath = null): string
    {
        return $this->pdf->generateWithCustomPath(
            $data,
            'admin.presensi.pengajuan-lembur-pdf',
            'lembur',
            'lembur',
            $stempelPath
        );
    }

    public function regenerateFormPdf(Lembur $lembur): void
    {
        try {
            $karyawan = Karyawan::where('nik', $lembur->nik)->first();
            if (!$karyawan) return;

            $jabatan = $karyawan->jabatan instanceof Jabatan ? $karyawan->jabatan->value : ($karyawan->jabatan ?? '-');
            $perusahaan = $karyawan->unitperusahaan?->perusahaan ?? '-';
            $atasan = $lembur->atasan_nik ? Karyawan::where('nik', $lembur->atasan_nik)->first() : null;
            // Prorate manual dipilih saat pengajuan ditandai jam selesai kosong (Menyesuaikan).
            $isProrate = empty($lembur->rencana_selesai);

            $pdfData = [
                'headerSuratPath' => 'assets/img/header-surat.png',
                'nik' => $lembur->nik,
                'nama_lengkap' => $karyawan->nama_lengkap,
                'jabatan' => $jabatan,
                'posisi' => $karyawan->posisi ?? '-',
                'perusahaan' => $perusahaan,
                'keterangan' => $lembur->keterangan,
                'tgl_lembur' => $lembur->tgl_lembur,
                'jam_mulai' => $lembur->rencana_mulai instanceof \Carbon\Carbon
                    ? $lembur->rencana_mulai->format('H:i')
                    : '-',
                'jam_selesai' => $lembur->rencana_selesai instanceof \Carbon\Carbon
                    ? $lembur->rencana_selesai->format('H:i')
                    : 'Menyesuaikan',
                'durasi_jam' => $lembur->durasi_jam,
                'is_prorate' => $isProrate,
                'nama_atasan' => $atasan?->nama_lengkap ?? '-',
                'jabatan_atasan' => $atasan?->jabatan instanceof Jabatan ? $atasan->jabatan->value : ($atasan?->jabatan ?? '-'),
            ];

            $oldPath = $lembur->pdf_form_path;
            $pdfPath = $this->generatePdf($pdfData, $this->pdf->getStempelPath());
            $lembur->update(['pdf_form_path' => $pdfPath]);

            if ($oldPath && $oldPath !== $pdfPath) {
                try { Storage::disk('public')->delete($oldPath); } catch (\Exception $e) {
                    Log::warning('Old lembur form PDF delete failed: ' . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            Log::error('regenerateFormPdf lembur failed: ' . $e->getMessage());
        }
    }

    public function generateLaporanPdf(array $data, ?string $stempelPath = null): string
    {
        return $this->pdf->generateWithCustomPath(
            $data,
            'admin.presensi.laporan-lembur-pdf',
            'lembur/laporan',
            'laporan-lembur',
            $stempelPath
        );
    }

    public static function showFileLembur(string $file, ?string $nik = null): ?string
    {
        $file = basename($file);
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $file)) {
            return null;
        }

        $candidates = [
            'lembur/' . $file,
            'lembur/laporan/' . $file,
            'uploads/lembur/' . $file,
            'uploads/lembur/laporan/' . $file,
        ];
        foreach ($candidates as $rel) {
            if (Storage::disk('public')->exists($rel)) {
                if ($nik === null) return null;
                $exists = Lembur::where(function ($q) use ($nik) {
                        $q->where('nik', $nik)
                          ->orWhere('atasan_nik', $nik)
                          ->orWhere('laporan_atasan_nik', $nik);
                    })
                    ->where(function ($q) use ($rel) {
                        $q->where('pdf_form_path', $rel)
                          ->orWhere('laporan_file', $rel)
                          ->orWhere('foto_mulai', basename($rel))
                          ->orWhere('foto_selesai', basename($rel))
                          ->orWhere('laporan_images', 'like', '%' . $rel . '%');
                    })
                    ->exists();
                if (!$exists) return null;
                return $rel;
            }
        }

        $lembur = Lembur::where(function ($q) use ($file) {
                $q->where('pdf_form_path', 'like', '%/' . $file)
                  ->orWhere('laporan_file', 'like', '%/' . $file)
                  ->orWhere('foto_mulai', $file)
                  ->orWhere('foto_selesai', $file)
                  ->orWhere('laporan_images', 'like', '%"uploads/lembur/laporan/' . $file . '"%');
            })
            ->first();

        if ($lembur) {
            if ($nik === null || ($lembur->nik !== $nik && $lembur->atasan_nik !== $nik && $lembur->laporan_atasan_nik !== $nik)) {
                return null;
            }
            $try = [];
            if ($lembur->pdf_form_path) $try[] = $lembur->pdf_form_path;
            if ($lembur->laporan_file) $try[] = $lembur->laporan_file;
            if ($lembur->foto_mulai) $try[] = 'uploads/lembur/' . $lembur->foto_mulai;
            if ($lembur->foto_selesai) $try[] = 'uploads/lembur/' . $lembur->foto_selesai;
            if (!empty($lembur->laporan_images) && is_array($lembur->laporan_images)) {
                foreach ($lembur->laporan_images as $img) {
                    if ($img) $try[] = $img;
                }
            }
            foreach ($try as $rel) {
                if ($rel && Storage::disk('public')->exists($rel)) {
                    return $rel;
                }
            }
        }

        return null;
    }
}
