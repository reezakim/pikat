{{--
    Widget antrean Meja Toolman. Polling dipasang di sini, bukan lewat ->poll() tabel: tabel dengan tata letak
    kolom tidak merender elemen polling saat kosong, jadi antrean kosong tidak akan pernah melihat pengajuan baru.
--}}
{{-- data-tour: penanda tur demo, misalnya antrean-persetujuan. Tidak dirender di luar demo. --}}
<x-filament-widgets::widget class="fi-wi-table" :data-tour="\App\Filament\Support\TurDemo::nilai('antrean-'.\Illuminate\Support\Str::kebab(\Illuminate\Support\Str::after(class_basename($this), 'Antrean')))">
    <div hidden @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    {{ $this->table }}
</x-filament-widgets::widget>
