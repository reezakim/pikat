<ul class="pikat-kartu-daftar">
    @foreach ($barang as $item)
        @php($tersedia = $item->availableStock())
        <li class="pikat-kartu" wire:key="minta-{{ $item->id }}">
            <div>
                <img class="pikat-foto-kartu" src="{{ \App\Filament\Support\FotoBarang::url($item->coverPhoto) }}" alt="{{ $item->name }}" loading="lazy">
                <p class="pikat-kecil">{{ $item->category->name }}</p>
                <h2>{{ $item->name }}</h2>
                <p class="pikat-spek">{{ collect([$item->manufacturer?->name, $item->specification])->filter()->implode(', ') }}</p>
            </div>
            <div class="pikat-peminjam">
                @if ($tersedia > 0)
                    <x-filament::badge color="success" icon="heroicon-m-check-circle">Tersedia {{ $item->stockBalance->label($tersedia) }}</x-filament::badge>
                @else
                    <x-filament::badge color="gray" icon="heroicon-m-no-symbol">Habis</x-filament::badge>
                    <p class="pikat-kecil">Tersedia {{ $item->stockBalance->label(0) }}</p>
                @endif
                @if ($item->max_per_request !== null)
                    <p class="pikat-kecil">Maksimal {{ $item->stockBalance->label($item->max_per_request) }} per permintaan</p>
                @endif
            </div>
            <div class="pikat-kartu-bawah">
                @if (isset($keranjangMinta[$item->id]))
                    <x-filament::badge color="info" icon="heroicon-m-shopping-bag">Akan diminta</x-filament::badge>
                    <x-filament::button wire:click="hapusMinta({{ $item->id }})" color="gray" outlined>Batal minta</x-filament::button>
                @elseif ($tersedia > 0)
                    <x-filament::button wire:click="tambahMinta({{ $item->id }})" outlined :data-tour="\App\Filament\Support\TurDemo::nilai('aksi-minta')">Minta</x-filament::button>
                @endif
            </div>
        </li>
    @endforeach
</ul>
