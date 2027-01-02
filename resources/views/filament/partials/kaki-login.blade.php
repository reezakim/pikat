<div class="pikat-kaki-login">
    <div class="pikat-kaki-login-logo">
        <img src="{{ asset('brand/logo-smkn1katapang.png') }}" alt="Logo SMKN 1 Katapang" width="253" height="254">
        <img src="{{ asset('brand/logo-tjkt.png') }}" alt="Logo TJKT" width="421" height="512">
    </div>
    <p class="pikat-kaki-login-sekolah">SMKN 1 Katapang</p>
    <p>Pusat Inventaris dan Kontrol Aset TKJ</p>
    @if (filament()->getCurrentPanel()->getId() === 'student')
        <a href="{{ url('/admin/login') }}">Petugas sekolah? Masuk di sini</a>
    @else
        <a href="{{ url('/siswa/login') }}">Siswa atau guru? Masuk di sini</a>
    @endif
    <p>Belum punya akun? Minta ke Toolman atau Admin.</p>
</div>
