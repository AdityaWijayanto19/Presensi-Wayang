<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * Export Excel (.xlsx) laporan presensi — satu sheet gabungan per hari.
 *
 * Sengaja memakai phpoffice/phpspreadsheet langsung (bukan maatwebsite/excel,
 * yang terblokir security advisory pada composer).
 */
class LaporanPresensiExport
{
    public const HEADERS = ['NIK', 'Nama', 'Unit', 'Tanggal', 'Jam Masuk', 'Jam Pulang', 'Jam Kerja', 'Keterangan'];

    private const KOLOM = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

    /**
     * @param  array<int, array{nik: string, nama: string, unit: string, tanggal: string,
     *     jam_masuk: string, jam_pulang: string, jam_kerja: float|string, keterangan: string}>  $rows
     */
    public static function build(array $rows, string $judul, string $subjudul = ''): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Presensi');

        $sheet->setCellValue('A1', $judul);
        $sheet->mergeCells('A1:H1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $baris = 2;
        if ($subjudul !== '') {
            $sheet->setCellValue('A2', $subjudul);
            $sheet->mergeCells('A2:H2');
            $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $baris = 3;
        }

        foreach (self::HEADERS as $i => $header) {
            $sheet->setCellValue(self::KOLOM[$i] . $baris, $header);
        }
        $sheet->getStyle('A' . $baris . ':H' . $baris)->getFont()->setBold(true);
        $baris++;

        foreach ($rows as $row) {
            $sheet->setCellValue('A' . $baris, (string) $row['nik']);
            $sheet->setCellValue('B' . $baris, (string) $row['nama']);
            $sheet->setCellValue('C' . $baris, (string) $row['unit']);
            $sheet->setCellValue('D' . $baris, (string) $row['tanggal']);
            $sheet->setCellValue('E' . $baris, (string) $row['jam_masuk']);
            $sheet->setCellValue('F' . $baris, (string) $row['jam_pulang']);
            if (is_numeric($row['jam_kerja'])) {
                $sheet->setCellValue('G' . $baris, (float) $row['jam_kerja']);
            } else {
                $sheet->setCellValue('G' . $baris, (string) $row['jam_kerja']);
            }
            $sheet->setCellValue('H' . $baris, (string) $row['keterangan']);
            $baris++;
        }

        foreach (self::KOLOM as $kolom) {
            $sheet->getColumnDimension($kolom)->setAutoSize(true);
        }

        return $spreadsheet;
    }
}
