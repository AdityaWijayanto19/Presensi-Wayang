<?php

namespace Tests\Feature\Lembur;

use App\Http\Requests\Service\StoreLaporanLemburRequest;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\Unitperusahaan;
use App\Services\ImageService;
use App\Services\LemburService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pengaman submit lembur (regresi kasus "submit laporan prorate gagal senyap"):
 *  - nama file foto unik per record (2 sesi/hari tidak saling menimpa)
 *  - laporan gagal dengan pesan jelas saat ada foto yang gagal diproses
 *  - setiap penolakan (validasi & business-rule) tercatat di laravel.log
 */
class LemburSubmitHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const HARI_INI = '2026-09-28';

    private Unitperusahaan $unit;

    private Karyawan $karyawan;

    private Karyawan $atasan;

    private LemburService $lemburService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unitperusahaan::create([
            'unit' => 'Teknologi',
            'perusahaan' => 'PT Test',
            'jam_masuk' => '08:00:00',
        ]);

        $this->atasan = Karyawan::create([
            'nik' => 'HRD001',
            'nama_lengkap' => 'Atasan Hardening',
            'jabatan' => 'Manager',
            'posisi' => 'Manager IT',
            'role_approved' => 'Manager',
            'atasan_nik' => null,
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
            'no_hp' => '081234567891',
            'password' => bcrypt('password'),
        ]);

        $this->karyawan = Karyawan::create([
            'nik' => 'HRD100',
            'nama_lengkap' => 'Karyawan Hardening',
            'jabatan' => 'Staff',
            'posisi' => 'Web Developer',
            'role_approved' => 'Staff',
            'atasan_nik' => 'HRD001',
            'unit' => 'Teknologi',
            'unit_id' => $this->unit->id,
            'no_hp' => '081234567892',
            'password' => bcrypt('password'),
        ]);

        $this->lemburService = app(LemburService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function setTime(string $jam): void
    {
        Carbon::setTestNow(Carbon::parse(self::HARI_INI . ' ' . $jam, 'Asia/Jakarta'));
    }

    private function buatLembur(array $atribut = []): int
    {
        // Insert mentah: cast 'date' pada model menyimpan 'Y-m-d 00:00:00' di SQLite
        // sehingga tidak cocok dengan query where('tgl_lembur', 'Y-m-d').
        return DB::table('lemburs')->insertGetId(array_merge([
            'nik' => $this->karyawan->nik,
            'tgl_lembur' => self::HARI_INI,
            'keterangan' => 'Lembur hardening test',
            'durasi_jam' => 5.5,
            'rencana_mulai' => self::HARI_INI . ' 13:00:00',
            'rencana_selesai' => null,
            'status' => 'approved',
            'atasan_nik' => 'HRD001',
            'atasan_status' => 'approved',
            'admin_status' => 'approved',
            'laporan_deskripsi' => null,
            'laporan_status' => null,
            'dikirim_tanggal' => now('Asia/Jakarta'),
            'created_at' => now('Asia/Jakarta'),
            'updated_at' => now('Asia/Jakarta'),
        ], $atribut));
    }

    // ======================================================================
    // Patch D — nama file foto unik per record (2 sesi/hari tidak tabrakan)
    // ======================================================================

    public function test_store_foto_dua_sesi_menghasilkan_nama_file_beda(): void
    {
        $this->setTime('13:10:00');
        $idSesi1 = $this->buatLembur();
        $idSesi2 = $this->buatLembur();

        $this->mock(ImageService::class, function ($mock): void {
            $mock->shouldReceive('processBase64')->andReturnUsing(
                fn ($base64, $nik, $type, $folder, $customName = null) => 'uploads/lembur/' . ($customName ?: 'default') . '.webp'
            );
        });

        $hasil1 = $this->lemburService->storeFoto(new Request(['type' => 'mulai', 'image' => 'data:image/jpeg;base64,xx']), $idSesi1, $this->karyawan->nik);
        $hasil2 = $this->lemburService->storeFoto(new Request(['type' => 'mulai', 'image' => 'data:image/jpeg;base64,xx']), $idSesi2, $this->karyawan->nik);

        $this->assertTrue($hasil1['success'], $hasil1['message'] ?? '');
        $this->assertTrue($hasil2['success'], $hasil2['message'] ?? '');

        $sesi1 = Lembur::findOrFail($idSesi1);
        $sesi2 = Lembur::findOrFail($idSesi2);

        // Nama file harus unik per record — pola lama {nik}_{tanggal}_{type} membuat
        // foto sesi ke-2 menimpa foto sesi ke-1 pada tanggal yang sama.
        $this->assertNotEmpty($sesi1->foto_mulai);
        $this->assertNotEmpty($sesi2->foto_mulai);
        $this->assertNotSame($sesi1->foto_mulai, $sesi2->foto_mulai);
        $this->assertStringContainsString((string) $idSesi1, $sesi1->foto_mulai);
        $this->assertStringContainsString((string) $idSesi2, $sesi2->foto_mulai);
    }

    // ======================================================================
    // Patch C3 — semua foto wajib terproses, gagal = batal dengan pesan jelas
    // ======================================================================

    public function test_store_laporan_gagal_jika_ada_foto_yang_gagal_diproses(): void
    {
        $this->setTime('13:10:00');
        Storage::fake('public');
        Log::spy();

        $id = $this->buatLembur([
            'foto_mulai' => 'mulai.jpg',
            'foto_selesai' => 'selesai.jpg',
            'waktu_mulai' => self::HARI_INI . ' 13:00:00',
            'waktu_selesai' => self::HARI_INI . ' 18:30:00',
        ]);

        $hitung = new \stdClass();
        $hitung->n = 0;
        $this->mock(ImageService::class, function ($mock) use ($hitung): void {
            $mock->shouldReceive('processUpload')->andReturnUsing(function () use ($hitung) {
                $hitung->n++;

                return $hitung->n === 1 ? 'uploads/lembur/laporan/ok.webp' : null;
            });
        });

        $request = Request::create(
            '/lembur/' . $id . '/laporan',
            'POST',
            ['deskripsi_pekerjaan' => 'Deskripsi pekerjaan uji coba'],
            [],
            [
                'laporan_images' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.jpg'),
                ],
            ]
        );

        $hasil = $this->lemburService->storeLaporanLembur($request, $id, $this->karyawan->nik);

        $this->assertFalse($hasil['success']);
        $this->assertStringContainsString('gagal diproses', $hasil['message']);

        $row = Lembur::findOrFail($id);
        $this->assertNull($row->laporan_status);
        $this->assertNull($row->laporan_file);

        // File yang sempat terproses harus dibersihkan, bukan ditinggal menggantung.
        Storage::disk('public')->assertMissing('uploads/lembur/laporan/ok.webp');

        Log::shouldHaveReceived('warning')->withArgs(function ($message) {
            return str_contains((string) $message, 'Lembur ditolak');
        })->atLeast()->once();
    }

    // ======================================================================
    // Patch B — penolakan validasi tercatat di laravel.log
    // ======================================================================

    public function test_penolakan_validasi_form_request_tercatat_di_log(): void
    {
        Log::spy();

        $request = StoreLaporanLemburRequest::create('/lembur/1/laporan', 'POST');
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
            $this->fail('Validasi seharusnya gagal untuk request kosong');
        } catch (ValidationException $e) {
            $this->assertTrue($e->validator->fails());
        }

        Log::shouldHaveReceived('warning')->withArgs(function ($message) {
            return str_contains((string) $message, 'Validation failed');
        })->once();
    }
}
