<x-filament-panels::page>
    {{-- Status diperbarui lewat polling (App\Filament\Support\Polling). Berhenti selama modal atau layar ATM terbuka. --}}
    <div hidden data-pikat-segar @if ($konfirmasiAtm === null && ($jedaPoll = \App\Filament\Support\Polling::bila($this))) wire:poll.{{ $jedaPoll }} @endif></div>

    @if ($konfirmasiAtm !== null)
        @include('filament.student.konfirmasi-atm')
    @else
        @include('filament.student.spanduk-sanksi')

        @php
            $terblokir = $sanksi !== null;
            $sisaSlotKeranjang = max(0, $maksKeranjang - $totalKeranjang);
        @endphp

        <div
            class="pikat-pos"
            x-data="{
                fokusCari(event) {
                    if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
                    if (document.querySelector('.fi-modal-open')) return;
                    const aktif = document.activeElement;
                    if (aktif && aktif.matches('input, textarea, select, [contenteditable]')) return;
                    event.preventDefault();
                    this.$refs.cariInput?.focus();
                    this.$refs.cariInput?.select?.();
                },
            }"
            @keydown.window="fokusCari($event)"
        >
            <section class="pikat-pos-utama" aria-label="Daftar barang katalog">
                <div class="pikat-pos-kontrol">
                    <div class="pikat-segmen" role="group" aria-label="Jenis pengajuan">
                        {{-- data-tour dan aria-current dipakai tur demo (App\Filament\Support\TurDemo). --}}
                        <button
                            type="button"
                            wire:click="pilihTab('pinjam')"
                            @class(['pikat-segmen-btn', 'is-aktif' => $tab !== 'minta'])
                            aria-current="{{ $tab !== 'minta' ? 'true' : 'false' }}"
                            @if ($penandaPinjamTab = \App\Filament\Support\TurDemo::nilai('tab-pinjam')) data-tour="{{ $penandaPinjamTab }}" @endif
                        >
                            <x-filament::icon icon="heroicon-o-cube" class="pikat-ikon" />
                            <span>Pinjam Alat</span>
                            @if ($totalKeranjang > 0)
                                <span class="pikat-segmen-hitung pikat-nomor">{{ $totalKeranjang }}</span>
                            @endif
                        </button>
                        <button
                            type="button"
                            wire:click="pilihTab('minta')"
                            @class(['pikat-segmen-btn', 'is-aktif' => $tab === 'minta'])
                            aria-current="{{ $tab === 'minta' ? 'true' : 'false' }}"
                            @if ($penandaMintaTab = \App\Filament\Support\TurDemo::nilai('tab-minta')) data-tour="{{ $penandaMintaTab }}" @endif
                        >
                            <x-filament::icon icon="heroicon-o-clipboard-document-list" class="pikat-ikon" />
                            <span>Minta Bahan</span>
                            @if ($totalMinta > 0)
                                <span class="pikat-segmen-hitung pikat-nomor">{{ $totalMinta }}</span>
                            @endif
                        </button>
                    </div>
                </div>

                {{-- pikat-saring menjadi sasaran langkah pertama Pengenalan siswa (App\Filament\Support\Pengenalan). --}}
                <div class="pikat-saring">
                    <div class="pikat-pos-cari" @if ($penandaCari = \App\Filament\Support\TurDemo::nilai('cari-barang')) data-tour="{{ $penandaCari }}" @endif>
                        <label for="cari-katalog">Cari barang</label>
                        <div class="pikat-pos-cari-kotak">
                            <x-filament::icon icon="heroicon-o-magnifying-glass" class="pikat-pos-cari-ikon" />
                            <input
                                id="cari-katalog"
                                x-ref="cariInput"
                                type="search"
                                wire:model.live.debounce.300ms="cari"
                                placeholder="{{ $tab === 'minta' ? 'Cari nama bahan atau spesifikasi...' : 'Cari tipe, pabrikan, model, atau spesifikasi...' }}"
                                autocomplete="off"
                            >
                            <kbd class="pikat-kbd" aria-hidden="true">/</kbd>
                        </div>
                    </div>

                    @if ($daftarKategori->isNotEmpty())
                        <div class="pikat-chip-wrap">
                            <div class="pikat-chip-bar" role="group" aria-label="Saring kategori">
                                <button
                                    type="button"
                                    wire:click="pilihKategori('')"
                                    @class(['pikat-chip', 'is-aktif' => $kategori === ''])
                                    aria-pressed="{{ $kategori === '' ? 'true' : 'false' }}"
                                >
                                    Semua
                                </button>
                                @foreach ($daftarKategori as $id => $nama)
                                    <button
                                        type="button"
                                        wire:click="pilihKategori('{{ $id }}')"
                                        @class(['pikat-chip', 'is-aktif' => $kategori === (string) $id])
                                        aria-pressed="{{ $kategori === (string) $id ? 'true' : 'false' }}"
                                    >
                                        {{ $nama }}
                                    </button>
                                @endforeach
                            </div>

                            @if ($kategori !== '' && $daftarTipe->isNotEmpty())
                                <div class="pikat-chip-bar is-tipe" role="group" aria-label="Saring tipe barang">
                                    <button
                                        type="button"
                                        wire:click="pilihTipe('')"
                                        @class(['pikat-chip', 'is-halus', 'is-aktif' => $tipe === ''])
                                        aria-pressed="{{ $tipe === '' ? 'true' : 'false' }}"
                                    >
                                        Semua tipe
                                    </button>
                                    @foreach ($daftarTipe as $id => $nama)
                                        <button
                                            type="button"
                                            wire:click="pilihTipe('{{ $id }}')"
                                            @class(['pikat-chip', 'is-halus', 'is-aktif' => $tipe === (string) $id])
                                            aria-pressed="{{ $tipe === (string) $id ? 'true' : 'false' }}"
                                        >
                                            {{ $nama }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($barang->isEmpty())
                    <div class="pikat-pos-kosong">
                        <x-filament::empty-state
                            icon="heroicon-o-magnifying-glass"
                            heading="Barang tidak ditemukan"
                            description="Coba kata kunci lain atau tampilkan semua kategori."
                        >
                            @if ($cari !== '' || $kategori !== '' || $tipe !== '')
                                <x-slot name="footer">
                                    <x-filament::button
                                        type="button"
                                        color="gray"
                                        outlined
                                        wire:click="$set('cari', ''); pilihKategori('')"
                                    >
                                        Tampilkan semua barang
                                    </x-filament::button>
                                </x-slot>
                            @endif
                        </x-filament::empty-state>
                    </div>
                @elseif ($tab === 'minta')
                    @include('filament.student.katalog-minta')

                    <x-filament::pagination :paginator="$barang" />
                @else
                    <ul class="pikat-kartu-daftar">
                        @foreach ($barang as $kartu)
                            @php
                                $jumlah = $isiKeranjang[$kartu->kunci] ?? 0;
                                $pegang = $dipegang[$kartu->kunci] ?? null;
                                $boleh = $kartu->bolehDiambil($pegang['jumlah'] ?? 0);
                                $item = $kartu->jenis->first();
                                $tersedia = $kartu->tersedia();
                                $total = max(1, $kartu->total());
                                $persen = $tersedia === 0 ? 0 : max(8, (int) round(($tersedia / $total) * 100));
                                $statusStok = match (true) {
                                    $tersedia === 0 => 'is-habis',
                                    $tersedia <= 2 || ($tersedia / $total) <= 0.35 => 'is-menipis',
                                    default => 'is-aman',
                                };
                            @endphp
                            <li @class(['pikat-kartu', 'is-habis' => $tersedia === 0, 'is-dipilih' => $jumlah > 0]) wire:key="kartu-{{ $kartu->id() }}">
                                <div class="pikat-kartu-media">
                                    <img
                                        class="pikat-foto-kartu"
                                        src="{{ \App\Filament\Support\FotoBarang::url($kartu->foto(), $kartu->kelompok ?? $item) }}"
                                        alt="{{ $kartu->nama }}"
                                        width="160" height="120"
                                        loading="lazy"
                                    >
                                </div>

                                <div class="pikat-kartu-isi">
                                    <h2>{{ $kartu->kelompok === null && $item->type ? $item->type->name : $kartu->nama }}</h2>
                                    @if ($kartu->kelompok !== null)
                                        <p class="pikat-spek">{{ $kartu->jenis->count() }} merek dan model</p>
                                    @else
                                        <p class="pikat-spek">{{ collect([$item->manufacturer?->name, $item->type ? $item->model : null])->filter()->implode(' ') }}</p>
                                    @endif

                                    <div class="pikat-stok">
                                        <p @class(['pikat-ada', $statusStok])>
                                            Tersedia {{ $tersedia }} dari {{ $kartu->total() }} unit
                                        </p>
                                        <div class="pikat-stok-bar" aria-hidden="true">
                                            <span @class(['pikat-stok-isi', $statusStok]) style="width: {{ $tersedia === 0 ? 12 : $persen }}%"></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="pikat-kartu-bawah">
                                    @if ($boleh > 0 || $jumlah > 0)
                                        @include('filament.student.pengatur-jumlah', [
                                            'varian' => 'kartu',
                                            'batas' => $boleh,
                                            'terblokir' => $terblokir,
                                            'sisaSlot' => $sisaSlotKeranjang,
                                            'penandaPinjam' => $jumlah === 0 && $boleh > 0 ? \App\Filament\Support\TurDemo::nilai('aksi-pinjam') : null,
                                        ])
                                    @elseif ($kartu->jatahHabis($pegang['jumlah'] ?? 0))
                                        <p class="pikat-kartu-status is-penuh">Jatah untuk barang ini sudah penuh.</p>
                                    @else
                                        <p class="pikat-kartu-status is-habis">Semua unit sedang dipakai.</p>
                                    @endif
                                </div>

                                {{-- wire:ignore.self: rincian yang dibuka tidak tertutup lagi oleh polling. --}}
                                <details class="pikat-rincian" wire:ignore.self>
                                    <summary aria-label="Rincian {{ $kartu->nama }}">Rincian</summary>
                                    <p>{{ $item->category->name }}</p>
                                    @if ($kartu->kelompok !== null)
                                        <ul>
                                            @foreach ($kartu->jenis as $jenis)
                                                <li>{{ \App\Support\Ringkas::lengkap($jenis) }}: {{ $jenis->available_count }} dari {{ $jenis->total_count }} unit</li>
                                            @endforeach
                                        </ul>
                                        <p>Toolman yang memilih unitnya.</p>
                                    @elseif (filled($item->specification) && $item->specification !== $item->model)
                                        <p>{{ $item->specification }}</p>
                                    @endif
                                    @if ($kartu->batas !== null)
                                        <p>Maksimal {{ $kartu->batas }} unit per siswa.</p>
                                    @endif
                                    @if ($kartu->dipinjam() > 0)
                                        <p>Sedang dipinjam: {{ $kartu->dipinjam() }}</p>
                                    @endif
                                    @if (filled($peminjam[$kartu->kunci] ?? []))
                                        <ul>
                                            @foreach ($peminjam[$kartu->kunci] as $teks)
                                                <li>{{ $teks }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($kartu->kelengkapan())
                                        <p>{{ $kartu->kelengkapan() }}</p>
                                    @endif
                                    @if ($kartu->labelBatasJam())
                                        <p>Dipinjamkan sampai {{ $kartu->labelBatasJam() }} WIB. Lewat jam itu masih bisa diajukan, Toolman yang memutuskan.</p>
                                    @endif
                                    @if ($pegang)
                                        <p>Sudah diajukan atau dipinjam: {{ $pegang['jumlah'] }} unit</p>
                                        <p class="pikat-nomor">{{ implode(', ', $pegang['nomor']) }}</p>
                                    @endif
                                    @if ($jumlah === 0 && $boleh <= 0)
                                        <p>{{ $kartu->jatahHabis($pegang['jumlah'] ?? 0) ? 'Kembalikan dulu untuk meminjam lagi.' : 'Semua unit sedang dipakai atau belum layak dipinjam.' }}</p>
                                    @endif
                                </details>
                            </li>
                        @endforeach
                    </ul>

                    <x-filament::pagination :paginator="$barang" />
                @endif
            </section>

            <aside class="pikat-pos-keranjang pikat-keranjang" aria-label="{{ $tab === 'minta' ? 'Keranjang permintaan bahan' : 'Keranjang pinjaman alat' }}">
                <div class="pikat-pos-keranjang-kepala">
                    <span class="pikat-pos-keranjang-ikon" aria-hidden="true">
                        <x-filament::icon icon="heroicon-o-shopping-bag" class="pikat-ikon" />
                    </span>
                    <div>
                        <h2>{{ $tab === 'minta' ? 'Keranjang Bahan' : 'Keranjang Pinjaman' }}</h2>
                        <p aria-live="polite">
                            @if ($tab === 'minta')
                                {{ $totalMinta === 0 ? 'Belum ada barang yang diminta.' : "Diminta: {$totalMinta} jenis barang" }}
                            @else
                                {{ $totalKeranjang === 0 ? 'Keranjang kosong.' : "Keranjang: {$totalKeranjang} unit" }}
                            @endif
                        </p>
                    </div>
                </div>

                <div class="pikat-pos-keranjang-isi">
                    @if ($tab === 'minta')
                        @if ($daftarMintaKeranjang->isNotEmpty())
                            <ul class="pikat-pos-keranjang-daftar">
                                @foreach ($daftarMintaKeranjang as $itemMinta)
                                    <li wire:key="keranjang-minta-{{ $itemMinta->id }}">
                                        <div class="pikat-pos-keranjang-item">
                                            <strong>{{ $itemMinta->name }}</strong>
                                            <span class="pikat-kecil">Tersedia {{ $itemMinta->stockBalance->label($itemMinta->availableStock()) }}</span>
                                        </div>
                                        <button
                                            type="button"
                                            class="pikat-pos-hapus"
                                            wire:click="hapusMinta({{ $itemMinta->id }})"
                                            aria-label="Hapus {{ $itemMinta->name }} dari permintaan"
                                        >
                                            <x-filament::icon icon="heroicon-o-trash" class="pikat-ikon" />
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="pikat-pos-keranjang-catatan">
                                Jumlah tiap bahan diisi pada langkah berikutnya. Barang habis pakai tidak perlu dikembalikan.
                            </p>
                        @else
                            <div class="pikat-pos-keranjang-kosong">
                                <p>Belum ada bahan dipilih. Barang di sini habis dipakai dan tidak dikembalikan.</p>
                            </div>
                        @endif
                    @else
                        @if ($barisKeranjang->isNotEmpty())
                            <ul class="pikat-pos-keranjang-daftar">
                                @foreach ($barisKeranjang as ['kartu' => $kartuKeranjang, 'jumlah' => $jumlahKeranjang, 'batas' => $batasKeranjang])
                                    <li wire:key="keranjang-pinjam-{{ $kartuKeranjang->id() }}">
                                        <div class="pikat-pos-keranjang-item">
                                            <strong>{{ $kartuKeranjang->nama }}</strong>
                                            @if ($kartuKeranjang->kelengkapan())
                                                <span class="pikat-kecil">{{ $kartuKeranjang->kelengkapan() }}</span>
                                            @endif
                                        </div>
                                        <div class="pikat-pos-keranjang-kontrol">
                                            <div class="pikat-pos-stepper-kecil" role="group" aria-label="Ubah jumlah {{ $kartuKeranjang->nama }} di keranjang">
                                                <button
                                                    type="button"
                                                    wire:click="kurang({{ $kartuKeranjang->id() }})"
                                                    aria-label="Kurangi {{ $kartuKeranjang->nama }} di keranjang"
                                                >
                                                    <x-filament::icon icon="heroicon-m-minus" class="pikat-ikon" />
                                                </button>
                                                <span class="pikat-nomor">{{ $jumlahKeranjang }}</span>
                                                <button
                                                    type="button"
                                                    wire:click="tambah({{ $kartuKeranjang->id() }})"
                                                    aria-disabled="{{ $jumlahKeranjang >= $batasKeranjang ? 'true' : 'false' }}"
                                                    aria-label="Tambah {{ $kartuKeranjang->nama }} di keranjang"
                                                >
                                                    <x-filament::icon icon="heroicon-m-plus" class="pikat-ikon" />
                                                </button>
                                            </div>
                                            <button
                                                type="button"
                                                class="pikat-pos-hapus"
                                                wire:click="hapus({{ $kartuKeranjang->id() }})"
                                                aria-label="Hapus {{ $kartuKeranjang->nama }} dari keranjang"
                                            >
                                                <x-filament::icon icon="heroicon-o-trash" class="pikat-ikon" />
                                            </button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            @if ($lewatBatas->isNotEmpty())
                                <p class="pikat-pos-batas-jam" role="note">
                                    <x-filament::icon icon="heroicon-o-clock" class="pikat-ikon" />
                                    <span>Sebagian barang sudah melewati batas jam pinjam. Konfirmasi tersedia saat mengajukan.</span>
                                </p>
                            @endif

                            <p class="pikat-pos-keranjang-catatan">
                                Tujuan dan {{ strtolower(__('peminjaman.waktu_kembali')) }} diisi saat menekan tombol di bawah.
                            </p>
                        @else
                            <div class="pikat-pos-keranjang-kosong">
                                <p>Belum ada alat dipilih. Pilih barang yang ingin dipinjam di daftar kiri.</p>
                            </div>
                        @endif
                    @endif
                </div>

                <div class="pikat-pos-keranjang-aksi">
                    @if ($tab === 'minta')
                        @if ($totalMinta > 0)
                            {{ $this->ajukanMintaAction }}
                        @else
                            <button type="button" class="pikat-pos-cta-nonaktif" disabled>Ajukan permintaan</button>
                        @endif
                    @else
                        @if ($totalKeranjang > 0)
                            {{ $this->ajukanAction }}
                        @else
                            <button type="button" class="pikat-pos-cta-nonaktif" disabled>Ajukan pinjaman</button>
                        @endif
                    @endif
                </div>
            </aside>
        </div>
    @endif
</x-filament-panels::page>
