<?php

namespace App\Http\Responses;

use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Illuminate\Http\RedirectResponse;

/** Tujuan sudah diperiksa oleh halaman login, jadi di sini hanya diteruskan. */
class MasukKePanel implements LoginResponse
{
    public function __construct(private readonly string $url) {}

    public function toResponse($request): RedirectResponse
    {
        return redirect()->to($this->url);
    }
}
