<?php

namespace Tests\Feature\Presensi;

use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Unitperusahaan;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Laporan presensi: form pindah ke accordion di Monitoring Presensi
 * (halaman /panel/laporan dihapus) + export Excel (.xlsx) gabungan per hari.
 */
class LaporanExcelTest extends TestCase
{
    use RefreshDatabase;

    private Unitperusahaan $unit;

    private Karyawan $karyawan;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->unit = Unitperusahaan::create([
            'unit' => 'Teknologi',
            'perusahaan' => 'PT Test',
            'jam_masuk' => '08:00:00',
        ]);

        $this->karyawan = Karyawan::create([
            'nik' => 'LAP001',
            'nama_lengkap' => 'Karyawan Laporan',
            'jabatan' => 'Staff',
            'posisi' => 'Staff Umum',
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
            'no_hp' => '081234567830',
            'jatah_cuti' => 12,
            'password' => Hash::make('password'),
        ]);

        Presensi::create([
            'nik' => 'LAP001',
            'tgl_presensi' => now('Asia/Jakarta')->format('Y-m-d'),
            'jam_in' => '08:00:00',
            'jam_out' => '17:00:00',
            'foto_in' => 'foto-in.webp',
            'foto_out' => 'foto-out.webp',
            'lokasi_in' => '-6.200000,106.816666',
            'lokasi_out' => '-6.200000,106.816666',
            'terlambat' => 0,
        ]);

        $this->superAdmin = User::factory()->create([
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
        ]);
        $this->superAdmin->assignRole('super_admin');
    }

    private function filterLaporan(): array
    {
        return [
            'bulan' => (int) now('Asia/Jakarta')->month,
            'tahun' => (int) now('Asia/Jakarta')->year,
            'unit' => 'Teknologi',
        ];
    }

    public function test_export_excel_per_perusahaan(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/cetaklaporan-excel', array_merge(
            $this->filterLaporan(),
            ['tipe_export' => 'perusahaan']
        ));

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
        $this->assertGreaterThan(1000, strlen($response->streamedContent()));
    }

    public function test_export_excel_per_karyawan(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/cetaklaporan-excel', array_merge(
            $this->filterLaporan(),
            ['tipe_export' => 'karyawan', 'nik_laporan' => 'LAP001']
        ));

        $response->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
    }

    public function test_halaman_laporan_lama_sudah_dihapus(): void
    {
        $this->actingAs($this->superAdmin, 'user')
            ->get('/panel/laporan')
            ->assertStatus(404);
    }

    public function test_form_laporan_tampil_sebagai_accordion_di_monitoring(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->get('/panel/monitoring');

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('Cetak Laporan Presensi (Periode Cut-off)', $html);
        $this->assertStringContainsString('formaction="/presensi/cetaklaporan-excel"', $html);
        $this->assertStringContainsString('name="nik_laporan"', $html);
    }
}
