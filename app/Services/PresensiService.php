<?php

namespace App\Services;

use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Unitperusahaan;
use App\Models\Wfh;
use App\Services\Shared\LocationService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PresensiService
{
    private LocationService $location;

    public function __construct(LocationService $location)
    {
        $this->location = $location;
    }

    private const JAM_BUKA_PRESENSI = '07:00:00';

    private const MINIMAL_JAM_KERJA = 8;

    /** Minimal jam kerja saat karyawan punya izin setengah hari yang disetujui. */
    private const MINIMAL_JAM_KERJA_SETENGAH_HARI = 4;

    private const DEFAULT_JAM_MASUK = '08:00:00';

    private const DEFAULT_RADIUS_METER = 100;

    private const PESAN_LOKASI_TIDAK_VALID = 'Lokasi tidak terdeteksi. Aktifkan GPS lalu coba lagi.';

    /** Batas akurasi GPS (meter) yang diterima saat presensi kantor. */
    private const MAX_AKURASI_METER = 50;

    /** Minimal durasi pantauan watchPosition (ms) sebelum presensi diizinkan. */
    private const MIN_DURASI_PANTAU_MS = 5000;

    /**
     * Minimal jumlah fix GPS kumulatif yang harus diterima sebelum presensi diizinkan.
     * Fix awal getCurrentPosition + watchPosition sudah memenuhi ini walau HP diam.
     */
    private const MIN_JUMLAH_FIX = 2;

    /** Jendela pencarian koordinat identik (hari). */
    private const JENDELA_DUPLOKASI_HARI = 30;

    /** Kecepatan tidak masuk akal (km/jam) yang ditandai sebagai teleport. */
    private const BATAS_TELEPORT_KM_PER_JAM = 200.0;

    /** Lokasi default untuk data absensi input manual superadmin (kantor pusat). */
    public const LOKASI_MANUAL = '-6.201353682639681,106.88734737301552';

    public function processPresensi(Request $request): array
    {
        $nik = Auth::guard('karyawan')->user()->nik;
        $tglPresensi = now('Asia/Jakarta')->format('Y-m-d');
        $jam = now('Asia/Jakarta')->format('H:i:s');

        if ($jam < self::JAM_BUKA_PRESENSI) {
            return ['success' => false, 'message' => 'Presensi baru dibuka pukul 07:00!', 'type' => 'in'];
        }

        $karyawan = Karyawan::where('nik', $nik)->first();
        if (! $karyawan) {
            return ['success' => false, 'message' => 'Data karyawan tidak ditemukan.', 'type' => 'in'];
        }

        $unitKerja = Unitperusahaan::where('unit', $karyawan->unit)->first();
        if (! $unitKerja) {
            return ['success' => false, 'message' => 'Unit kerja tidak ditemukan.', 'type' => 'in'];
        }

        $setengahHari = $this->adaIzinSetengahHari($nik, $tglPresensi);
        $terlambat = $this->hitungTerlambatPresensi($unitKerja->unit, $jam, $nik, $tglPresensi);

        return DB::transaction(function () use ($nik, $tglPresensi, $jam, $unitKerja, $terlambat, $request, $setengahHari) {
            // Lock baris (atau gap) untuk nik+tanggal ini: request masuk paralel
            // (double tap / retry jaringan) saling menunggu, sehingga request kedua
            // membaca baris terbaru dan jatuh ke cabang pulang — bukan INSERT kedua.
            $cek = Presensi::where('tgl_presensi', $tglPresensi)
                ->where('nik', $nik)
                ->lockForUpdate()
                ->first();

            $status = $cek ? 'out' : 'in';

            $wfhHariIni = Wfh::where('nik', $nik)
                ->where('tgl_wfh', $tglPresensi)
                ->where('status', 'approved')
                ->first();

            if ($cek && $cek->jam_out == null) {
                $jamMasukTime = strtotime($cek->jam_in);
                $jamSekarang = strtotime($jam);
                $selisihJamKerja = ($jamSekarang - $jamMasukTime) / 3600;

                // Check if approved izin pulang cepat exists for today
                $izinPulangCepat = Izin::where('nik', $nik)
                    ->where('tgl_izin', $tglPresensi)
                    ->where('jenis_izin', 'pulang_cepat')
                    ->where('status', 'approved')
                    ->exists();

                // Izin setengah hari menurunkan minimal jam kerja dari 8 jam menjadi 4 jam.
                $minimalJam = $setengahHari
                    ? self::MINIMAL_JAM_KERJA_SETENGAH_HARI
                    : self::MINIMAL_JAM_KERJA;

                if (! $izinPulangCepat && $selisihJamKerja < $minimalJam) {
                    return [
                        'success' => false,
                        'message' => $this->pesanBelumBolehPulang($cek->jam_in, $selisihJamKerja, $setengahHari),
                        'type' => 'out',
                    ];
                }
            }

            if ($cek && $cek->jam_out == null) {
                if ($wfhHariIni && empty($wfhHariIni->laporan_deskripsi)) {
                    return ['success' => false, 'message' => 'Anda harus mengupload laporan WFH terlebih dahulu sebelum presensi pulang.', 'type' => 'out'];
                }
            }

            if ($cek && $cek->jam_out != null) {
                return ['success' => false, 'message' => 'Anda sudah melakukan presensi pulang!', 'type' => 'done'];
            }

            $gagal = $this->validasiRadius($request, $unitKerja, $wfhHariIni, $status);
            if ($gagal !== null) {
                return $gagal;
            }

            $fileName = $this->simpanFoto($nik, $tglPresensi, $status, $request->image);

            $bukti = $this->buktiGps($request, $unitKerja);

            if ($cek) {
                return $this->prosesPulang($nik, $tglPresensi, $fileName, $bukti, $cek);
            }

            return $this->prosesMasuk($nik, $tglPresensi, $jam, $fileName, $bukti, $terlambat);
        });
    }

    /**
     * Validasi geofencing presensi kantor.
     *
     * Presensi lolos jika GPS berada di dalam radius salah satu titik lokasi
     * unit kerja (logika OR). Cabang WFH (approved hari ini) bebas lokasi,
     * dan unit yang belum memiliki titik lokasi dijadikan fail-open.
     *
     * @return array{success: bool, message: string, type: string}|null null jika lolos validasi
     */
    private function validasiRadius(Request $request, Unitperusahaan $unitKerja, ?Wfh $wfhHariIni, string $status): ?array
    {
        $lokasi = trim((string) $request->input('lokasi', ''));
        if ($lokasi === '') {
            return ['success' => false, 'message' => self::PESAN_LOKASI_TIDAK_VALID, 'type' => $status];
        }

        if ($wfhHariIni !== null) {
            return null;
        }

        $lokasis = $unitKerja->lokasis;
        if ($lokasis->isEmpty()) {
            return null;
        }

        $gagalBukti = $this->validasiBuktiGps($request, $status);
        if ($gagalBukti !== null) {
            return $gagalBukti;
        }

        $jarak = $this->location->jarakTerdekat($lokasis, $lokasi);
        if ($jarak === null) {
            return ['success' => false, 'message' => self::PESAN_LOKASI_TIDAK_VALID, 'type' => $status];
        }

        $radius = (int) ($unitKerja->radius_meter ?? self::DEFAULT_RADIUS_METER);
        if ($jarak > $radius) {
            return [
                'success' => false,
                'message' => sprintf(
                    'Anda berada %d m dari lokasi kantor terdekat (radius %d m). Silakan presensi dari area kantor.',
                    (int) round($jarak),
                    $radius
                ),
                'type' => $status,
            ];
        }

        return null;
    }

    /**
     * Validasi bukti GPS tambahan (akurasi, jumlah fix, durasi pantauan).
     *
     * Dilakukan hanya untuk cabang kantor agar manipulasi lewat fake GPS
     * lebih sulit dan setiap presensi meninggalkan jejak yang bisa diaudit.
     *
     * @return array{success: bool, message: string, type: string}|null null jika lolos
     */
    private function validasiBuktiGps(Request $request, string $status): ?array
    {
        $akurasiInput = $request->input('akurasi');
        $akurasi = is_numeric($akurasiInput) ? (float) $akurasiInput : null;

        if ($akurasi === null || $akurasi <= 0) {
            return [
                'success' => false,
                'message' => 'Data GPS tidak lengkap. Muat ulang halaman lalu coba lagi.',
                'type' => $status,
            ];
        }

        if ($akurasi > self::MAX_AKURASI_METER) {
            return [
                'success' => false,
                'message' => sprintf(
                    'Sinyal GPS belum akurat (±%d m, maksimal %d m). Pindah ke area terbuka lalu coba lagi.',
                    (int) round($akurasi),
                    self::MAX_AKURASI_METER
                ),
                'type' => $status,
            ];
        }

        $fix = (int) $request->input('fix', 0);
        $durasiMs = (int) $request->input('durasi_ms', 0);

        if ($fix < self::MIN_JUMLAH_FIX || $durasiMs < self::MIN_DURASI_PANTAU_MS) {
            return [
                'success' => false,
                'message' => 'Lokasi belum stabil. Tunggu beberapa detik sampai posisi terkunci lalu coba lagi.',
                'type' => $status,
            ];
        }

        return null;
    }

    /**
     * Kumpulkan bukti GPS untuk disimpan (akurasi, jarak server-side, fix, durasi, IP).
     *
     * @return array{lokasi: string, akurasi: ?float, jarak: ?int, fix: ?int, durasi: ?int, ip: ?string}
     */
    private function buktiGps(Request $request, Unitperusahaan $unitKerja): array
    {
        $lokasi = trim((string) $request->input('lokasi', ''));

        $akurasiInput = $request->input('akurasi');
        $fix = (int) $request->input('fix', 0);
        $durasiMs = (int) $request->input('durasi_ms', 0);

        $jarak = $lokasi === '' ? null : $this->location->jarakTerdekat($unitKerja->lokasis, $lokasi);

        return [
            'lokasi' => $lokasi,
            'akurasi' => is_numeric($akurasiInput) ? round((float) $akurasiInput, 2) : null,
            'jarak' => $jarak === null ? null : (int) round($jarak),
            'fix' => $fix > 0 ? $fix : null,
            'durasi' => $durasiMs > 0 ? $durasiMs : null,
            'ip' => $request->ip(),
        ];
    }

    /**
     * Flag anomali saat presensi masuk: koordinat identik dipakai record lain.
     *
     * @return array<int, string>
     */
    private function deteksiFlagMasuk(string $nik, string $tglPresensi, string $lokasi): array
    {
        $flag = [];

        if ($this->koordinatIdentik($lokasi, $nik, $tglPresensi)) {
            $flag[] = Presensi::FLAG_KOORDINAT_IDENTIK;
        }

        return $flag;
    }

    /**
     * Flag anomali saat presensi pulang: koordinat identik + teleport masuk→pulang.
     *
     * @return array<int, string>
     */
    private function deteksiFlagPulang(Presensi $presensi, array $bukti): array
    {
        $flag = [];

        $tgl = $presensi->tgl_presensi instanceof Carbon
            ? $presensi->tgl_presensi->format('Y-m-d')
            : (string) $presensi->tgl_presensi;

        if ($this->koordinatIdentik($bukti['lokasi'], $presensi->nik, $tgl)) {
            $flag[] = Presensi::FLAG_KOORDINAT_IDENTIK;
        }

        if ($this->isTeleport($presensi, $bukti['lokasi'])) {
            $flag[] = Presensi::FLAG_TELEPORT;
        }

        return $flag;
    }

    /**
     * Cek apakah koordinat persis (string identik) sudah dipakai record lain
     * dalam jendela 30 hari — indikator klasik fake GPS (titik mati).
     */
    private function koordinatIdentik(string $lokasi, string $nik, string $tglPresensi): bool
    {
        $lokasi = trim($lokasi);
        if ($lokasi === '') {
            return false;
        }

        return Presensi::query()
            ->where('created_at', '>=', now('Asia/Jakarta')->subDays(self::JENDELA_DUPLOKASI_HARI))
            ->where(function ($query) use ($lokasi) {
                $query->where('lokasi_in', $lokasi)
                    ->orWhere('lokasi_out', $lokasi);
            })
            ->where(function ($query) use ($nik, $tglPresensi) {
                $query->where('nik', '!=', $nik)
                    ->orWhereRaw('DATE(tgl_presensi) != ?', [$tglPresensi]);
            })
            ->exists();
    }

    /**
     * Cek teleport: jarak masuk→pulang tidak masuk akal terhadap waktu tempuh.
     */
    private function isTeleport(Presensi $presensi, string $lokasiOut): bool
    {
        if (empty($presensi->lokasi_in) || trim($lokasiOut) === '' || empty($presensi->jam_in)) {
            return false;
        }

        $jarakMeter = $this->location->jarakAntarLokasi($presensi->lokasi_in, $lokasiOut);
        if ($jarakMeter === null) {
            return false;
        }

        $jamOut = now('Asia/Jakarta')->format('H:i:s');
        $jamSelisihJam = max((strtotime($jamOut) - strtotime($presensi->jam_in)) / 3600, 1 / 60);

        $kecepatan = ($jarakMeter / 1000) / $jamSelisihJam;

        return $kecepatan > self::BATAS_TELEPORT_KM_PER_JAM;
    }

    /**
     * Gabungkan flag lama (masuk) dengan flag baru (pulang) tanpa duplikat.
     *
     * @param  array<int, string>  $baru
     */
    private function gabungFlag(?string $lama, array $baru): ?string
    {
        $semua = array_unique(array_filter(array_merge(
            $lama === null || $lama === '' ? [] : explode(',', $lama),
            $baru
        )));

        return $semua === [] ? null : implode(',', $semua);
    }

    private function hitungKeterlambatan(string $jamMasuk, string $jamSekarang): int
    {
        $jamMasukTime = strtotime($jamMasuk);
        $jamAbsen = strtotime($jamSekarang);

        if ($jamAbsen <= $jamMasukTime) {
            return 0;
        }

        return max(0, (int) floor(($jamAbsen - $jamMasukTime) / 60));
    }

    public function getJamMasukUnit(string $unit): string
    {
        $jamMasuk = Unitperusahaan::where('unit', $unit)->value('jam_masuk');

        return is_null($jamMasuk)
            ? self::DEFAULT_JAM_MASUK
            : $this->formatJamMasuk($jamMasuk);
    }

    /**
     * Cek apakah karyawan punya izin setengah hari berstatus approved pada tanggal tertentu.
     *
     * Izin ini meniadakan keterlambatan hari itu dan menurunkan minimal jam kerja
     * sebelum boleh absen pulang dari 8 jam menjadi 4 jam.
     */
    public function adaIzinSetengahHari(string $nik, string $tgl): bool
    {
        return Izin::where('nik', $nik)
            ->where('tgl_izin', $tgl)
            ->where('jenis_izin', 'setengah_hari')
            ->where('status', 'approved')
            ->exists();
    }

    public function hitungTerlambatPresensi(string $unit, string $jamAbsen, ?string $nik = null, ?string $tgl = null): int
    {
        $baseline = $this->getJamMasukUnit($unit);

        if ($nik !== null && $tgl !== null) {
            // Izin setengah hari yang disetujui meniadakan keterlambatan pada hari itu.
            if ($this->adaIzinSetengahHari($nik, $tgl)) {
                return 0;
            }

            // Izin terlambat yang disetujui memindahkan baseline keterlambatan dari
            // jam masuk unit ke jam_datang yang disepakati: presensi sebelum atau
            // tepat jam_datang dianggap tepat waktu.
            //
            // Baseline diambil yang paling akhir antara jam_datang dan jam_masuk
            // unit, agar izin terlambat hanya dapat merileksasi (geser ke belakang)
            // keterlambatan — tidak pernah mengetatkan untuk unit yang jam masuknya
            // lebih siang daripada jam_datang yang diajukan.
            $izinTerlambat = $this->izinTerlambatApproved($nik, $tgl);
            if ($izinTerlambat !== null) {
                $jamDatang = $this->formatJamDatang($izinTerlambat->jam_datang);
                $baseline = $this->baselinePalingAkhir($jamDatang, $baseline);
            }
        }

        return $this->hitungKeterlambatan($baseline, $jamAbsen);
    }

    /**
     * Pilih jam yang paling akhir (terbesar) sebagai baseline keterlambatan.
     */
    private function baselinePalingAkhir(string $kiri, string $kanan): string
    {
        return strtotime($kiri) >= strtotime($kanan) ? $kiri : $kanan;
    }

    /**
     * Cek apakah karyawan punya izin terlambat berstatus approved pada tanggal tertentu.
     *
     * Baseline keterlambatan hari itu menjadi jam_datang yang diajukan, bukan
     * jam masuk unit kerja.
     */
    public function izinTerlambatApproved(string $nik, string $tgl): ?Izin
    {
        return Izin::where('nik', $nik)
            ->where('tgl_izin', $tgl)
            ->where('jenis_izin', 'terlambat')
            ->where('status', 'approved')
            ->whereNotNull('jam_datang')
            ->first();
    }

    /**
     * Hitung ulang kolom terlambat untuk satu presensi (nik + tanggal).
     *
     * Dipanggil setelah persetujuan/pembatalan izin terlambat agar baris
     * presensi yang sudah tercatat tidak menyimpang dari izin terkini.
     */
    public function recalcTerlambatUntuk(string $nik, string $tgl): void
    {
        $presensi = Presensi::where('nik', $nik)
            ->where('tgl_presensi', $tgl)
            ->first();

        if ($presensi === null || empty($presensi->jam_in)) {
            return;
        }

        $unit = $presensi->karyawan->unit ?? '';
        if ($unit === '') {
            return;
        }

        $terlambat = $this->hitungTerlambatPresensi($unit, $presensi->jam_in, $nik, $tgl);

        if ($terlambat !== (int) $presensi->terlambat) {
            Presensi::whereKey($presensi->id)->update(['terlambat' => $terlambat]);
        }
    }

    /**
     * Normalisasi jam_datang (H:i) menjadi H:i:s agar sama dengan format jam presensi.
     */
    private function formatJamDatang(string $jamDatang): string
    {
        return strlen($jamDatang) === 5 ? $jamDatang.':00' : $jamDatang;
    }

    /**
     * Pesan penolakan absen pulang karena minimal jam kerja belum terpenuhi.
     */
    private function pesanBelumBolehPulang(string $jamIn, float $selisihJamKerja, bool $setengahHari): string
    {
        if (! $setengahHari) {
            return 'Belum bisa presensi pulang! Minimal bekerja 8 jam.';
        }

        $minimalJam = self::MINIMAL_JAM_KERJA_SETENGAH_HARI;
        $bisaPulangPukul = Carbon::parse($jamIn, 'Asia/Jakarta')->addHours($minimalJam)->format('H:i');

        $jamKerja = (int) floor($selisihJamKerja);
        $menitKerja = (int) round(($selisihJamKerja - $jamKerja) * 60);

        $sisaMenit = (int) ceil(max(0, $minimalJam - $selisihJamKerja) * 60);
        $sisaJam = intdiv($sisaMenit, 60);
        $sisaSisaMenit = $sisaMenit % 60;

        return sprintf(
            'Anda memiliki Izin Setengah Hari yang disetujui, jadi hari ini minimal bekerja %d jam (bukan %d jam). '
            . 'Baru bekerja %d jam %d menit — kurang %d jam %d menit lagi. '
            . 'Anda bisa presensi pulang pukul %s.',
            $minimalJam,
            self::MINIMAL_JAM_KERJA,
            $jamKerja,
            $menitKerja,
            $sisaJam,
            $sisaSisaMenit,
            $bisaPulangPukul
        );
    }

    public function deletePresensiAdmin(int $id): array
    {
        $presensi = Presensi::find($id);

        if (! $presensi) {
            return ['success' => false, 'message' => 'Data presensi tidak ditemukan'];
        }

        foreach (['foto_in', 'foto_out'] as $foto) {
            if (! empty($presensi->{$foto})) {
                Storage::disk('public')->delete('uploads/absensi/'.$presensi->{$foto});
            }
        }

        $presensi->delete();

        return ['success' => true, 'message' => 'Data presensi berhasil dihapus'];
    }

    private function formatJamMasuk($jamMasuk): string
    {
        if ($jamMasuk instanceof Carbon) {
            return $jamMasuk->format('H:i:s');
        }

        return (string) $jamMasuk;
    }

    private function simpanFoto(string $nik, string $tglPresensi, string $status, string $image): string
    {
        $imageService = app(ImageService::class);
        $path = $imageService->processBase64($image, $nik, $status);

        if (! $path) {
            return '';
        }

        return basename($path);
    }

    /**
     * @param  array{lokasi: string, akurasi: ?float, jarak: ?int, fix: ?int, durasi: ?int, ip: ?string}  $bukti
     */
    private function prosesPulang(string $nik, string $tglPresensi, string $fileName, array $bukti, Presensi $presensi): array
    {
        if ($presensi) {
            $flag = $this->gabungFlag(
                $presensi->flag_manipulasi,
                $this->deteksiFlagPulang($presensi, $bukti)
            );

            $presensi->update([
                'jam_out' => now('Asia/Jakarta')->format('H:i:s'),
                'foto_out' => $fileName,
                'lokasi_out' => $bukti['lokasi'],
                'lokasi_out_akurasi' => $bukti['akurasi'],
                'lokasi_out_jarak' => $bukti['jarak'],
                'gps_fix_out' => $bukti['fix'],
                'gps_durasi_out_ms' => $bukti['durasi'],
                'ip_out' => $bukti['ip'],
                'flag_manipulasi' => $flag,
            ]);

            return ['success' => true, 'message' => 'Presensi berhasil, selamat istirahat!', 'type' => 'out'];
        }

        return ['success' => false, 'message' => 'Gagal menyimpan foto!', 'type' => 'out'];
    }

    /**
     * @param  array{lokasi: string, akurasi: ?float, jarak: ?int, fix: ?int, durasi: ?int, ip: ?string}  $bukti
     */
    private function prosesMasuk(string $nik, string $tglPresensi, string $jam, string $fileName, array $bukti, int $terlambat): array
    {
        $flag = $this->gabungFlag(null, $this->deteksiFlagMasuk($nik, $tglPresensi, $bukti['lokasi']));

        try {
            Presensi::create([
                'nik' => $nik,
                'tgl_presensi' => $tglPresensi,
                'jam_in' => $jam,
                'foto_in' => $fileName,
                'lokasi_in' => $bukti['lokasi'],
                'lokasi_in_akurasi' => $bukti['akurasi'],
                'lokasi_in_jarak' => $bukti['jarak'],
                'gps_fix_in' => $bukti['fix'],
                'gps_durasi_in_ms' => $bukti['durasi'],
                'ip_in' => $bukti['ip'],
                'terlambat' => $terlambat,
                'flag_manipulasi' => $flag,
            ]);
        } catch (QueryException $e) {
            // Pengaman terakhir dari unique index (nik, tgl_presensi): kalau baris
            // sudah terlanjur dibuat request paralel, anggap presensi sudah tercatat
            // (bukan error 500).
            if ($this->adalahDuplikatPresensi($e)) {
                return ['success' => false, 'message' => 'Anda sudah melakukan presensi masuk!', 'type' => 'in'];
            }

            throw $e;
        }

        return ['success' => true, 'message' => 'Presensi berhasil, selamat bekerja!', 'type' => 'in'];
    }

    /**
     * Deteksi pelanggaran unique index presensis (nik, tgl_presensi).
     * MySQL: error 1062. SQLite (test): SQLSTATE 23000 / UNIQUE constraint failed.
     */
    private function adalahDuplikatPresensi(QueryException $e): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062
            || str_contains($e->getMessage(), 'Duplicate entry')
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }

    /**
     * Input absensi manual oleh superadmin (karyawan lupa absen).
     *
     * Hanya membuat data BARU — jika sudah ada data untuk nik+tanggal tsb,
     * ditolak (1 karyawan hanya boleh punya 1 data absensi per tanggal).
     * Foto memakai placeholder, lokasi default kantor, dan `terlambat`
     * dihitung dengan logika yang sama seperti absensi normal (termasuk
     * penyesuaian izin terlambat/setengah hari).
     */
    public function createManualPresensi(array $data, string $inputBy): array
    {
        $nik = (string) $data['nik'];
        $tgl = (string) $data['tgl_presensi'];
        $jamIn = (string) $data['jam_in'];
        $jamOut = !empty($data['jam_out']) ? (string) $data['jam_out'] : null;

        $karyawan = Karyawan::where('nik', $nik)->first();
        if (!$karyawan) {
            return ['success' => false, 'message' => 'Data karyawan tidak ditemukan.'];
        }

        // whereDate: cast 'date' menyimpan 'Y-m-d 00:00:00' di SQLite, sehingga
        // where('tgl_presensi', 'Y-m-d') tidak cocok di sana (MySQL tetap cocok).
        if (Presensi::where('nik', $nik)->whereDate('tgl_presensi', $tgl)->exists()) {
            return ['success' => false, 'message' => 'Data absensi untuk tanggal tersebut sudah ada.'];
        }

        $terlambat = $this->hitungTerlambatPresensi((string) $karyawan->unit, $jamIn, $nik, $tgl);

        try {
            Presensi::create([
                'nik' => $nik,
                'tgl_presensi' => $tgl,
                'jam_in' => $jamIn,
                'jam_out' => $jamOut,
                'foto_in' => '-',
                'foto_out' => $jamOut ? '-' : null,
                'lokasi_in' => self::LOKASI_MANUAL,
                'lokasi_out' => $jamOut ? self::LOKASI_MANUAL : null,
                'terlambat' => $terlambat,
                'flag_manipulasi' => null,
                'input_manual' => true,
                'input_manual_by' => $inputBy,
            ]);
        } catch (QueryException $e) {
            // Pengaman dari unique index (nik, tgl_presensi) untuk kasus balapan.
            if ($this->adalahDuplikatPresensi($e)) {
                return ['success' => false, 'message' => 'Data absensi untuk tanggal tersebut sudah ada.'];
            }

            throw $e;
        }

        \Illuminate\Support\Facades\Log::info('createManualPresensi SUCCESS', [
            'nik' => $nik,
            'tgl_presensi' => $tgl,
            'jam_in' => $jamIn,
            'jam_out' => $jamOut,
            'oleh' => $inputBy,
        ]);

        return [
            'success' => true,
            'message' => 'Data absensi berhasil ditambahkan.'
                . ($terlambat > 0 ? ' (Terlambat ' . $terlambat . ' menit)' : ' (Tepat Waktu)'),
            'terlambat' => $terlambat,
        ];
    }

    public function reverseGeocode(string $coordinates): string
    {
        return $this->location->reverseGeocode($coordinates);
    }
}
