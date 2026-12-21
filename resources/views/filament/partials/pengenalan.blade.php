{{--
    Pengenalan siswa (P37, App\Filament\Support\Pengenalan). Hanya dirender saat pengenalan akan tampil. Skrip dan gaya
    dibundel Vite di resources/js/pikat-pengenalan.js; GSAP dan driver.js dimuat skrip itu saat sambutan atau tur dibuka.
    Sambutan tersembunyi sampai skrip membukanya.
--}}
<script type="application/json" id="pikat-pengenalan-data">@json($data)</script>
@vite('resources/js/pikat-pengenalan.js')

<div class="pikat-tur-sambutan" data-pengenalan-sambutan hidden>
    <div
        class="pikat-tur-sambutan-kotak"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pikat-pengenalan-judul"
        aria-describedby="pikat-pengenalan-isi"
        tabindex="-1"
    >
        <p class="pikat-tur-peran">Kamu masuk sebagai <strong>Siswa</strong></p>
        <h2 id="pikat-pengenalan-judul">Selamat datang di PIKAT</h2>
        <p id="pikat-pengenalan-isi">PIKAT mencatat peminjaman dan permintaan barang lab TKJ, dari pengajuan sampai barang kembali dan diperiksa.</p>

        @include('filament.partials.tur-alur', [
            'peran' => 'siswa',
            'ringkas' => true,
            'kartu' => 'Barang',
            'keterangan' => 'Alur peminjaman di PIKAT. Bagian yang kamu kerjakan ditandai "Peranmu".',
        ])

        <div class="pikat-tur-kendali" data-tur-kendali>
            <button type="button" class="pikat-tur-tautan" data-pengenalan-aksi="ulang">Putar ulang alur</button>
            <button type="button" class="pikat-tur-tautan" data-pengenalan-aksi="lewati-animasi">Lewati animasi</button>
        </div>

        <div class="pikat-tur-tombol">
            <button type="button" class="pikat-tur-utama" data-pengenalan-aksi="mulai">Mulai PIKAT</button>
            <button type="button" class="pikat-tur-tautan" data-pengenalan-aksi="lewati">Lewati</button>
        </div>
    </div>
</div>
