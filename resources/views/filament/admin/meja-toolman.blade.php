<x-filament-panels::page>
    {{-- Ringkasan toolbar diperbarui lewat polling & sinyal real-time (App\Filament\Support\Polling). Tertahan saat modal terbuka atau mengetik di #cari-meja. --}}
    <div hidden data-pikat-segar @if ($jedaPoll = \App\Filament\Support\Polling::bila($this)) wire:poll.{{ $jedaPoll }} @endif></div>

    @if (\App\Support\Push::ajakan())
        @include('filament.partials.ajakan-push', ['judul' => 'Mau dikabari di HP saat ada pengajuan?'])
    @endif

    <div class="pikat-meja-toolbar">
        <div class="pikat-meja-kontrol">
            <div class="pikat-meja-cari">
                <label for="cari-meja">Cari antrean</label>
                <div class="pikat-meja-cari-baris">
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input
                            id="cari-meja"
                            type="search"
                            wire:model.live.debounce.400ms="cari"
                            placeholder="Nama, kelas, nomor inventaris, atau alat"
                        />
                    </x-filament::input.wrapper>

                    @can('manageLabels', \App\Models\Asset::class)
                        <button
                            type="button"
                            class="pikat-qr-btn"
                            data-pikat-qr-trigger="meja-toolman"
                        >
                            <x-filament::icon icon="heroicon-o-qr-code" class="pikat-ikon" aria-hidden="true" />
                            <span>Scan QR</span>
                        </button>
                        <button
                            type="button"
                            class="pikat-qr-btn pikat-hp-btn"
                            data-pikat-hp-trigger="meja-toolman"
                        >
                            <x-filament::icon icon="heroicon-o-device-phone-mobile" class="pikat-ikon" aria-hidden="true" />
                            <span>Hubungkan HP</span>
                        </button>
                        <button
                            type="button"
                            wire:ignore
                            class="pikat-hp-indikator"
                            data-pikat-hp-indikator
                            data-pikat-hp-trigger="meja-toolman"
                            hidden
                        >
                            <span class="pikat-hp-indikator-ikon" aria-hidden="true"></span>
                            <span>HP terhubung</span>
                        </button>
                    @endcan
                </div>
                <p
                    wire:ignore
                    class="pikat-qr-umpan"
                    data-pikat-qr-status="meja-toolman"
                    role="status"
                    aria-live="polite"
                    hidden
                ></p>
            </div>

            <div class="pikat-segmen pikat-meja-filter" role="group" aria-label="Saring jenis pengajuan">
                @foreach (['semua' => 'Semua', 'pinjam' => 'Pinjam Alat', 'minta' => 'Minta Bahan'] as $kunci => $label)
                    <button
                        type="button"
                        wire:click="pilihJenis('{{ $kunci }}')"
                        @class(['pikat-segmen-btn', 'is-aktif' => $jenis === $kunci])
                        aria-pressed="{{ $jenis === $kunci ? 'true' : 'false' }}"
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="pikat-meja-ringkas" role="status" aria-live="polite">
            <span @class(['pikat-ringkas-pil', 'is-tunggu' => $ringkasan['menunggu'] > 0, 'is-nol' => $ringkasan['menunggu'] === 0])>
                <strong class="pikat-nomor">{{ $ringkasan['menunggu'] }}</strong>
                <span>Menunggu</span>
            </span>
            <span @class(['pikat-ringkas-pil', 'is-siap' => $ringkasan['siap'] > 0, 'is-nol' => $ringkasan['siap'] === 0])>
                <strong class="pikat-nomor">{{ $ringkasan['siap'] }}</strong>
                <span>Siap Ambil</span>
            </span>
            <span @class([
                'pikat-ringkas-pil',
                'is-pinjam' => $ringkasan['dipinjam'] > 0,
                'is-terlambat' => $ringkasan['terlambat'] > 0,
                'is-nol' => $ringkasan['dipinjam'] === 0,
            ])>
                <strong class="pikat-nomor">{{ $ringkasan['dipinjam'] }}</strong>
                <span>Dipinjam</span>
                @if ($ringkasan['terlambat'] > 0)
                    <span class="pikat-ringkas-terlambat">({{ $ringkasan['terlambat'] }} Terlambat)</span>
                @endif
            </span>
            <span @class(['pikat-ringkas-pil', 'is-periksa' => $ringkasan['periksa'] > 0, 'is-nol' => $ringkasan['periksa'] === 0])>
                <strong class="pikat-nomor">{{ $ringkasan['periksa'] }}</strong>
                <span>Periksa</span>
            </span>
        </div>
    </div>

    {{-- Kiri: antrean aktif yang ditunggu orang. Kanan: pekerjaan sela saat meja Toolman sepi. --}}
    <div class="pikat-meja">
        <div class="pikat-antrean pikat-meja-utama">
            <div class="pikat-meja-kolom" aria-hidden="true">
                <span>Peminjam</span>
                <span>Alat</span>
                <span>Waktu kembali</span>
                <span class="pikat-meja-kolom-aksi">Tindakan</span>
            </div>

            @foreach ($antrean as $widget)
                @livewire($widget, ['cari' => $cari, 'jenis' => $jenis], key($widget))
            @endforeach

            {{-- Pembuka baris antrean kosong. Urutannya diatur di pikat.css agar berpindah sendiri saat polling. --}}
            <span class="pikat-antre-putus" aria-hidden="true"></span>
            <span class="pikat-antre-pembuka" aria-hidden="true">{{ filled($cari) || $jenis !== 'semua' ? 'Tidak ada yang cocok di:' : 'Kosong:' }}</span>
        </div>

        <aside class="pikat-antrean pikat-meja-sela" aria-labelledby="judul-pekerjaan-sela">
            <h2 id="judul-pekerjaan-sela" class="pikat-sela-judul">
                <x-filament::icon icon="heroicon-o-clipboard-document-list" class="pikat-ikon" aria-hidden="true" />
                Pekerjaan Sela
            </h2>

            @foreach ($sela as $widget)
                @livewire($widget, ['cari' => $cari, 'jenis' => 'semua'], key($widget))
            @endforeach

            <span class="pikat-antre-putus" aria-hidden="true"></span>
            <span class="pikat-antre-pembuka" aria-hidden="true">{{ filled($cari) ? 'Tidak ada yang cocok di:' : 'Kosong:' }}</span>
        </aside>
    </div>
</x-filament-panels::page>
