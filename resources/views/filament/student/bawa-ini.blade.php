<ul class="pikat-bawa">
    @foreach ($daftar as $satu)
        <li wire:key="bawa-{{ $satu['id'] }}">
            <span class="pikat-bawa-ikon"><x-filament::icon :icon="\App\Support\Kelengkapan::ikon($satu['nama'])" /></span>
            <div>
                <p class="pikat-bawa-nama">{{ $satu['jumlah'] }} {{ $satu['nama'] }}</p>
                <p>{{ $satu['barang'] }}</p>
                <p class="pikat-nomor">{{ $satu['nomor'] }}</p>
            </div>
            @if ($satu['rusak'])
                <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle">Rusak</x-filament::badge>
            @endif
        </li>
    @endforeach
</ul>
