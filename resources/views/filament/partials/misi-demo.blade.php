{{-- Panel "Misi demo". Hanya dirender di APP_ENV=demo untuk siswa, toolman, dan kaprog (App\Filament\Support\MisiDemo). --}}
@php
    $total = count($langkah);
    $versi = fn (string $berkas): int => (int) @filemtime(public_path($berkas));
@endphp
<link rel="stylesheet" href="{{ asset('css/pikat-misi-demo.css') }}?v={{ $versi('css/pikat-misi-demo.css') }}">
<script src="{{ asset('js/pikat-misi-demo.js') }}?v={{ $versi('js/pikat-misi-demo.js') }}"></script>

<div
    class="pikat-misi"
    data-misi-demo="{{ $peran }}"
    x-data="pikatMisiDemo(@js(['peran' => $peran, 'total' => $total, 'survei' => $survei]))"
    x-on:keydown.escape="tutup()"
    x-on:pikat-misi-centang.window="tandai($event.detail.indeks)"
    x-on:pikat-misi-tutup.window="tutupDiam()"
>
    <button
        type="button"
        class="pikat-misi-tombol"
        x-ref="tombol"
        x-on:click="alih()"
        aria-controls="pikat-misi-laci"
        aria-expanded="false"
        x-bind:aria-expanded="buka ? 'true' : 'false'"
    >
        <x-filament::icon icon="heroicon-o-clipboard-document-check" class="pikat-misi-ikon" />
        <span>Misi demo <span x-text="selesai + '/' + total">0/{{ $total }}</span></span>
    </button>

    <section
        id="pikat-misi-laci"
        class="pikat-misi-laci"
        x-ref="laci"
        x-cloak
        x-show="buka"
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="false"
        aria-labelledby="pikat-misi-judul"
        tabindex="-1"
    >
        <header class="pikat-misi-kepala">
            <h2 id="pikat-misi-judul">{{ $judul }}</h2>
            <button type="button" class="pikat-misi-tutup" x-on:click="tutup()" aria-label="Tutup misi">
                <x-filament::icon icon="heroicon-o-x-mark" class="pikat-misi-ikon" />
            </button>
        </header>

        <p class="pikat-misi-progres-teks" id="pikat-misi-progres">
            <span x-text="selesai">0</span> dari {{ $total }} misi selesai
        </p>
        <div
            class="pikat-misi-bilah"
            role="progressbar"
            aria-labelledby="pikat-misi-progres"
            aria-valuemin="0"
            aria-valuemax="{{ $total }}"
            aria-valuenow="0"
            x-bind:aria-valuenow="selesai"
        >
            <span x-bind:style="'width: ' + (selesai / total * 100) + '%'" style="width: 0%"></span>
        </div>

        <div class="pikat-misi-selesai" x-show="semua" x-cloak role="status">
            <p><strong>Semua misi selesai.</strong> Terima kasih sudah mencoba PIKAT. Ceritakan pengalamanmu lewat survei di dalam PIKAT.</p>
            @if ($survei)
                <a class="pikat-misi-utama" href="{{ $survei }}" x-bind:href="tautan()" x-on:click="keSurvei()">Isi survei</a>
            @endif
        </div>

        <ol class="pikat-misi-daftar">
            @foreach ($langkah as $i => $isi)
                <li x-bind:class="{ 'pikat-misi-beres': centang[{{ $i }}] }">
                    <label>
                        <input
                            type="checkbox"
                            x-bind:checked="centang[{{ $i }}]"
                            x-on:change="ubah({{ $i }}, $event.target.checked)"
                        >
                        <span><span class="pikat-misi-nomor">{{ $i + 1 }}.</span> {{ \App\Filament\Support\MisiDemo::teks($isi['teks']) }}</span>
                    </label>
                    @if (filled($isi['catatan'] ?? null))
                        <p class="pikat-misi-catatan">Catatan: {{ \App\Filament\Support\MisiDemo::teks($isi['catatan']) }}</p>
                    @endif
                </li>
            @endforeach
        </ol>

        {{-- Tur terpandu (P34): mulai lagi dari langkah pertama. --}}
        <button type="button" class="pikat-misi-sekunder" x-on:click="ulangiTur()">Ulangi tur</button>

        @if ($survei)
            <a class="pikat-misi-sekunder" href="{{ $survei }}" x-bind:href="tautan()" x-on:click="keSurvei()">Sudah cukup mencoba? Isi survei</a>
        @endif
    </section>
</div>

@include('filament.partials.tur-demo', ['tur' => $tur])
