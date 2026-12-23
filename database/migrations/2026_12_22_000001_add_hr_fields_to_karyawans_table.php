<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawans', function (Blueprint $table) {
            // Data HR: tanggal masuk/keluar kerja & tanggal lahir.
            // Masa kerja dan status cuti dihitung otomatis dari tanggal masuk/keluar
            // (lihat accessor di model Karyawan) — tidak disimpan sebagai kolom.
            $table->date('tanggal_masuk')->nullable()->after('jatah_cuti');
            $table->date('tanggal_keluar')->nullable()->after('tanggal_masuk');
            $table->date('tanggal_lahir')->nullable()->after('tanggal_keluar');
        });
    }

    public function down(): void
    {
        Schema::table('karyawans', function (Blueprint $table) {
            $table->dropColumn(['tanggal_masuk', 'tanggal_keluar', 'tanggal_lahir']);
        });
    }
};
