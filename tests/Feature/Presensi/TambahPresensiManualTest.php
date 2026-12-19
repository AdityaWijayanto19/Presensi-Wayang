<?php

namespace Tests\Feature\Presensi;

use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Unitperusahaan;
use App\Models\User;
use App\Notifications\PresensiManualAdded;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Tambah data absensi manual oleh superadmin (karyawan lupa absen).
 *
 * Cakupan: superadmin bisa menambah data (terlambat terhitung otomatis,
 * penanda input_manual terisi), duplikat nik+tanggal ditolak, role admin
 * ditolak 403, dan validasi jam_out.
 */
class TambahPresensiManualTest extends TestCase
{
    use RefreshDatabase;

    private const TGL = '2026-09-28';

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
            'nik' => 'MAN001',
            'nama_lengkap' => 'Karyawan Manual',
            'jabatan' => 'Staff',
            'posisi' => 'Web Developer',
            'role_approved' => 'Staff',
            'atasan_nik' => null,
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
            'no_hp' => '081234567810',
            'password' => bcrypt('password'),
        ]);

        $this->superAdmin = User::factory()->create([
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
        ]);
        $this->superAdmin->assignRole('super_admin');
    }

    public function test_superadmin_bisa_tambah_data_absensi_manual(): void
    {
        Notification::fake();

        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '08:45:00',
            'jam_out' => '17:00:00',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $presensi = Presensi::where('nik', 'MAN001')->whereDate('tgl_presensi', self::TGL)->first();
        $this->assertNotNull($presensi);
        $this->assertSame('08:45:00', $presensi->jam_in);
        $this->assertSame('17:00:00', $presensi->jam_out);
        $this->assertSame(45, $presensi->terlambat); // 08:45 vs jam_masuk unit 08:00
        $this->assertSame('-', $presensi->foto_in);
        $this->assertSame('-', $presensi->foto_out);
        $this->assertSame('-6.201353682639681,106.88734737301552', $presensi->lokasi_in);
        $this->assertSame('-6.201353682639681,106.88734737301552', $presensi->lokasi_out);
        $this->assertTrue($presensi->input_manual);
        $this->assertSame((string) $this->superAdmin->id, (string) $presensi->input_manual_by);
        $this->assertNull($presensi->flag_manipulasi);

        Notification::assertSentTo($this->karyawan, PresensiManualAdded::class);
    }

    public function test_jam_out_opsional_dan_terlambat_nol_jika_tepat_waktu(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '07:55:00',
            'jam_out' => null,
        ]);

        $response->assertSessionHas('success');

        $presensi = Presensi::where('nik', 'MAN001')->whereDate('tgl_presensi', self::TGL)->first();
        $this->assertNotNull($presensi);
        $this->assertNull($presensi->jam_out);
        $this->assertNull($presensi->lokasi_out);
        $this->assertSame(0, $presensi->terlambat);
    }

    public function test_duplikat_nik_dan_tanggal_ditolak(): void
    {
        Presensi::create([
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '08:00:00',
            'foto_in' => 'foto-in.webp',
            'lokasi_in' => '-6.200000,106.816666',
            'terlambat' => 0,
        ]);

        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '09:00:00',
            'jam_out' => '17:00:00',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(1, Presensi::where('nik', 'MAN001')->whereDate('tgl_presensi', self::TGL)->count());
    }

    public function test_role_admin_ditolak(): void
    {
        $adminBiasa = User::factory()->create([
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
        ]);
        $adminBiasa->assignRole('admin');

        $response = $this->actingAs($adminBiasa, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '08:00:00',
            'jam_out' => '17:00:00',
        ]);

        $response->assertStatus(403);
        $this->assertSame(0, Presensi::count());
    }

    public function test_jam_out_sebelum_jam_in_ditolak(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '17:00:00',
            'jam_out' => '08:00:00',
        ]);

        $response->assertSessionHasErrors('jam_out');
        $this->assertSame(0, Presensi::count());
    }

    public function test_jam_format_tanpa_detik_diterima(): void
    {
        // Browser tertentu (Firefox dll) mengirim input time "HH:MM" tanpa detik.
        $response = $this->actingAs($this->superAdmin, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '08:45',
            'jam_out' => '17:00',
        ]);

        $response->assertSessionHas('success');

        $presensi = Presensi::where('nik', 'MAN001')->whereDate('tgl_presensi', self::TGL)->first();
        $this->assertNotNull($presensi);
        $this->assertSame('08:45:00', $presensi->jam_in);
        $this->assertSame('17:00:00', $presensi->jam_out);
    }

    public function test_dropdown_karyawan_tampil_di_halaman_monitoring(): void
    {
        $response = $this->actingAs($this->superAdmin, 'user')->get('/panel/monitoring');

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('btnTambahPresensi', $html);
        $this->assertStringContainsString('modal-tambahpresensi', $html);
        $this->assertStringContainsString('value="MAN001"', $html); // opsi dropdown karyawan
    }

    public function test_data_manual_tampil_di_tabel_monitoring(): void
    {
        $this->actingAs($this->superAdmin, 'user')->post('/presensi/tambah', [
            'nik' => 'MAN001',
            'tgl_presensi' => self::TGL,
            'jam_in' => '08:30:00',
            'jam_out' => '17:00:00',
        ])->assertSessionHas('success');

        $response = $this->actingAs($this->superAdmin, 'user')->post('/getpresensi', [
            'tanggal' => self::TGL,
        ]);

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('MAN001', $html);
        $this->assertStringContainsString('Input Manual', $html);
        $this->assertStringContainsString('08:30:00', $html);
    }
}
