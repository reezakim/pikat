<?php

namespace App\Events;

use App\Support\Realtime;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Mengirim kode QR yang dipindai HP ke layar PC Toolman secara langsung via Laravel Reverb. */
class QrScannerDiterima implements ShouldBroadcastNow
{
    public const EVENT = 'scanner.diterima';

    public function __construct(
        private string $channelKey,
        private string $inventoryNumber,
        private string $scannedAt,
        private bool $baruDitandai,
        private int $seq = 0,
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

    /** @return array{inventory_number: string, scanned_at: string, baru_ditandai: bool, seq: int} */
    public function broadcastWith(): array
    {
        return [
            'inventory_number' => $this->inventoryNumber,
            'scanned_at' => $this->scannedAt,
            'baru_ditandai' => $this->baruDitandai,
            'seq' => $this->seq,
        ];
    }
}
