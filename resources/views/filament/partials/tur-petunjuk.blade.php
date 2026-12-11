{{--
    Petunjuk langkah tur di dalam jendela aksi (App\Filament\Support\TurDemo::petunjukJendela). Hanya dirender di demo,
    dan tetap tersembunyi sampai resources/js/pikat-tur.js menandai <html data-tur-jendela> saat langkah ini aktif.
    Gaya sebaris, bukan atribut hidden: [hidden] di tema Filament memakai !important di dalam cascade layer, jadi tidak
    bisa ditimpa dari resources/css/pikat-tur.css.
--}}
<div class="pikat-tur-petunjuk" data-tur-petunjuk="{{ $nama }}" style="display: none">
    <p class="pikat-tur-petunjuk-judul">Langkah tur: {{ $judul }}</p>
    <p>{{ $teks }}</p>
    @if ($catatan)
        <p class="pikat-tur-petunjuk-catatan">Catatan: {{ $catatan }}</p>
    @endif
</div>
