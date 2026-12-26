{{-- $kartu, $jumlah, dan $batas (jumlah terbanyak yang bisa dipilih). Dipakai di kartu Katalog dan di jendela keranjang.
    Memakai aria-disabled, bukan disabled: tombol yang dimatikan kehilangan fokus papan ketik. Batasnya dijaga server. --}}
<div class="pikat-jumlah" role="group" aria-label="Jumlah {{ $kartu->nama }}">
    <button type="button" wire:click="kurang({{ $kartu->id() }})" aria-label="Kurangi {{ $kartu->nama }}">
        <x-filament::icon icon="heroicon-m-minus" class="pikat-ikon" />
    </button>
    <span aria-live="polite">{{ $jumlah }} unit</span>
    <button type="button" wire:click="tambah({{ $kartu->id() }})" aria-disabled="{{ $jumlah >= $batas ? 'true' : 'false' }}" aria-label="Tambah {{ $kartu->nama }}">
        <x-filament::icon icon="heroicon-m-plus" class="pikat-ikon" />
    </button>
</div>
