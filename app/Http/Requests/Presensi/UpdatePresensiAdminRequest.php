<?php

namespace App\Http\Requests\Presensi;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePresensiAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Sama seperti StorePresensiAdminRequest: browser tertentu mengirim
        // input type=time tanpa detik ("HH:MM") — normalisasi dulu.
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
            'jam_in' => 'required|date_format:H:i:s',
            'jam_out' => 'nullable|date_format:H:i:s',
        ];
    }

    public function messages(): array
    {
        return [
            'jam_in.required' => 'Jam masuk wajib diisi.',
            'jam_in.date_format' => 'Format jam masuk tidak valid (HH:MM:SS).',
            'jam_out.date_format' => 'Format jam pulang tidak valid (HH:MM:SS).',
        ];
    }
}
