{{-- Tombol "Mulai demo" di halaman login (P35). Hanya dirender bila App\Services\RuangDemo::aktif(). --}}
@php($galat = session(\App\Http\Controllers\RuangDemoController::GALAT))

<section class="pikat-demo" aria-label="Demo PIKAT">
    @if (filled($galat))
        <p class="pikat-demo-galat" role="alert">{{ $galat }}</p>
    @endif

    <form method="post" action="{{ route('demo.mulai') }}">
        @csrf
        <button type="submit" class="pikat-demo-utama" data-demo="siswa">Mulai demo</button>
    </form>
    <p class="pikat-demo-jelas">Tanpa kata sandi. Kamu mendapat akun Siswa, Toolman, dan Kaprog sendiri, terpisah dari pengunjung lain.</p>

    <div class="pikat-demo-lain">
        <span>Mulai dari peran lain:</span>
        @foreach (['toolman' => 'Toolman', 'kaprog' => 'Kaprog'] as $peran => $label)
            <form method="post" action="{{ route('demo.mulai', ['peran' => $peran]) }}">
                @csrf
                <button type="submit" data-demo="{{ $peran }}">{{ $label }}</button>
            </form>
        @endforeach
    </div>

    <p class="pikat-demo-pemisah"><span>atau masuk dengan akun</span></p>
</section>
