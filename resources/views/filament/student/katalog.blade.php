<x-filament-panels::page>
    @include('filament.student.spanduk-sanksi')

    <x-filament::tabs label="Jenis pengajuan">
        <x-filament::tabs.item :active="$tab !== 'minta'" wire:click="pilihTab('pinjam')">Pinjam</x-filament::tabs.item>
        <x-filament::tabs.item :active="$tab === 'minta'" wire:click="pilihTab('minta')">Minta</x-filament::tabs.item>
    </x-filament::tabs>

    <div class="pikat-saring">
        <div class="pikat-cari">
            <label for="cari-katalog">Cari barang</label>
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                <x-filament::input id="cari-katalog" type="search" wire:model.live.debounce.400ms="cari" placeholder="Nama barang atau spesifikasi" />
            </x-filament::input.wrapper>
        </div>
        <div class="pikat-kategori">
            <label for="kategori-katalog">Kategori</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="kategori-katalog" wire:model.live="kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($daftarKategori as $id => $nama)
                        <option value="{{ $id }}">{{ $nama }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </div>

    <div class="pikat-keranjang" aria-live="polite">
        <span>
            <x-filament::icon icon="heroicon-o-shopping-bag" class="pikat-ikon" />
            @if ($tab === 'minta')
                {{ $totalMinta === 0 ? 'Belum ada barang yang diminta. Barang di sini habis dipakai dan tidak dikembalikan.' : "Diminta: {$totalMinta} jenis barang" }}
            @else
                {{ $totalKeranjang === 0 ? 'Keranjang kosong. Pilih barang yang ingin dipinjam.' : "Keranjang: {$totalKeranjang} unit" }}
            @endif
        </span>
        @if ($tab === 'minta' && $totalMinta > 0)
            {{ $this->ajukanMintaAction }}
        @elseif ($tab !== 'minta' && $totalKeranjang > 0)
            {{ $this->ajukanAction }}
        @endif
    </div>

    @if ($barang->isEmpty())
        <x-filament::empty-state icon="heroicon-o-magnifying-glass" heading="Barang tidak ditemukan" description="Coba kata lain atau pilih semua kategori." />
    @elseif ($tab === 'minta')
        @include('filament.student.katalog-minta')

        <x-filament::pagination :paginator="$barang" />
    @else
        <ul class="pikat-kartu-daftar">
            @foreach ($barang as $item)
                @php($dipilih = isset($keranjang[$item->id]))
                @php($nomor = $dipegang[$item->id] ?? null)
                <li class="pikat-kartu" wire:key="barang-{{ $item->id }}">
                    <div>
                        <img class="pikat-foto-kartu" src="{{ \App\Filament\Support\FotoBarang::url($item->coverPhoto) }}" alt="{{ $item->name }}" loading="lazy">
                        <p class="pikat-kecil">{{ $item->category->name }}</p>
                        <h2>{{ $item->name }}</h2>
                        <p class="pikat-spek">{{ collect([$item->manufacturer?->name, $item->specification])->filter()->implode(', ') }}</p>
                    </div>
                    <div class="pikat-peminjam">
                        @if ($item->available_count > 0)
                            <x-filament::badge color="success" icon="heroicon-m-check-circle">Tersedia {{ $item->available_count }} dari {{ $item->total_count }} unit</x-filament::badge>
                        @else
                            <x-filament::badge color="gray" icon="heroicon-m-no-symbol">Tersedia 0 dari {{ $item->total_count }} unit</x-filament::badge>
                        @endif
                        <p class="pikat-kecil">Sedang dipinjam: {{ $item->issued_count }}</p>
                        @if (filled($peminjam[$item->id] ?? []))
                            <ul>
                                @foreach ($peminjam[$item->id] as $teks)
                                    <li>{{ $teks }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($item->borrow_cutoff_time)
                            <p class="pikat-kecil">Dipinjamkan sampai {{ $item->cutoffLabel() }} WIB. Lewat jam itu masih bisa diajukan, Toolman yang memutuskan.</p>
                        @endif
                    </div>
                    <div class="pikat-kartu-bawah">
                        @if ($nomor !== null)
                            <x-filament::button color="gray" outlined disabled>Sudah kamu pinjam</x-filament::button>
                            <span class="pikat-nomor pikat-kecil">{{ $nomor }}</span>
                        @endif
                        @if ($dipilih)
                            <x-filament::badge color="info" icon="heroicon-m-shopping-bag">Di keranjang</x-filament::badge>
                            <x-filament::button wire:click="hapus({{ $item->id }})" color="gray" outlined>Hapus dari keranjang</x-filament::button>
                        @elseif ($nomor === null && $item->available_count > 0)
                            <x-filament::button wire:click="tambah({{ $item->id }})" outlined>Pinjam</x-filament::button>
                        @endif
                    </div>
                    @if ($item->available_count === 0)
                        <p class="pikat-kecil">Semua unit sedang dipakai, terpasang tetap, atau belum layak dipinjam.</p>
                    @endif
                </li>
            @endforeach
        </ul>

        <x-filament::pagination :paginator="$barang" />
    @endif
</x-filament-panels::page>
