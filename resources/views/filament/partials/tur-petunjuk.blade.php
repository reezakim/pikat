{{--
    Petunjuk langkah tur di dalam jendela aksi (App\Filament\Support\TurDemo::petunjukJendela). Hanya dirender di ruang demo,
    dan tetap tersembunyi sampai resources/js/pikat-tur.js menandai <html data-tur-jendela> saat langkah ini aktif.
    Gaya sebaris, bukan atribut hidden: [hidden] di tema Filament memakai !important di dalam cascade layer, jadi tidak
    bisa ditimpa dari resources/css/pikat-tur.css.
--}}
<div class="pikat-tur-petunjuk" data-tur-petunjuk="{{ $nama }}" style="display: none">
    <p class="pikat-tur-petunjuk-judul">Langkah tur: {{ $judul }}</p>
    <p>{{ $teks }}</p>
    <div class="pikat-tur-kendali-tur">
        <button type="button" class="pikat-tur-tautan" data-tur-tindakan="lewati">Lewati bab ini</button>
        <button type="button" class="pikat-tur-tautan" data-tur-tindakan="keluar">Keluar dari tur</button>
    </div>
</div>
