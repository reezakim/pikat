<?php

namespace App\Filament\Support;

use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;

/**
 * Pengenalan siswa (P37): sambutan dengan animasi alur, lalu tur petunjuk di beranda. Satu kali per akun siswa, dicatat
 * di users.pengenalan_dilihat_at. Gerbangnya PIKAT_PENGENALAN (config pikat.pengenalan, kosong = menyala) dan diperiksa
 * paling dulu, jadi saat mati tidak ada rute, menu, markup, aset, atau query tambahan.
 *
 * Hanya untuk siswa aktif yang bukan akun ruang demo: akun ruang demo mendapat tur demo (TurDemo), tidak pernah keduanya.
 * Skrip dan gayanya: resources/js/pikat-pengenalan.js, dimuat dari partial hanya saat pengenalan akan tampil.
 */
class Pengenalan
{
    /** Diisi "Lihat pengenalan lagi": pengenalan diputar ulang tanpa mengubah pengenalan_dilihat_at. */
    public const SESI_ULANG = 'pengenalan.ulang';

    /** Flash dari "Lihat pengenalan lagi": skrip mulai lagi dari sambutan walau tahap sebelumnya tersimpan di tab ini. */
    public const SESI_ULANG_BARU = 'pengenalan.ulang_baru';

    public static function aktif(): bool
    {
        return (bool) config('pikat.pengenalan');
    }

    /** Siswa aktif, bukan akun ruang demo. Toolman, Kaprog, dan Admin tidak pernah. */
    public static function berhak(?Authenticatable $user): bool
    {
        if (! static::aktif() || ! $user instanceof User) {
            return false;
        }

        return $user->is_active && $user->demo_room_id === null && $user->isStudent();
    }

    /** Belum pernah selesai atau dilewati. */
    public static function tertunda(?Authenticatable $user): bool
    {
        return static::berhak($user) && $user->pengenalan_dilihat_at === null;
    }

    /** Akan tampil di halaman ini: belum pernah dilihat, atau sedang diputar ulang. */
    public static function tampil(?Authenticatable $user): bool
    {
        return static::tertunda($user) || (static::berhak($user) && session()->get(self::SESI_ULANG) === true);
    }

    /** Isi render hook BODY_END panel siswa. Kosong bila tidak tampil. */
    public static function render(): View|string
    {
        if (! static::aktif()) {
            return '';
        }

        $user = Filament::auth()->user();

        if (! static::tampil($user)) {
            return '';
        }

        return view('filament.partials.pengenalan', ['data' => static::data($user)]);
    }

    /**
     * Data untuk resources/js/pikat-pengenalan.js.
     *
     * @return array<string, mixed>
     */
    public static function data(User $user): array
    {
        return [
            'akun' => (string) $user->username,
            // Sambutan tampil di atas halaman ganti kata sandi; tur menunggu sampai kata sandi diganti.
            'gantiSandi' => (bool) $user->must_change_password,
            'ulangBaru' => session()->get(self::SESI_ULANG_BARU) === true,
            'tandai' => route('pengenalan.tandai'),
            'csrf' => csrf_token(),
            'beranda' => Katalog::getUrl(panel: 'student'),
            'langkah' => static::langkah(),
        ];
    }

    /**
     * Langkah tur petunjuk, berurutan. Label sama dengan yang tampil di aplikasi. "sasaran": pemilih CSS, yang pertama
     * terlihat dipakai. "cadangan": sasaran lain dengan teks lain bila sasaran utama tersembunyi (menu samping di HP).
     * Langkah yang tidak punya sasaran terlihat dilewati.
     *
     * @return list<array{id: string, judul: string, teks: string, sasaran: list<string>, cadangan?: array{sasaran: string, teks: string}}>
     */
    public static function langkah(): array
    {
        $pinjaman = PinjamanSaya::getUrl(panel: 'student');

        return [
            [
                'id' => 'katalog',
                'judul' => 'Katalog',
                'teks' => 'Tempat mencari barang. Cari dengan nama, atau saring menurut kategori dan tipe.',
                'sasaran' => ['.pikat-saring'],
            ],
            [
                'id' => 'tab',
                'judul' => 'Tab Pinjam dan tab Minta',
                'teks' => 'Pinjam untuk barang yang dikembalikan setelah dipakai. Minta untuk bahan habis pakai, yang tidak dikembalikan.',
                'sasaran' => ['.pikat-segmen', '.fi-page .fi-tabs'],
            ],
            [
                'id' => 'keranjang',
                'judul' => 'Keranjang',
                'teks' => 'Barang yang kamu pilih terkumpul di sini. Semuanya dikirim dalam satu pengajuan.',
                'sasaran' => ['.pikat-keranjang'],
            ],
            [
                'id' => 'pinjaman',
                'judul' => 'Pinjaman saya',
                'teks' => 'Status pengajuanmu ada di sini. Statusnya berubah sendiri tanpa memuat ulang halaman.',
                'sasaran' => ['.fi-topbar a[href="'.$pinjaman.'"]', '.fi-sidebar a[href="'.$pinjaman.'"]'],
                'cadangan' => [
                    'sasaran' => '[aria-controls="fi-main-sidebar"]',
                    'teks' => 'Pinjaman saya ada di menu ini. Status pengajuanmu ada di sana, dan berubah sendiri tanpa memuat ulang halaman.',
                ],
            ],
            [
                'id' => 'lonceng',
                'judul' => 'Lonceng notifikasi',
                'teks' => 'Kabar pengajuan disetujui, barang siap diambil, dan pesan dari Kaprog muncul di sini.',
                // Tombol lonceng Filament tidak bisa diberi penanda sendiri (sama dengan tur demo, TurDemoTest).
                'sasaran' => ['.fi-topbar-database-notifications-btn'],
            ],
            [
                'id' => 'profil',
                'judul' => 'Menu profil',
                'teks' => 'Buka Profil saya untuk mengganti kata sandi, atau Lihat pengenalan lagi untuk memutar pengenalan ini.',
                'sasaran' => ['.fi-topbar .fi-user-menu-trigger', '.fi-user-menu-trigger'],
            ],
        ];
    }
}
