<?php

namespace App\Http\Controllers;

use App\Models\FollowUpPhoto;
use App\Services\FollowUps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Foto kerusakan hanya untuk petugas yang boleh membuka kasusnya. Izin diperiksa setiap kali dibuka. */
class FollowUpPhotoController extends Controller
{
    public function __invoke(Request $request, FollowUpPhoto $photo): StreamedResponse
    {
        Gate::authorize('view', $photo->followUp()->firstOrFail());
        // Rute ini di luar panel, jadi kewajiban mengganti kata sandi diperiksa di sini.
        abort_if($request->user()->must_change_password, 403);

        $disk = Storage::disk(FollowUps::PHOTO_DISK);
        abort_unless($disk->exists($photo->path), 404);

        return $disk->response($photo->path, 'kerusakan.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
