<x-filament-panels::page>
    @if ($foto->isEmpty())
        <x-filament::empty-state icon="heroicon-o-photo" heading="Belum ada foto" description="Unggah foto lewat tombol di kanan atas. Foto pertama menjadi sampul." />
    @else
        <ul class="pikat-galeri">
            @foreach ($foto as $item)
                <li class="pikat-kartu" wire:key="foto-{{ $item->id }}">
                    <div>
                        <img class="pikat-foto-kartu" src="{{ $item->url() }}" alt="{{ $item->caption ?? 'Foto '.$loop->iteration }}" loading="lazy">
                        <p class="pikat-spek">{{ $item->caption ?? 'Foto '.$loop->iteration }}</p>
                        <p class="pikat-kecil">{{ $item->assets_count > 0 ? "Dipakai {$item->assets_count} aset" : 'Belum dipasang pada aset' }}</p>
                    </div>
                    <div class="pikat-kartu-bawah">
                        @if ($item->id === $sampul)
                            <x-filament::badge color="success" icon="heroicon-m-check-circle">Sampul</x-filament::badge>
                        @else
                            {{ ($this->jadikanSampulAction)(['foto' => $item->id]) }}
                        @endif
                        {{ ($this->hapusAction)(['foto' => $item->id]) }}
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-filament-panels::page>
