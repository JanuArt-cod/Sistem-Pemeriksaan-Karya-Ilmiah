<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AccessPortalRequest extends FormRequest
{
    /**
     * Selalu arahkan kegagalan validasi ke halaman publik /akses-laporan
     * agar tidak bergantung pada header Referer (dikosongkan oleh no-referrer)
     * maupun fallback session _previous.url.
     *
     * @var string
     */
    protected $redirectRoute = 'submissions.access.create';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('access_input');

        $this->merge([
            'access_input' => is_string($raw) ? trim($raw) : '',
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'access_input' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'access_input.required' => 'Masukkan token atau tautan privat laporan Anda.',
            'access_input.string' => 'Format token atau tautan privat tidak valid.',
            'access_input.max' => 'Tautan atau token terlalu panjang. Pastikan Anda menempelkan satu tautan laporan yang benar.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('access_input')) {
                    return;
                }

                if ($this->looksLikeReferenceNumber()) {
                    $validator->errors()->add(
                        'access_input',
                        'Nomor referensi tidak dapat digunakan untuk membuka laporan. Gunakan token atau tautan privat dari pengajuan pertama Anda. Jika hilang, hubungi pembimbing PKL untuk menerbitkan ulang tautan baru.'
                    );

                    return;
                }

                $token = $this->extractedToken();

                if ($token === null || preg_match('/^[A-Za-z0-9_-]{32,128}$/', $token) !== 1) {
                    $validator->errors()->add(
                        'access_input',
                        'Format token atau tautan privat tidak valid. Tempelkan tautan lengkap (contoh: .../laporan/TOKEN) atau token privat asli Anda.'
                    );
                }
            },
        ];
    }

    public function looksLikeReferenceNumber(): bool
    {
        $value = $this->input('access_input');

        if (! is_string($value) || $value === '') {
            return false;
        }

        return preg_match('/^PKL-\d{4}-[A-Z0-9]{8}$/i', $value) === 1;
    }

    public function extractedToken(): ?string
    {
        $value = $this->input('access_input');

        if (! is_string($value) || $value === '') {
            return null;
        }

        if (str_contains($value, '://') || str_contains($value, '/')) {
            $path = parse_url($value, PHP_URL_PATH);

            if (! is_string($path) || $path === '') {
                return null;
            }

            if (preg_match('#(?:^|/)laporan/([A-Za-z0-9_-]+)(?:/|$)#', $path, $matches) === 1) {
                return $matches[1];
            }

            return null;
        }

        return $value;
    }
}