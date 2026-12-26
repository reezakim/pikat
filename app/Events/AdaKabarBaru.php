<?php

namespace App\Events;

use App\Support\Realtime;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Sinyal "ada yang baru" ke browser penerima, tanpa isi apa pun. Browser mengambil isinya lewat permintaan biasa.
 * Dikirim hanya oleh App\Services\SinyalRealtime.
 *
 * Nama dan kanalnya sama dengan event lonceng Filament. Bukan turunannya, karena event Filament hanya bisa satu kanal:
 * lima penerima berarti lima kali menunggu batas waktu saat Reverb bermasalah.
 */
class AdaKabarBaru implements ShouldBroadcastNow
{
    /** @param  list<int>  $idPenerima */
    public function __construct(private array $idPenerima) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id): PrivateChannel => new PrivateChannel(Realtime::kanal($id)), $this->idPenerima);
    }

    public function broadcastAs(): string
    {
        return Realtime::EVENT;
    }

    /** @return array{} */
    public function broadcastWith(): array
    {
        return [];
    }
}
