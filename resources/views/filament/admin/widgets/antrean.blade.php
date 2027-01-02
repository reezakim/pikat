{{--
    Widget antrean Meja Toolman. Polling dipasang di sini, bukan lewat ->poll() tabel: tabel dengan tata letak
    kolom tidak merender elemen polling saat kosong, jadi antrean kosong tidak akan pernah melihat pengajuan baru.
    Antrean kosong hanya menampilkan sebutannya di baris "Kosong: ..." (pikat.css). Tabelnya tetap dirender tapi disembunyikan:
    jendela aksi ada di dalamnya, dan harus sempat menutup sendiri setelah pekerjaan terakhir selesai.
--}}
{{-- data-tour: penanda tur demo, misalnya antrean-persetujuan. Tidak dirender di luar demo. --}}
<x-filament-widgets::widget
    @class([
        'fi-wi-table',
        'is-kosong' => $kosong,
        'is-tenang' => $this instanceof \App\Filament\Admin\Widgets\AntreanDipinjam,
        'is-penuh' => $this instanceof \App\Filament\Admin\Widgets\AntreanVerifikasi,
        'is-nada-'.$nada,
    ])
    :data-tour="\App\Filament\Support\TurDemo::nilai('antrean-'.\Illuminate\Support\Str::kebab(\Illuminate\Support\Str::after(class_basename($this), 'Antrean')))"
>
    <div hidden data-pikat-segar @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    @if ($kosong)
        <span class="pikat-antre-kosong">{{ $sebutan }}<span class="fi-sr-only"> kosong</span></span>
    @endif

    {{ $this->table }}
</x-filament-widgets::widget>
