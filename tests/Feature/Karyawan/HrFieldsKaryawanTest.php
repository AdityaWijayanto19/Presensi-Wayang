<?php

namespace Tests\Feature\Karyawan;

use App\Models\Karyawan;
use App\Models\Unitperusahaan;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Data HR karyawan: tanggal_masuk / tanggal_keluar / tanggal_lahir,
 * masa_kerja_karyawan (otomatis) dan status_cuti (Aktif setelah 1 tahun),
 * plus metrik dashboard "Kontrak Habis Bulan Ini" & "Ulang Tahun Bulan Ini".
 */
class HrFieldsKaryawanTest extends TestCase
{
    use RefreshDatabase;

    private Unitperusahaan $unit;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'Asia/Jakarta'));
        $this->seed(RolePermissionSeeder::class);

        $this->unit = Unitperusahaan::create([
            'unit' => 'Teknologi',
            'perusahaan' => 'PT Test',
            'jam_masuk' => '08:00:00',
        ]);

        $this->superAdmin = User::factory()->create([
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
        ]);
        $this->superAdmin->assignRole('super_admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function buatKaryawan(array $atribut = []): Karyawan
    {
        return Karyawan::create(array_merge([
            'nik' => 'HR001',
            'nama_lengkap' => 'Karyawan HR',
            'jabatan' => 'Staff',
            'posisi' => 'Staff Umum',
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
            'no_hp' => '081234567899',
            'jatah_cuti' => 12,
            'password' => Hash::make('password'),
        ], $atribut));
    }

    // ── Masa kerja & status cuti (accessor otomatis) ──────────────

    public function test_masa_kerja_tepat_1_tahun_status_cuti_aktif(): void
    {
        $k = $this->buatKaryawan(['tanggal_masuk' => '2025-12-22']);

        $this->assertSame('1 Tahun', $k->masa_kerja_karyawan);
        $this->assertSame('Aktif', $k->status_cuti);
    }

    public function test_masa_kerja_11_bulan_status_cuti_belum_aktif(): void
    {
        $k = $this->buatKaryawan(['tanggal_masuk' => '2026-01-01']);

        $this->assertSame('11 Bulan', $k->masa_kerja_karyawan);
        $this->assertSame('Belum Aktif', $k->status_cuti);
    }

    public function test_masa_kerja_dihitung_sampai_tanggal_keluar(): void
    {
        $k = $this->buatKaryawan([
            'tanggal_masuk' => '2020-01-01',
            'tanggal_keluar' => '2023-04-10',
        ]);

        $this->assertSame('3 Tahun 3 Bulan', $k->masa_kerja_karyawan);
        $this->assertSame('Aktif', $k->status_cuti);
    }

    public function test_tanpa_tanggal_masuk_masa_kerja_strip(): void
    {
        $k = $this->buatKaryawan();

        $this->assertSame('-', $k->masa_kerja_karyawan);
        $this->assertSame('Belum Aktif', $k->status_cuti);
    }

    // ── Validasi & penyimpanan ───────────────────────────────────

    public function test_tanggal_keluar_sebelum_tanggal_masuk_ditolak(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->post('/karyawan/store', [
            'nik' => 'HR002',
            'nama_lengkap' => 'Karyawan Validasi',
            'jabatan' => 'Staff',
            'posisi' => 'Staff Umum',
            'unit' => 'Teknologi',
            'no_hp' => '081234567800',
            'jatah_cuti' => 12,
            'password' => 'password',
            'tanggal_masuk' => '2026-01-01',
            'tanggal_keluar' => '2025-12-31',
        ]);

        $response->assertSessionHasErrors('tanggal_keluar');
        $this->assertSame(0, Karyawan::count());
    }

    public function test_store_dan_update_menyimpan_tiga_tanggal(): void
    {
        $this->actingAs($this->superAdmin, 'user')->post('/karyawan/store', [
            'nik' => 'HR003',
            'nama_lengkap' => 'Karyawan Simpan',
            'jabatan' => 'Staff',
            'posisi' => 'Staff Umum',
            'unit' => 'Teknologi',
            'no_hp' => '081234567801',
            'jatah_cuti' => 12,
            'password' => 'password',
            'tanggal_masuk' => '2024-06-01',
            'tanggal_lahir' => '1998-05-10',
        ])->assertSessionHasNoErrors();

        $k = Karyawan::where('nik', 'HR003')->first();
        $this->assertSame('2024-06-01', $k->tanggal_masuk->format('Y-m-d'));
        $this->assertSame('1998-05-10', $k->tanggal_lahir->format('Y-m-d'));
        $this->assertNull($k->tanggal_keluar);

        $this->actingAs($this->superAdmin, 'user')->post('/karyawan/HR003/update', [
            'nik' => 'HR003',
            'nama_lengkap' => 'Karyawan Simpan',
            'jabatan' => 'Staff',
            'posisi' => 'Staff Umum',
            'unit' => 'Teknologi',
            'no_hp' => '081234567801',
            'jatah_cuti' => 12,
            'tanggal_masuk' => '2024-06-01',
            'tanggal_keluar' => '2026-01-31',
            'tanggal_lahir' => '1998-05-10',
        ])->assertSessionHasNoErrors();

        $k->refresh();
        $this->assertSame('2026-01-31', $k->tanggal_keluar->format('Y-m-d'));
    }

    // ── Metrik dashboard ─────────────────────────────────────────

    public function test_dashboard_menampilkan_kontrak_habis_bulan_ini_dan_ulang_tahun(): void
    {
        // Kontrak habis bulan ini (tanggal_keluar 22 Des 2026) — yang satunya bulan lain.
        $this->buatKaryawan([
            'nik' => 'HR010',
            'nama_lengkap' => 'Budi Kontrak',
            'tanggal_keluar' => '2026-12-22',
        ]);
        $this->buatKaryawan([
            'nik' => 'HR011',
            'nama_lengkap' => 'Andi Lain',
            'tanggal_keluar' => '2027-01-05',
        ]);
        // Ulang tahun bulan ini (10 Des) — yang satunya bulan lain.
        $this->buatKaryawan([
            'nik' => 'HR012',
            'nama_lengkap' => 'Sari Ultah',
            'tanggal_lahir' => '1995-12-10',
        ]);
        $this->buatKaryawan([
            'nik' => 'HR013',
            'nama_lengkap' => 'Dewi Bukan',
            'tanggal_lahir' => '1995-11-10',
        ]);

        $response = $this->actingAs($this->superAdmin, 'user')->get('/panel/dashboard');
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('Kontrak Habis', $html);
        $this->assertStringContainsString('Budi Kontrak', $html);
        $this->assertStringNotContainsString('Andi Lain', $html);
        $this->assertStringContainsString('Ulang Tahun', $html);
        $this->assertStringContainsString('Sari Ultah', $html);
        $this->assertStringNotContainsString('Dewi Bukan', $html);
    }
}
