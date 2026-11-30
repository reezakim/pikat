<x-filament-panels::page>
    <div class="pikat-cari">
        <label for="cari-meja">Cari pekerjaan</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
            <x-filament::input
                id="cari-meja"
                type="search"
                wire:model.live.debounce.400ms="cari"
                placeholder="Nama siswa, kelas, nomor inventaris, atau barang"
            />
        </x-filament::input.wrapper>
    </div>

    <div class="pikat-antrean">
        @foreach ($antrean as $widget)
            @livewire($widget, ['cari' => $cari], key($widget))
        @endforeach
    </div>
</x-filament-panels::page>
