{{-- Survei evaluasi (P33). Satu pertanyaan per layar; navigasi di browser, kiriman akhir divalidasi server. --}}
@php
    $versi = fn (string $berkas): int => (int) @filemtime(public_path($berkas));
    $konfigurasi = $this->konfigurasiSurvei();
    $bagian = \App\Support\Survei\BankSurvei::BAGIAN;
@endphp
<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/pikat-survei.css') }}?v={{ $versi('css/pikat-survei.css') }}">

    @if ($terkirim)
        <section class="pikat-survei-kartu" data-survei-selesai x-data x-init="try { Object.keys(localStorage).filter((k) => k.startsWith('pikat-survei:{{ auth()->id() }}:')).forEach((k) => localStorage.removeItem(k)) } catch (e) {}">
            <h2 class="pikat-survei-judul">Terima kasih, jawaban Anda sudah tersimpan</h2>

            <p>Masukan Anda membantu kami memperbaiki PIKAT.</p>

            @if ($peranLain = $this->peranLain())
                <p>
                    Ingin mencoba dari sisi lain? Keluar, lalu masuk dengan akun demo
                    {{ implode(' atau ', $peranLain) }}. Setelah keluar, Anda bisa mengisi survei lagi untuk peran itu.
                </p>
                <form method="post" action="{{ filament()->getLogoutUrl() }}">
                    @csrf
                    <button type="submit" class="pikat-survei-tombol pikat-survei-utama">Keluar dan coba peran lain</button>
                </form>
            @endif
        </section>
    @else
        <script src="{{ asset('js/pikat-survei.js') }}?v={{ $versi('js/pikat-survei.js') }}"></script>
        <div
            wire:ignore
            class="pikat-survei"
            data-survei
            x-data="pikatSurvei(@js($konfigurasi))"
            x-on:keydown.enter="enter($event)"
        >
            <div class="pikat-survei-progres" x-show="!ditolak">
                <p class="pikat-survei-progres-teks" id="pikat-survei-progres">
                    <span x-text="namaBagian">{{ $bagian[1] }}</span>
                    <span class="pikat-survei-progres-angka">Pertanyaan <span x-text="indeks + 1">1</span> dari <span x-text="urutan.length">{{ count(\App\Support\Survei\BankSurvei::pertanyaan()) }}</span></span>
                </p>
                <div class="pikat-survei-bilah" role="progressbar" aria-labelledby="pikat-survei-progres" aria-valuemin="0" x-bind:aria-valuemax="urutan.length" x-bind:aria-valuenow="indeks + 1">
                    <span x-bind:style="'width: ' + ((indeks + 1) / urutan.length * 100) + '%'"></span>
                </div>
            </div>

            <p class="pikat-survei-galat-umum" role="alert" x-show="galat._" x-text="galat._" x-cloak></p>

            <form class="pikat-survei-kartu" x-show="!ditolak" x-on:submit.prevent="lanjut()" x-on:pointerdown="lewatPenunjuk = true" x-on:keydown="lewatPenunjuk = false" novalidate>
                {{-- Honeypot: tidak terlihat dan tidak bisa difokus. Hanya bot yang mengisinya. --}}
                <div class="pikat-survei-madu" aria-hidden="true">
                    <label>Situs web <input type="text" name="situs_web" x-ref="situs" tabindex="-1" autocomplete="off"></label>
                </div>

                @foreach (\App\Support\Survei\BankSurvei::pertanyaan() as $p)
                    @php($id = 'survei-'.$p['kunci'])
                    <section
                        class="pikat-survei-soal"
                        data-soal="{{ $p['kunci'] }}"
                        x-show="sekarang === @js($p['kunci'])"
                        @if (! $loop->first) x-cloak @endif
                    >
                        @if (in_array($p['jenis'], ['teks', 'paragraf'], true))
                            <label for="{{ $id }}" class="pikat-survei-tanya" id="{{ $id }}-judul" tabindex="-1">
                                {{ $p['judul'] }}
                                @unless ($p['wajib'])<span class="pikat-survei-opsional">(opsional)</span>@endunless
                            </label>
                            @if ($p['bantuan'])<p class="pikat-survei-bantuan" id="{{ $id }}-bantuan">{{ $p['bantuan'] }}</p>@endif
                            @if ($p['jenis'] === 'teks')
                                <input type="text" id="{{ $id }}" class="pikat-survei-isian" maxlength="150" autocomplete="off"
                                    x-model="jawaban[@js($p['kunci'])]" placeholder="{{ $p['placeholder'] }}"
                                    x-bind:aria-invalid="galat[@js($p['kunci'])] ? 'true' : 'false'" aria-describedby="{{ $id }}-galat">
                            @else
                                <textarea id="{{ $id }}" class="pikat-survei-isian" rows="5" maxlength="2000"
                                    x-model="jawaban[@js($p['kunci'])]" placeholder="{{ $p['placeholder'] }}"
                                    x-bind:aria-invalid="galat[@js($p['kunci'])] ? 'true' : 'false'" aria-describedby="{{ $id }}-galat"></textarea>
                                <p class="pikat-survei-bantuan">Tekan Ctrl + Enter untuk lanjut.</p>
                            @endif
                        @else
                            <fieldset aria-describedby="{{ $id }}-galat">
                                <legend class="pikat-survei-tanya" id="{{ $id }}-judul" tabindex="-1">{{ $p['judul'] }}</legend>
                                @if ($p['bantuan'])<p class="pikat-survei-bantuan">{{ $p['bantuan'] }}</p>@endif

                                @if ($p['jenis'] === 'pilihan' || $p['jenis'] === 'banyak')
                                    <div class="pikat-survei-pilihan">
                                        @foreach ($p['opsi'] as $opsi)
                                            <label class="pikat-survei-opsi">
                                                @if ($p['jenis'] === 'pilihan')
                                                    <input type="radio" name="{{ $id }}" value="{{ $opsi }}" x-model="jawaban[@js($p['kunci'])]" x-on:change="pilih(@js($p['kunci']))">
                                                @else
                                                    <input type="checkbox" value="{{ $opsi }}" x-model="jawaban[@js($p['kunci'])]">
                                                @endif
                                                <span>{{ $opsi }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @if ($p['lainnya'])
                                        <div x-show="jawaban[@js($p['kunci'])] === @js($p['lainnya'])" x-cloak class="pikat-survei-lainnya">
                                            <label for="{{ $id }}-lainnya">Tuliskan {{ mb_strtolower($p['judul']) }}</label>
                                            <input type="text" id="{{ $id }}-lainnya" class="pikat-survei-isian" maxlength="100" x-model="jawaban[@js($p['kunci'].'_lainnya')]">
                                        </div>
                                    @endif
                                @else
                                    <div class="pikat-survei-skala">
                                        @foreach (range($p['min'], $p['max']) as $angka)
                                            <label class="pikat-survei-angka">
                                                <input type="radio" name="{{ $id }}" value="{{ $angka }}" x-model.number="jawaban[@js($p['kunci'])]" x-on:change="pilih(@js($p['kunci']))"
                                                    aria-label="{{ $angka }}{{ $angka === $p['min'] ? ', '.$p['kiri'] : '' }}{{ $angka === $p['max'] ? ', '.$p['kanan'] : '' }}">
                                                <span aria-hidden="true">{{ $angka }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="pikat-survei-ujung" aria-hidden="true">
                                        <span>{{ $p['min'] }} = {{ $p['kiri'] }}</span>
                                        <span>{{ $p['max'] }} = {{ $p['kanan'] }}</span>
                                    </div>
                                @endif
                            </fieldset>
                        @endif

                        <p class="pikat-survei-galat" id="{{ $id }}-galat" role="alert" x-show="galat[@js($p['kunci'])]" x-text="galat[@js($p['kunci'])]" x-cloak></p>
                    </section>
                @endforeach

                {{-- Panah saja; nama tombol tetap dibacakan lewat aria-label. Tombol terakhir tetap bertuliskan "Kirim jawaban". --}}
                <div class="pikat-survei-navigasi">
                    <button type="button" class="pikat-survei-tombol pikat-survei-panah" x-on:click="kembali()" x-bind:disabled="indeks === 0 || mengirim" aria-label="Kembali" title="Kembali">
                        <x-filament::icon icon="heroicon-m-arrow-left" class="pikat-survei-ikon" />
                    </button>
                    <button type="submit" class="pikat-survei-tombol pikat-survei-utama" x-bind:class="{ 'pikat-survei-panah': !terakhir }" x-bind:disabled="mengirim"
                        x-bind:aria-label="terakhir ? null : 'Lanjut'" x-bind:title="terakhir ? null : 'Lanjut'">
                        <span x-show="!terakhir" class="pikat-survei-ikon-wadah"><x-filament::icon icon="heroicon-m-arrow-right" class="pikat-survei-ikon" /></span>
                        <span x-show="terakhir && !mengirim" x-cloak>Kirim jawaban</span>
                        <span x-show="mengirim" x-cloak>Mengirim...</span>
                    </button>
                </div>
            </form>

            <section class="pikat-survei-kartu" x-show="ditolak" x-cloak>
                <h2 class="pikat-survei-judul" tabindex="-1" x-ref="ditolak">Terima kasih</h2>
                <p>Anda memilih tidak mengisi survei. Tidak ada jawaban yang disimpan.</p>
                <div class="pikat-survei-navigasi">
                    <button type="button" class="pikat-survei-tombol" x-on:click="ubahPersetujuan()">Ubah jawaban</button>
                </div>
            </section>
        </div>
    @endif
</x-filament-panels::page>
