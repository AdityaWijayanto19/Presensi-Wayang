<?php

namespace Tests\Feature\Cuti;

use App\Models\Cuti;
use App\Models\Karyawan;
use App\Models\Unitperusahaan;
use App\Models\User;
use App\Services\CutiService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Kuota cuti tahunan (reset tiap 1 Januari, sisa hangus):
 *  - konsumsi kuota hanya dihitung dari cuti approved pada tahun kalender
 *    yang sama dengan tanggal cuti;
 *  - approve pengajuan lama (mis. Des diproses Jan) dihitung ke kuota
 *    tahun tanggal cuti, bukan tahun berjalan.
 */
class KuotaCutiTahunanTest extends TestCase
{
    use RefreshDatabase;

    private const TAHUN_INI = '2026-12-22';

    private Karyawan $karyawan;

    private User $superAdmin;

    private CutiService $cutiService;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse(self::TAHUN_INI . ' 10:00:00', 'Asia/Jakarta'));
        $this->seed(RolePermissionSeeder::class);

        $unit = Unitperusahaan::create([
            'unit' => 'Teknologi',
            'perusahaan' => 'PT Test',
            'jam_masuk' => '08:00:00',
        ]);

        $this->karyawan = Karyawan::create([
            'nik' => 'KT001',
            'nama_lengkap' => 'Karyawan Kuota',
            'jabatan' => 'Staff',
            'posisi' => 'Staff Umum',
            'unit' => 'Teknologi',
            'unit_id' => $unit->id,
            'no_hp' => '081234567820',
            'jatah_cuti' => 5,
            'password' => Hash::make('password'),
        ]);

        $this->superAdmin = User::factory()->create([
            'unit' => 'Teknologi',
            'unit_id' => $unit->id,
        ]);
        $this->superAdmin->assignRole('super_admin');

        $this->cutiService = app(CutiService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function buatCutiApproved(array $tanggal, ?string $nik = null): Cuti
    {
        return Cuti::create([
            'nik' => $nik ?? $this->karyawan->nik,
            'tanggal_cuti' => $tanggal,
            'durasi_hari' => count($tanggal),
            'keterangan' => 'Cuti uji tahunan',
            'status' => 'approved',
            'admin_status' => 'approved',
            'dikirim_tanggal' => now('Asia/Jakarta'),
        ]);
    }

    public function test_cuti_tahun_lalu_tidak_mengurangi_kuota_tahun_ini(): void
    {
        // 4 hari approved di 2025 — di bawah aturan lama (sepanjang masa)
        // sisa tinggal 1 dan pengajuan 3 hari berikutnya pasti ditolak.
        $this->buatCutiApproved(['2025-06-02', '2025-06-03', '2025-06-04', '2025-06-05']);

        $this->assertSame(0, $this->karyawan->cutiTerpakaiTahun(2026));
        $this->assertSame(4, $this->karyawan->cutiTerpakaiTahun(2025));
        $this->assertSame(5, $this->karyawan->sisaCuti());

        $cuti = Cuti::create([
            'nik' => $this->karyawan->nik,
            'tanggal_cuti' => ['2026-01-05', '2026-01-06', '2026-01-07'],
            'durasi_hari' => 3,
            'keterangan' => 'Cuti tahun baru',
            'status' => 'pending_admin',
            'admin_status' => 'pending',
            'dikirim_tanggal' => now('Asia/Jakarta'),
        ]);

        $result = $this->cutiService->approveCuti($cuti->id, $this->superAdmin->id);

        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(3, $this->karyawan->cutiTerpakaiTahun(2026));
    }

    public function test_kuota_tahun_ini_masih_dihitung_dengan_benar(): void
    {
        // 4 hari approved di tahun ini — jatah 5, pengajuan 3 hari wajib ditolak.
        $this->buatCutiApproved(['2026-03-02', '2026-03-03', '2026-03-04', '2026-03-05']);

        $cuti = Cuti::create([
            'nik' => $this->karyawan->nik,
            'tanggal_cuti' => ['2026-04-06', '2026-04-07', '2026-04-08'],
            'durasi_hari' => 3,
            'keterangan' => 'Cuti melebihi kuota',
            'status' => 'pending_admin',
            'admin_status' => 'pending',
            'dikirim_tanggal' => now('Asia/Jakarta'),
        ]);

        $result = $this->cutiService->approveCuti($cuti->id, $this->superAdmin->id);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Sisa kuota', $result['message']);
    }

    public function test_pengajuan_lintas_tahun_dihitung_ke_tahun_tanggal_cuti(): void
    {
        // Pengajuan Des 2026 (2 hari) + Jan 2027 (1 hari); approve pada Jan 2027
        // tetap dihitung ke kuota 2026 untuk hari Des-nya.
        $this->buatCutiApproved(['2026-02-02', '2026-02-03']);

        $cuti = Cuti::create([
            'nik' => $this->karyawan->nik,
            'tanggal_cuti' => ['2026-12-28', '2026-12-29', '2027-01-02'],
            'durasi_hari' => 3,
            'keterangan' => 'Cuti akhir tahun',
            'status' => 'pending_admin',
            'admin_status' => 'pending',
            'dikirim_tanggal' => now('Asia/Jakarta'),
        ]);

        // Pindahkan "sekarang" ke Jan 2027 (saat approve benar-benar terjadi).
        Carbon::setTestNow(Carbon::parse('2027-01-05 10:00:00', 'Asia/Jakarta'));

        $result = $this->cutiService->approveCuti($cuti->id, $this->superAdmin->id);

        // Tahun 2026: 2 (approved) + 2 (Des) = 4 <= jatah 5 -> boleh.
        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(4, $this->karyawan->cutiTerpakaiTahun(2026));
        $this->assertSame(1, $this->karyawan->cutiTerpakaiTahun(2027));
    }

    public function test_sisa_kuota_hangus_di_tahun_baru(): void
    {
        $this->buatCutiApproved(['2026-05-04', '2026-05-05']); // 2 hari di 2026

        // Menjelang tutup tahun: sisa 3.
        $this->assertSame(3, $this->karyawan->sisaCuti());

        // Tahun baru: terpakai kembali 0 — sisa penuh lagi (tidak carry-over).
        Carbon::setTestNow(Carbon::parse('2027-01-01 08:00:00', 'Asia/Jakarta'));
        $this->assertSame(0, $this->karyawan->cutiTerpakaiTahun());
        $this->assertSame(5, $this->karyawan->sisaCuti());
    }
}
