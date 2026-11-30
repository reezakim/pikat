<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Foto profil adalah data pribadi: disk privat, izin diperiksa setiap kali dibuka. */
class AvatarController extends Controller
{
    public function __invoke(User $user): StreamedResponse
    {
        Gate::authorize('viewAvatar', $user);

        $disk = Storage::disk(AccountManager::AVATAR_DISK);
        abort_unless($user->avatar_path !== null && $disk->exists($user->avatar_path), 404);

        return $disk->response($user->avatar_path, 'avatar.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
