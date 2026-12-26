@php
    use App\Support\Waktu;
@endphp

<x-filament-panels::page>
    @forelse ($pesan as $baris)
        <article class="pikat-pinjaman" wire:key="pesan-{{ $baris->id }}" @if ($penanda = \App\Filament\Support\TurDemo::tandaPinjaman('pesan-kaprog', $baris->followUp->borrowingItem->borrowing_id)) data-tour="{{ $penanda['data-tour'] }}" @endif>
            <header>
                <div>
                    <h2>{{ $baris->followUp->borrowingItem->studentName() }}</h2>
                    <p class="pikat-kecil">Dari {{ $baris->sender?->name ?? 'petugas' }}, {{ Waktu::tampil($baris->created_at) }}</p>
                </div>
                @if ($baris->read_at)
                    <x-filament::badge color="gray" icon="heroicon-m-check">Sudah dibaca</x-filament::badge>
                @else
                    <x-filament::badge color="warning" icon="heroicon-m-envelope">Belum dibaca</x-filament::badge>
                @endif
            </header>
            <p class="pikat-isi-pesan">{{ $baris->body }}</p>
            @if (! $baris->read_at)
                <div><x-filament::button wire:click="tandaiDibaca({{ $baris->id }})" outlined>Tandai sudah dibaca</x-filament::button></div>
            @endif
        </article>
    @empty
        <x-filament::empty-state icon="heroicon-o-envelope" heading="Belum ada pesan" description="Pesan dari Kaprog tentang barang yang rusak muncul di sini." />
    @endforelse

    <x-filament::pagination :paginator="$pesan" />
</x-filament-panels::page>
