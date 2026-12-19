<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presensis', function (Blueprint $table) {
            // Penanda data absensi yang diinput manual oleh superadmin
            // (karyawan lupa absen) — dipakai untuk badge "Input Manual".
            $table->boolean('input_manual')->default(false)->after('flag_manipulasi');
            $table->string('input_manual_by')->nullable()->after('input_manual');
        });
    }

    public function down(): void
    {
        Schema::table('presensis', function (Blueprint $table) {
            $table->dropColumn(['input_manual', 'input_manual_by']);
        });
    }
};
