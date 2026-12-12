{{--
    Tur satu cerita demo (P36). Hanya dirender dari partial Misi demo untuk akun ruang demo (TurDemo::ruang()). Skrip, gaya,
    GSAP, dan driver.js dibundel Vite di resources/js/pikat-tur.js. Ketiga jendela tersembunyi sampai skrip membukanya:
    sambutan (satu kali per ruang), kartu antarbab, dan penutup.
--}}
<script type="application/json" id="pikat-tur-data">@json($tur)</script>
@vite('resources/js/pikat-tur.js')

{{-- Pindah peran (P35). Alamatnya diisi skrip sesuai peran bab berikutnya. --}}
<form method="post" action="{{ route('demo.peran', ['peran' => $tur['peran']]) }}" id="pikat-tur-pindah" hidden>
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
        <p class="pikat-tur-peran">Kamu masuk sebagai <strong>{{ $tur['label'][$tur['peran']] }}</strong></p>
        <h2 id="pikat-tur-sambutan-judul">Selamat datang di demo PIKAT</h2>
        <p id="pikat-tur-sambutan-isi">PIKAT mencatat peminjaman barang lab TKJ. Tur ini mengikuti satu pinjaman dari sisi Siswa, Toolman, dan Kaprog, dan kamu memegang ketiganya.</p>

        @include('filament.partials.tur-alur', ['peran' => $tur['peran'], 'keterangan' => 'Alur peminjaman di PIKAT. Bagian yang dikerjakan '.$tur['label'][$tur['peran']].' ditandai "Peranmu".'])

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

{{-- Kartu antarbab: pindah peran, atau alasan bab belum bisa dijalankan. Isinya dari skrip. --}}
<div class="pikat-tur-sambutan is-antarbab" data-tur-antarbab hidden>
    <div
        class="pikat-tur-sambutan-kotak is-kartu"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pikat-tur-antarbab-judul"
        aria-describedby="pikat-tur-antarbab-isi"
        tabindex="-1"
    >
        <p class="pikat-tur-peran" data-tur-antarbab-nomor></p>
        <h2 id="pikat-tur-antarbab-judul"></h2>
        <p id="pikat-tur-antarbab-isi"></p>
        <div class="pikat-tur-tombol">
            <button type="button" class="pikat-tur-utama" data-tur-antarbab-utama></button>
        </div>
        <div class="pikat-tur-kendali-tur">
            <button type="button" class="pikat-tur-tautan" data-tur-tindakan="lewati">Lewati bab ini</button>
            <button type="button" class="pikat-tur-tautan" data-tur-tindakan="keluar">Keluar dari tur</button>
        </div>
    </div>
</div>

<div class="pikat-tur-sambutan" data-tur-penutup hidden>
    <div
        class="pikat-tur-sambutan-kotak"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pikat-tur-penutup-judul"
        aria-describedby="pikat-tur-penutup-isi"
        tabindex="-1"
    >
        <h2 id="pikat-tur-penutup-judul">Perjalanan satu pinjaman</h2>
        <p id="pikat-tur-penutup-isi"></p>

        @include('filament.partials.tur-alur', ['peran' => null, 'keterangan' => 'Alur peminjaman yang kamu jalankan. Bagian yang sudah dikerjakan ditandai "Selesai".'])

        <div class="pikat-tur-tombol">
            @if ($tur['survei'])
                <a class="pikat-tur-utama" href="{{ $tur['survei'] }}" data-tur-aksi="survei">Isi survei (2 menit)</a>
            @endif
            <button type="button" class="{{ $tur['survei'] ? 'pikat-tur-sekunder' : 'pikat-tur-utama' }}" data-tur-aksi="tutup">Coba sendiri</button>
        </div>
    </div>
</div>
