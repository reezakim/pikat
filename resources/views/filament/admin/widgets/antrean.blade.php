{{--
    Widget antrean Meja Toolman. Polling dipasang di sini, bukan lewat ->poll() tabel: tabel dengan tata letak
    kolom tidak merender elemen polling saat kosong, jadi antrean kosong tidak akan pernah melihat pengajuan baru.
--}}
<x-filament-widgets::widget class="fi-wi-table">
    <div hidden @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    {{ $this->table }}
</x-filament-widgets::widget>
