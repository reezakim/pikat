<x-filament-panels::page>
    @if (\App\Support\Push::ajakan())
        @include('filament.partials.ajakan-push', ['judul' => 'Mau dikabari di HP saat ada pengajuan?'])
    @endif

    <div class="pikat-cari">
        <label for="cari-meja">Cari pekerjaan</label>
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
            <x-filament::input
                id="cari-meja"
                type="search"
                wire:model.live.debounce.400ms="cari"
                placeholder="Nama peminjam, kelas, nomor inventaris, atau barang"
            />
        </x-filament::input.wrapper>
    </div>

    <div class="pikat-antrean">
        @foreach ($antrean as $widget)
            @livewire($widget, ['cari' => $cari], key($widget))
        @endforeach
        {{-- Pembuka baris antrean kosong. Urutannya diatur di pikat.css, jadi antrean berpindah sendiri saat polling. --}}
        <span class="pikat-antre-putus" aria-hidden="true"></span>
        <span class="pikat-antre-pembuka" aria-hidden="true">{{ filled($cari) ? 'Tidak ada yang cocok di:' : 'Kosong:' }}</span>
    </div>
</x-filament-panels::page>
