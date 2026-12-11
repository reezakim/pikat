<?php

namespace App\Filament\Support;

use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Pages\Ringkasan;
use App\Filament\Admin\Resources\FollowUpResource;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;

/**
 * Tur terpandu demo (config/pikat-demo.php, kunci "tur"). Gerbangnya sama dengan panel Misi demo (MisiDemo::peran()):
 * hanya APP_ENV=demo, untuk siswa, toolman, dan kaprog yang sudah login.
 *
 * Elemen sasaran ditandai data-tour="...". Di luar gerbang penanda itu tidak dirender sama sekali, jadi production
 * tidak memuat markup tur apa pun. Skrip dan gayanya dimuat dari partial Misi demo (resources/js/pikat-tur.js).
 */
class TurDemo
{
    /** Label peran di sambutan dan di akhir tur. */
    public const PERAN = ['siswa' => 'Siswa', 'toolman' => 'Toolman', 'kaprog' => 'Kaprog'];

    public static function aktif(): bool
    {
        return MisiDemo::peran() !== null;
    }

    /** @return array<string, string> ['data-tour' => $nama] bila gerbang terbuka, selain itu kosong. */
    public static function tanda(string $nama): array
    {
        return static::aktif() ? ['data-tour' => $nama] : [];
    }

    /** Untuk atribut komponen Blade (:data-tour="..."): null tidak dirender. */
    public static function nilai(string $nama): ?string
    {
        return static::aktif() ? $nama : null;
    }

    /**
     * Menandai item navigasi halaman (dipakai dari getNavigationItems() halaman dan resource).
     *
     * @param  array<NavigationItem>  $items
     * @return array<NavigationItem>
     */
    public static function tandaiNavigasi(array $items, string $nama): array
    {
        $tanda = static::tanda($nama);

        if ($tanda === []) {
            return $items;
        }

        return array_map(fn (NavigationItem $item): NavigationItem => $item->extraAttributes($tanda, merge: true), $items);
    }

    /**
     * Petunjuk langkah tur di dalam jendela aksi Filament (render hook MODAL_CUSTOM_CONTENT_BEFORE). Jendelanya dikenali
     * dari data-tour pada extraModalWindowAttributes. Tersembunyi sampai skrip tur menampilkannya: popover di atas
     * jendela menutupi tombol kirim di HP, jadi langkah di dalam jendela ditulis di jendela itu sendiri.
     */
    public static function petunjukJendela(?Action $action): string
    {
        $peran = MisiDemo::peran();
        $nama = $action?->getExtraModalWindowAttributes()['data-tour'] ?? null;

        if ($peran === null || ! is_string($nama)) {
            return '';
        }

        $langkah = collect(config("pikat-demo.tur.{$peran}", []))->firstWhere('sasaran', $nama);

        if ($langkah === null) {
            return '';
        }

        return view('filament.partials.tur-petunjuk', [
            'nama' => $nama,
            'judul' => $langkah['judul'],
            'teks' => MisiDemo::teks($langkah['teks']),
            'catatan' => isset($langkah['catatan']) ? MisiDemo::teks($langkah['catatan']) : null,
        ])->render();
    }

    /**
     * Data untuk resources/js/pikat-tur.js. Teks langkah sudah di-escape, [kurung siku] menjadi chip.
     *
     * @return array<string, mixed>
     */
    public static function data(string $peran, ?string $survei): array
    {
        $langkah = array_values(config("pikat-demo.tur.{$peran}", []));

        return [
            'peran' => $peran,
            'label' => self::PERAN[$peran],
            'survei' => $survei,
            'halaman' => static::halaman($peran),
            'langkah' => array_map(fn (array $satu): array => array_filter([
                'id' => $satu['id'],
                'halaman' => $satu['halaman'] ?? null,
                'sasaran' => $satu['sasaran'] ?? null,
                'gabung' => $satu['gabung'] ?? null,
                'judul' => $satu['judul'],
                'teks' => MisiDemo::teks($satu['teks'])->toHtml(),
                'catatan' => isset($satu['catatan']) ? MisiDemo::teks($satu['catatan'])->toHtml() : null,
                'kosong' => isset($satu['kosong']) ? MisiDemo::teks($satu['kosong'])->toHtml() : null,
                'maju' => $satu['maju'],
                'syarat' => $satu['syarat'] ?? null,
                'kembali' => $satu['kembali'] ?? null,
                'jendela' => $satu['jendela'] ?? null,
                'misi' => $satu['misi'] ?? null,
            ], fn (mixed $nilai): bool => $nilai !== null), $langkah),
        ];
    }

    /**
     * Halaman yang dikunjungi tur: alamat, pola path untuk dicocokkan di browser, label menu, dan penanda menunya.
     *
     * @return array<string, array{url: string, pola: string, label: string, nav: ?string}>
     */
    public static function halaman(string $peran): array
    {
        return match ($peran) {
            'siswa' => [
                'katalog' => static::satuHalaman(Katalog::getUrl(panel: 'student'), 'Katalog', 'nav-katalog'),
                'pinjaman' => static::satuHalaman(PinjamanSaya::getUrl(panel: 'student'), 'Pinjaman saya', 'nav-pinjaman'),
            ],
            'toolman' => [
                'meja' => static::satuHalaman(MejaToolman::getUrl(panel: 'admin'), 'Meja Toolman', 'nav-meja'),
            ],
            'kaprog' => [
                'ringkasan' => static::satuHalaman(Ringkasan::getUrl(panel: 'admin'), 'Ringkasan', 'nav-ringkasan'),
                'tindak-lanjut' => static::satuHalaman(FollowUpResource::getUrl('index', panel: 'admin'), 'Tindak lanjut', 'nav-tindak-lanjut'),
                // Halaman satu kasus: tidak ada di menu. Tersesat ke sini dari halaman lain berarti kembali ke daftar.
                'tindak-lanjut-lihat' => static::satuHalaman(FollowUpResource::getUrl('index', panel: 'admin'), 'Tindak lanjut', null, '/\d+'),
            ],
            default => [],
        };
    }

    /** @return array{url: string, pola: string, label: string, nav: ?string} */
    private static function satuHalaman(string $url, string $label, ?string $nav, string $akhiran = ''): array
    {
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');

        return ['url' => $url, 'pola' => '^'.preg_quote($path, '/').$akhiran.'/?$', 'label' => $label, 'nav' => $nav];
    }
}
