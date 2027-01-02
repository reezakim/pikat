@php($pengguna = \Filament\Facades\Filament::auth()->user())
@if ($pengguna)
    <div class="pikat-topbar-siswa">
        <div class="pikat-topbar-identitas">
            <span class="pikat-topbar-nama">{{ $pengguna->name }}</span>
            <span class="pikat-topbar-kelas">{{ $pengguna->keteranganPeminjam() }}</span>
        </div>
        <form method="post" action="{{ filament()->getLogoutUrl() }}" class="pikat-keluar-form">
            @csrf
            <button type="submit" class="pikat-keluar-btn">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9"/>
                </svg>
                <span>Keluar</span>
            </button>
        </form>
    </div>
@endif
