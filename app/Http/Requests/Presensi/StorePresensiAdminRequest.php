<?php

namespace App\Http\Requests\Presensi;

use Illuminate\Foundation\Http\FormRequest;

class StorePresensiAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Browser tertentu mengirim input type=time tanpa detik ("HH:MM").
        // Normalisasi ke "HH:MM:SS" agar tidak gagal validasi diam-diam.
        foreach (['jam_in', 'jam_out'] as $field) {
            $jam = $this->input($field);
            if (is_string($jam) && preg_match('/^\d{2}:\d{2}$/', $jam)) {
                $this->merge([$field => $jam . ':00']);
            }
        }
    }

    public function rules(): array
    {
        return [
            'nik' => 'required|string|exists:karyawans,nik',
            'tgl_presensi' => 'required|date',
            'jam_in' => 'required|date_format:H:i:s',
            'jam_out' => 'nullable|date_format:H:i:s|after:jam_in',
        ];
    }

    public function messages(): array
    {
        return [
            'nik.required' => 'Karyawan wajib dipilih.',
            'nik.exists' => 'Karyawan tidak ditemukan.',
            'tgl_presensi.required' => 'Tanggal presensi wajib diisi.',
            'tgl_presensi.date' => 'Format tanggal tidak valid.',
            'jam_in.required' => 'Jam masuk wajib diisi.',
            'jam_in.date_format' => 'Format jam masuk tidak valid.',
            'jam_out.date_format' => 'Format jam pulang tidak valid.',
            'jam_out.after' => 'Jam pulang harus setelah jam masuk.',
        ];
    }
}
