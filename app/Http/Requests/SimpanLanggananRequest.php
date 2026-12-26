<?php

namespace App\Http\Requests;

use App\Support\EndpointPush;
use App\Support\Push;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Langganan Web Push dari browser (P48). Pemiliknya bukan dari sini, selalu pengguna yang login. */
class SimpanLanggananRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Push::berhak($this->user());
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', function (string $kolom, mixed $nilai, Closure $gagal): void {
                if (! EndpointPush::sah($nilai)) {
                    $gagal('Layanan notifikasi browser ini belum didukung.');
                }
            }],
            // Titik P-256 tanpa kompresi, dan rahasia 16 byte (RFC 8291).
            'p256dh' => ['required', 'string', $this->byte(65, "\x04")],
            'auth' => ['required', 'string', $this->byte(16)],
        ];
    }

    private function byte(int $panjang, string $awalan = ''): Closure
    {
        return function (string $kolom, mixed $nilai, Closure $gagal) use ($panjang, $awalan): void {
            $isi = is_string($nilai) && preg_match('/\A[A-Za-z0-9_-]{1,200}\z/', $nilai) === 1 ? base64_decode(strtr($nilai, '-_', '+/')) : '';

            if (strlen($isi) !== $panjang || ! str_starts_with($isi, $awalan)) {
                $gagal('Kunci notifikasi dari browser tidak sah.');
            }
        };
    }
}
