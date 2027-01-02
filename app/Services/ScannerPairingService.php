<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Events\QrScannerDiterima;
use App\Events\QrScannerStatus;
use App\Models\Asset;
use App\Models\ScannerSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Pengelolaan sesi pairing sementara dan siaran real-time antara HP pemindai dan PC Toolman. */
class ScannerPairingService
{
    public const MASA_BERLAKU_JAM = 8;

    public const NAMA_COOKIE = 'pikat_scanner_hp';

    /** @return array{session: ScannerSession, token: string} */
    public function buatSesi(User $actor): array
    {
        Gate::forUser($actor)->authorize('manageLabels', Asset::class);
        abort_if(! $actor->is_active || $actor->must_change_password, 403);

        $kanalLama = [];

        [$session, $token] = DB::transaction(function () use ($actor, &$kanalLama): array {
            $waktu = now();
            $lama = ScannerSession::query()
                ->where('user_id', $actor->id)
                ->aktif()
                ->lockForUpdate()
                ->get();

            foreach ($lama as $sesiLama) {
                $sesiLama->forceFill(['revoked_at' => $waktu])->save();
                $kanalLama[] = $sesiLama->channel_key;
            }

            $tokenMentah = bin2hex(random_bytes(24));
            $sesiBaru = ScannerSession::create([
                'user_id' => $actor->id,
                'token_hash' => hash('sha256', $tokenMentah),
                'channel_key' => bin2hex(random_bytes(24)),
                'expires_at' => $waktu->copy()->addHours(self::MASA_BERLAKU_JAM),
            ]);

            return [$sesiBaru, $tokenMentah];
        });

        foreach ($kanalLama as $kanal) {
            $this->siarkanStatus($kanal, 'terputus');
        }

        return [
            'session' => $session,
            'token' => $token,
        ];
    }

    public function validasiToken(string $token): ?ScannerSession
    {
        $bersih = trim($token);

        if ($bersih === '' || strlen($bersih) < 32 || strlen($bersih) > 128) {
            return null;
        }

        $sesi = ScannerSession::query()
            ->with('user.role')
            ->where('token_hash', hash('sha256', $bersih))
            ->first();

        if ($sesi === null || ! $sesi->masihAktif()) {
            return null;
        }

        $pemilik = $sesi->user;

        if (
            $pemilik === null
            || ! $pemilik->is_active
            || $pemilik->must_change_password
            || ! Gate::forUser($pemilik)->allows('manageLabels', Asset::class)
        ) {
            return null;
        }

        return $sesi;
    }

    public function sesiAktifMilik(User $actor): ?ScannerSession
    {
        return ScannerSession::query()
            ->where('user_id', $actor->id)
            ->aktif()
            ->latest('id')
            ->first();
    }

    public function cabutSesi(ScannerSession $session, User $actor): void
    {
        abort_if(! $actor->is_active || $actor->must_change_password, 403);
        abort_unless($actor->id === $session->user_id || $actor->hasRole(RoleName::Admin), 403);

        if ($session->revoked_at !== null) {
            return;
        }

        $session->forceFill(['revoked_at' => now()])->save();
        $this->siarkanStatus($session->channel_key, 'terputus');
    }

    public function cabutDariHp(ScannerSession $session): void
    {
        if ($session->revoked_at !== null) {
            return;
        }

        $session->forceFill(['revoked_at' => now()])->save();
        $this->siarkanStatus($session->channel_key, 'terputus');
    }

    public function cabutSemuaAktif(User $owner, bool $siarkan = true): int
    {
        $daftar = ScannerSession::query()
            ->where('user_id', $owner->id)
            ->aktif()
            ->get();

        if ($daftar->isEmpty()) {
            return 0;
        }

        $waktu = now();

        foreach ($daftar as $sesi) {
            $sesi->forceFill(['revoked_at' => $waktu])->save();

            if ($siarkan) {
                $this->siarkanStatus($sesi->channel_key, 'terputus');
            }
        }

        return $daftar->count();
    }

    public function catatTerhubung(ScannerSession $session): void
    {
        $waktu = now();
        $session->forceFill(['last_seen_at' => $waktu])->save();
        $this->siarkanStatus($session->channel_key, 'terhubung', $waktu->toIso8601String());
    }

    public function siarkanScan(ScannerSession $session, string $inventoryNumber, bool $baruDitandai): void
    {
        $waktu = now();
        $seq = DB::transaction(function () use ($session, $inventoryNumber, $waktu): int {
            $terkunci = ScannerSession::query()->whereKey($session->id)->lockForUpdate()->first();
            if ($terkunci === null) {
                return (int) $session->last_scan_seq + 1;
            }

            $berikut = (int) $terkunci->last_scan_seq + 1;
            $terkunci->forceFill([
                'last_seen_at' => $waktu,
                'last_scan_seq' => $berikut,
                'last_scan_code' => $inventoryNumber,
                'last_scan_at' => $waktu,
            ])->save();

            return $berikut;
        });

        $session->refresh();

        $this->siarkanAman(new QrScannerDiterima(
            $session->channel_key,
            $inventoryNumber,
            $waktu->toIso8601String(),
            $baruDitandai,
            $seq,
        ));
    }

    public function siarkanStatus(string $channelKey, string $status, ?string $terhubungPada = null): void
    {
        $this->siarkanAman(new QrScannerStatus($channelKey, $status, $terhubungPada));
    }

    private function siarkanAman(object $event): void
    {
        try {
            event($event);
        } catch (Throwable $galat) {
            Log::warning(sprintf(
                'Siaran scanner HP gagal dikirim ke Reverb. Sebab: %s',
                $this->tanpaRahasia($galat->getMessage()),
            ));
        }
    }

    /** Hapus kredensial Reverb dan URL internal dari pesan galat sebelum dicatat ke log. */
    private function tanpaRahasia(string $pesan): string
    {
        $rahasia = array_filter(array_map(
            fn (string $kunci): string => (string) config("broadcasting.connections.reverb.{$kunci}"),
            ['app_id', 'key', 'secret'],
        ));

        return str_replace($rahasia, '***', (string) preg_replace('~\s*\(see [^)]*\)|\s+for https?://\S+~', '', $pesan));
    }
}
