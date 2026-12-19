<?php

namespace App\Http\Requests\Presensi;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLemburAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tgl_lembur' => 'required|date',
            'keterangan' => 'required|string|min:5|max:1000',
            'status' => 'required|string|in:pending_atasan,pending_admin,approved,rejected,unpaid,upload_laporan',
            'laporan_status' => 'nullable|string|in:pending_atasan,pending_admin,approved,rejected,unpaid,upload_laporan',
            'durasi_jam' => 'required|numeric|min:0.5|max:10',
        ];
    }

    public function messages(): array
    {
        return [
            'tgl_lembur.required' => 'Tanggal lembur wajib diisi.',
            'tgl_lembur.date' => 'Format tanggal tidak valid.',
            'keterangan.required' => 'Keterangan lembur wajib diisi.',
            'keterangan.min' => 'Keterangan lembur minimal 5 karakter.',
            'keterangan.max' => 'Keterangan lembur maksimal 1000 karakter.',
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status tidak valid.',
            'laporan_status.in' => 'Status laporan tidak valid.',
            'durasi_jam.required' => 'Durasi wajib dipilih.',
            'durasi_jam.numeric' => 'Durasi harus berupa angka.',
            'durasi_jam.min' => 'Durasi minimal 0.5 jam.',
            'durasi_jam.max' => 'Durasi maksimal 10 jam.',
        ];
    }
}
