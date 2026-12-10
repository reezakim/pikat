{{-- Suara notifikasi (resources/js/pikat-suara.js). Hanya untuk pengguna yang sudah login. --}}
@auth
    <meta
        name="pikat-suara"
        data-aktif="{{ auth()->user()->suaraNotifikasiAktif() ? '1' : '0' }}"
        data-pengguna="{{ auth()->id() }}"
        data-coba="{{ auth()->user()->suaraNotifikasiCoba() }}"
    >
    @vite('resources/js/pikat-suara.js')
@endauth
