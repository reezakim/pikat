<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Support\IsiPush;
use App\Support\Push;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\HttpFactory;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** Pemanggil layanan push milik Google, Mozilla, Apple, dan Microsoft. Hanya dipanggil App\Jobs\KirimPush. */
class LayananPush
{
    /** Setelah ini layanan push berhenti mencoba mengirim ke HP yang mati atau tanpa sinyal. */
    public const TTL_DETIK = 4 * 60 * 60;

    public function __construct(private ?ClientInterface $klien = null) {}

    /** @return array{int, ?int} kode jawaban (0 = tidak terhubung), dan jeda yang diminta layanannya dalam detik */
    public function kirim(PushSubscription $langganan, IsiPush $isi): array
    {
        $pabrik = new HttpFactory;
        $webPush = new WebPush(
            ['VAPID' => Push::vapid()],
            ['TTL' => self::TTL_DETIK, 'urgency' => $isi->penting ? 'high' : 'normal', 'topic' => $isi->gabung ? $isi->tag : null],
            // Tanpa redirect: alamat tujuannya tidak akan melewati pemeriksaan EndpointPush.
            $this->klien ?? new Client(['connect_timeout' => 3, 'timeout' => 8, 'allow_redirects' => false, 'http_errors' => false]),
            $pabrik,
            $pabrik,
        );

        $laporan = $webPush->sendOneNotification(
            new Subscription($langganan->endpoint, $langganan->p256dh, $langganan->auth, ContentEncoding::aes128gcm),
            $isi->json(),
        );
        $jawaban = $laporan->getResponse();
        $jeda = $jawaban?->getHeaderLine('Retry-After');

        return [$jawaban?->getStatusCode() ?? 0, is_numeric($jeda) ? (int) $jeda : null];
    }
}
