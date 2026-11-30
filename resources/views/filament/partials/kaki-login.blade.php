<div class="pikat-kaki-login">
    <img src="{{ asset('brand/logo-tjkt.png') }}" alt="Logo TJKT">
    <p>Peminjaman Inventaris dan Kelola Aset TKJ</p>
    @if (filament()->getCurrentPanel()->getId() === 'student')
        <a href="{{ url('/admin/login') }}">Petugas sekolah? Masuk di sini</a>
    @else
        <a href="{{ url('/siswa/login') }}">Siswa? Masuk di sini</a>
    @endif
    <p>Belum punya akun? Minta ke Toolman atau Admin.</p>
</div>
