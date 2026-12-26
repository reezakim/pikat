<x-filament-panels::page>
    {{-- Status diperbarui lewat polling (App\Filament\Support\Polling). Berhenti selama ada modal terbuka. --}}
    <div hidden data-pikat-segar @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    @include('filament.student.spanduk-sanksi')

    <x-filament::tabs label="Jenis pengajuan">
        {{-- data-tour: penanda tur demo (App\Filament\Support\TurDemo), tidak dirender di luar demo. --}}
        <x-filament::tabs.item :active="$tab !== 'minta'" wire:click="pilihTab('pinjam')" :data-tour="\App\Filament\Support\TurDemo::nilai('tab-pinjam')">Pinjam</x-filament::tabs.item>
        <x-filament::tabs.item :active="$tab === 'minta'" wire:click="pilihTab('minta')" :data-tour="\App\Filament\Support\TurDemo::nilai('tab-minta')">Minta</x-filament::tabs.item>
    </x-filament::tabs>

    <div class="pikat-saring">
        <div class="pikat-cari" @if ($penandaCari = \App\Filament\Support\TurDemo::nilai('cari-barang')) data-tour="{{ $penandaCari }}" @endif>
            <label for="cari-katalog">Cari barang</label>
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                <x-filament::input id="cari-katalog" type="search" wire:model.live.debounce.400ms="cari" placeholder="Tipe, pabrikan, model, atau spesifikasi" />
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
        @if ($daftarTipe->isNotEmpty())
            <div class="pikat-kategori">
                <label for="tipe-katalog">Tipe</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="tipe-katalog" wire:model.live="tipe">
                        <option value="">Semua tipe</option>
                        @foreach ($daftarTipe as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        @endif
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
            @foreach ($barang as $kartu)
                @php($jumlah = $isiKeranjang[$kartu->kunci] ?? 0)
                @php($pegang = $dipegang[$kartu->kunci] ?? null)
                @php($boleh = $kartu->bolehDiambil($pegang['jumlah'] ?? 0))
                @php($item = $kartu->jenis->first())
                <li class="pikat-kartu" wire:key="kartu-{{ $kartu->id() }}">
                    <div>
                        <img class="pikat-foto-kartu" src="{{ \App\Filament\Support\FotoBarang::url($kartu->foto()) }}" alt="{{ $kartu->nama }}" loading="lazy">
                        <p class="pikat-kecil">{{ $item->category->name }}</p>
                        @if ($kartu->kelompok !== null)
                            <h2>{{ $kartu->nama }}</h2>
                            {{-- wire:ignore.self: rincian yang dibuka tidak tertutup lagi oleh polling. --}}
                            <details class="pikat-rincian" wire:ignore.self>
                                <summary>Merek dan model</summary>
                                <ul>
                                    @foreach ($kartu->jenis as $jenis)
                                        <li>{{ \App\Support\Ringkas::lengkap($jenis) }}: {{ $jenis->available_count }} dari {{ $jenis->total_count }} unit</li>
                                    @endforeach
                                </ul>
                                <p>Toolman yang memilih unitnya.</p>
                            </details>
                        @elseif ($item->type)
                            <h2>{{ $item->type->name }}</h2>
                            <p class="pikat-spek">Pabrikan: {{ $item->manufacturer->name ?? 'Tidak diketahui' }}</p>
                            <p class="pikat-spek">Model: {{ $item->model ?? 'Tidak diketahui' }}</p>
                            <p class="pikat-spek">{{ $item->specification }}</p>
                        @else
                            <h2>{{ $item->name }}</h2>
                            <p class="pikat-spek">{{ collect([$item->manufacturer?->name, $item->specification])->filter()->implode(', ') }}</p>
                        @endif
                    </div>
                    <div class="pikat-peminjam">
                        @if ($kartu->tersedia() > 0)
                            <x-filament::badge color="success" icon="heroicon-m-check-circle">Tersedia {{ $kartu->tersedia() }} dari {{ $kartu->total() }} unit</x-filament::badge>
                        @else
                            <x-filament::badge color="gray" icon="heroicon-m-no-symbol">Tersedia 0 dari {{ $kartu->total() }} unit</x-filament::badge>
                        @endif
                        <p class="pikat-kecil">Sedang dipinjam: {{ $kartu->dipinjam() }}.@if ($kartu->batas !== null) Maksimal {{ $kartu->batas }} unit per siswa.@endif</p>
                        @if (filled($peminjam[$kartu->kunci] ?? []))
                            <ul>
                                @foreach ($peminjam[$kartu->kunci] as $teks)
                                    <li>{{ $teks }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($kartu->kelengkapan())
                            <p class="pikat-kecil">{{ $kartu->kelengkapan() }}</p>
                        @endif
                        @if ($kartu->labelBatasJam())
                            <p class="pikat-kecil">Dipinjamkan sampai {{ $kartu->labelBatasJam() }} WIB. Lewat jam itu masih bisa diajukan, Toolman yang memutuskan.</p>
                        @endif
                        @if ($pegang)
                            <x-filament::badge color="info" icon="heroicon-m-clipboard-document-list">Sudah diajukan atau dipinjam: {{ $pegang['jumlah'] }} unit</x-filament::badge>
                            <p class="pikat-nomor pikat-kecil">{{ implode(', ', $pegang['nomor']) }}</p>
                        @endif
                    </div>
                    <div class="pikat-kartu-bawah">
                        @if ($jumlah > 0)
                            @include('filament.student.pengatur-jumlah', ['batas' => $boleh])
                            <x-filament::button wire:click="hapus({{ $kartu->id() }})" color="gray" outlined>Hapus dari keranjang</x-filament::button>
                        @elseif ($boleh > 0)
                            <x-filament::button wire:click="tambah({{ $kartu->id() }})" outlined :data-tour="\App\Filament\Support\TurDemo::nilai('aksi-pinjam')">Pinjam</x-filament::button>
                        @elseif ($kartu->jatahHabis($pegang['jumlah'] ?? 0))
                            <p class="pikat-kecil">Jatah untuk barang ini sudah penuh. Kembalikan dulu untuk meminjam lagi.</p>
                        @else
                            <p class="pikat-kecil">Semua unit sedang dipakai atau belum layak dipinjam.</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        <x-filament::pagination :paginator="$barang" />
    @endif
</x-filament-panels::page>
