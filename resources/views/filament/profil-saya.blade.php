<x-filament-panels::page>
    @if ($akun->must_change_password)
        <div class="pikat-spanduk is-menunggu" role="alert">
            <div>
                <strong>Ganti kata sandi dulu</strong>
                <p>Kata sandi ini dibuat petugas. Tekan Ganti kata sandi di halaman ini. Menu lain terbuka setelah diganti.</p>
            </div>
        </div>
    @endif

    <article class="pikat-pinjaman">
        <div class="pikat-orang">
            <img class="pikat-foto is-besar" src="{{ filament()->getUserAvatarUrl($akun) }}" alt="Foto {{ $akun->name }}">
            <dl class="pikat-ringkasan">
                <div><dt>Nama lengkap</dt><dd>{{ $akun->name }}</dd></div>
                <div><dt>Nama pengguna</dt><dd>{{ $akun->username }}</dd></div>
                @if ($akun->isStudent())
                    <div><dt>NIS</dt><dd>{{ $akun->student_number ?? 'Belum diisi' }}</dd></div>
                    <div><dt>Kelas</dt><dd>{{ $akun->class_name ?? 'Belum diisi' }}</dd></div>
                @endif
                <div><dt>Peran</dt><dd>{{ $akun->role->name->getLabel() }}</dd></div>
            </dl>
        </div>
        <p class="pikat-bantu">
            @if ($akun->isStudent())
                Kelas dan nama pengguna hanya bisa diubah petugas. Foto profil hanya bisa dilihat pemilik akun, Toolman, Admin, dan Kaprog.
            @elseif ($akun->isTeacher())
                Nama pengguna hanya bisa diubah petugas. Foto profil hanya bisa dilihat pemilik akun, Toolman, Admin, dan Kaprog.
            @else
                Nama pengguna dan peran hanya bisa diubah Admin.
            @endif
        </p>
    </article>
</x-filament-panels::page>
