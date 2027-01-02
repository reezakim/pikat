<?php

namespace App\Events;

use App\Support\Realtime;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Memberi tahu layar PC Toolman saat pemindai HP terhubung atau terputus. */
class QrScannerStatus implements ShouldBroadcastNow
{
    public const EVENT = 'scanner.status';

    public function __construct(
        private string $channelKey,
        private string $status,
        private ?string $terhubungPada = null,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(Realtime::kanalScanner($this->channelKey))];
    }

    public function broadcastAs(): string
    {
        return self::EVENT;
    }

    /** @return array{status: string, terhubung_pada: ?string} */
    public function broadcastWith(): array
    {
        return [
            'status' => $this->status,
            'terhubung_pada' => $this->terhubungPada,
        ];
    }
}
