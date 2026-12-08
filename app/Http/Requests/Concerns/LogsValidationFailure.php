<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Mencatat setiap kegagalan validasi FormRequest ke storage/logs/laravel.log.
 *
 * Laravel tidak men-log penolakan validasi (dianggap alur normal), sehingga kasus
 * "submit gagal tanpa pesan di layar" sulit ditelusuri di production. Trait ini
 * memastikan penyebabnya (rule yang gagal + info file yang diupload) selalu
 * tercatat sebelum redirect balik terjadi.
 */
trait LogsValidationFailure
{
    protected function failedValidation(Validator $validator): void
    {
        $files = [];
        foreach (Arr::dot($this->allFiles()) as $key => $file) {
            if ($file instanceof \Illuminate\Http\UploadedFile) {
                $files[$key] = [
                    'name' => $file->getClientOriginalName(),
                    'mime' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                    'error_code' => $file->getError(),
                ];
            }
        }

        Log::warning('Validation failed: ' . static::class, [
            'url' => $this->fullUrl(),
            'nik' => optional($this->user('karyawan'))->nik ?? optional($this->user())->nik ?? null,
            'content_length' => $this->server('CONTENT_LENGTH'),
            'failed' => $validator->errors()->toArray(),
            'files' => $files,
        ]);

        parent::failedValidation($validator);
    }
}
