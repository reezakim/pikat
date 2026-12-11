{{--
    Tur terpandu demo (P34). Hanya dirender dari partial Misi demo, jadi gerbangnya sama: APP_ENV=demo, siswa, toolman,
    dan kaprog yang sudah login. Skrip, gaya, GSAP, dan driver.js dibundel Vite di resources/js/pikat-tur.js.
    Sambutan tersembunyi sampai skrip memutuskan menampilkannya (pertama kali peran ini masuk di browser ini).
--}}
@php
    // Simpul alur peminjaman. "peran" menandai simpul yang dikerjakan peran yang sedang dipakai.
    $simpul = [
        ['teks' => 'Siswa mengajukan', 'peran' => ['siswa']],
        ['teks' => 'Toolman menyetujui', 'peran' => ['toolman']],
        ['teks' => 'Diserahkan', 'peran' => ['toolman']],
        ['teks' => 'Dikembalikan', 'peran' => ['siswa', 'toolman']],
        ['teks' => 'Diperiksa', 'peran' => ['toolman']],
        ['teks' => 'Kaprog menindaklanjuti bila rusak', 'peran' => ['kaprog']],
    ];
@endphp

<script type="application/json" id="pikat-tur-data">@json($tur)</script>
@vite('resources/js/pikat-tur.js')

{{-- "Coba peran lain": keluar, lalu masuk dengan akun demo peran lain. --}}
<form method="post" action="{{ filament()->getLogoutUrl() }}" id="pikat-tur-keluar" hidden>
    @csrf
</form>

<div class="pikat-tur-sambutan" data-tur-sambutan hidden>
    <div
        class="pikat-tur-sambutan-kotak"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pikat-tur-sambutan-judul"
        aria-describedby="pikat-tur-sambutan-isi"
        tabindex="-1"
    >
        <p class="pikat-tur-peran">Kamu masuk sebagai <strong>{{ $tur['label'] }}</strong></p>
        <h2 id="pikat-tur-sambutan-judul">Selamat datang di demo PIKAT</h2>
        <p id="pikat-tur-sambutan-isi">PIKAT mencatat peminjaman barang lab TKJ, dari pengajuan siswa sampai barang selesai diperiksa.</p>

        <figure class="pikat-alur" data-tur-alur>
            <figcaption class="pikat-tur-sr">Alur peminjaman di PIKAT. Bagian yang kamu kerjakan sebagai {{ $tur['label'] }} ditandai "Peranmu".</figcaption>
            <ol class="pikat-alur-simpul">
                @foreach ($simpul as $i => $satu)
                    @php($milik = in_array($tur['peran'], $satu['peran'], true))
                    <li @class(['pikat-alur-satu', 'is-peran' => $milik]) data-tur-simpul>
                        <span class="pikat-alur-nomor" aria-hidden="true">{{ $i + 1 }}</span>
                        <span class="pikat-alur-teks">
                            {{ $satu['teks'] }}
                            @if ($milik)
                                <span class="pikat-alur-milik">Peranmu</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
            {{-- Kartu barang yang bergerak melewati simpul. Hiasan untuk mata saja: urutannya sudah dibacakan dari daftar di atas. --}}
            <div class="pikat-alur-kartu" data-tur-kartu aria-hidden="true">
                <x-filament::icon icon="heroicon-o-cube" class="pikat-alur-kartu-ikon" />
                <span data-tur-kartu-teks>Switch</span>
            </div>
        </figure>

        <div class="pikat-tur-kendali" data-tur-kendali>
            <button type="button" class="pikat-tur-tautan" data-tur-aksi="ulang">Putar ulang alur</button>
            <button type="button" class="pikat-tur-tautan" data-tur-aksi="lewati-animasi">Lewati animasi</button>
        </div>

        <div class="pikat-tur-tombol">
            <button type="button" class="pikat-tur-utama" data-tur-aksi="mulai">Mulai tur</button>
            <button type="button" class="pikat-tur-sekunder" data-tur-aksi="lewati">Lewati, saya coba sendiri</button>
        </div>
    </div>
</div>
