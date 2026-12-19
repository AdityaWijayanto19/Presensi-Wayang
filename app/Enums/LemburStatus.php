<?php

namespace App\Enums;

enum LemburStatus: string
{
    case PendingAtasan = 'pending_atasan';
    case PendingAdmin = 'pending_admin';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Unpaid = 'unpaid';

    /**
     * Status jembatan: super_admin meminta karyawan mengunggah laporan
     * tanpa foto (mulai/selesai). Begitu laporan terkirim, status kembali
     * ke Approved — lihat LemburService::storeLaporanLembur.
     */
    case UploadLaporan = 'upload_laporan';

    public function label(): string
    {
        return match ($this) {
            self::PendingAtasan => 'Persetujuan Pengajuan Atasan',
            self::PendingAdmin => 'Persetujuan Pengajuan HR',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Unpaid => 'Unpaid',
            self::UploadLaporan => 'Upload Laporan',
        };
    }

    /**
     * Label untuk konteks status LAPORAN (bukan pengajuan).
     */
    public function laporanLabel(): string
    {
        return match ($this) {
            self::PendingAtasan => 'Persetujuan Laporan Atasan',
            self::PendingAdmin => 'Persetujuan Laporan HR',
            self::Approved => 'Laporan Disetujui',
            self::Rejected => 'Laporan Ditolak',
            self::Unpaid => 'Unpaid',
            self::UploadLaporan => 'Upload Laporan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PendingAtasan => 'bg-amber-100 text-amber-700 border-amber-200',
            self::PendingAdmin => 'bg-blue-100 text-blue-700 border-blue-200',
            self::Approved => 'bg-emerald-100 text-emerald-700 border-emerald-200',
            self::Rejected => 'bg-rose-100 text-rose-700 border-rose-200',
            self::Unpaid => 'bg-slate-100 text-slate-600 border-slate-200',
            self::UploadLaporan => 'bg-sky-100 text-sky-700 border-sky-200',
        };
    }
}
