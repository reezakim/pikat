<?php

namespace App\Filament\Support;

use App\Enums\BorrowingItemStatus;
use App\Filament\Admin\Pages\MejaToolman;
use App\Filament\Admin\Pages\Ringkasan;
use App\Filament\Admin\Resources\FollowUpResource;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\Pesan;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\BorrowingItem;
use App\Models\DemoRoom;
use App\Services\LoanGroups;
use App\Services\RuangDemo;
use App\Services\TurRuang;
use App\Support\Demo\RuangScope;
use App\Support\KartuPinjam;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;

/**
 * Tur satu cerita demo (config/pikat-demo.php, kunci "tur"). Gerbangnya panel Misi demo (MisiDemo::peran()) ditambah
 * ruang demo: akun biasa tidak punya pengajuan sendiri untuk diikuti, jadi hanya mendapat panel Misi.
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
        return static::ruang() !== null;
    }

    /** Ruang akun yang login. Relasinya tersimpan di objek akun, jadi satu query per permintaan. */
    public static function ruang(): ?DemoRoom
    {
        return MisiDemo::peran() !== null && RuangDemo::aktif() ? Filament::auth()->user()->demoRoom : null;
    }

    /**
     * Penanda untuk satu transaksi: hanya pinjaman milik tur ruang ini, bukan baris pertama di antrean.
     *
     * @return array<string, string>
     */
    public static function tandaPinjaman(string $nama, ?int $pinjaman): array
    {
        $milik = $pinjaman === null ? null : static::ruang()?->tur_pinjaman_id;

        return $milik !== null && $milik === $pinjaman ? ['data-tour' => $nama] : [];
    }

    public static function judulBab(?string $id): string
    {
        return TurRuang::bab()->firstWhere('id', $id)['judul'] ?? '-';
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
        $peran = static::aktif() ? MisiDemo::peran() : null;
        $nama = $action?->getExtraModalWindowAttributes()['data-tour'] ?? null;

        if ($peran === null || ! is_string($nama)) {
            return '';
        }

        $langkah = TurRuang::bab()->where('peran', $peran)->flatMap(fn (array $bab): array => $bab['langkah'])->firstWhere('sasaran', $nama);

        if ($langkah === null) {
            return '';
        }

        return view('filament.partials.tur-petunjuk', [
            'nama' => $nama,
            'judul' => $langkah['judul'],
            'teks' => MisiDemo::teks($langkah['teks']),
        ])->render();
    }

    /**
     * Data untuk resources/js/pikat-tur.js. Teks sudah di-escape, [kurung siku] menjadi chip.
     *
     * @return array<string, mixed>
     */
    public static function data(string $peran, DemoRoom $ruang, ?string $survei): array
    {
        $barang = $peran === 'siswa' ? static::contohBarang() : null;
        $habis = $peran === 'siswa' && $barang === null;
        $teks = fn (?string $isi): ?string => $isi === null ? null : str_replace('{barang}', e($barang ?? 'Switch'), MisiDemo::teks($isi)->toHtml());
        $adaNilai = fn (mixed $nilai): bool => $nilai !== null;
        $bab = TurRuang::bab();

        return [
            'peran' => $peran,
            'akun' => (string) Filament::auth()->user()->username,
            'label' => self::PERAN,
            'survei' => $survei,
            'halaman' => static::halaman($peran),
            'simpan' => route('demo.tur'),
            'pindah' => collect(self::PERAN)->map(fn (string $_, string $ke): string => route('demo.peran', ['peran' => $ke]))->all(),
            'csrf' => csrf_token(),
            'keadaan' => app(TurRuang::class)->keadaan($ruang),
            'bab' => $bab->map(fn (array $satu): array => array_filter([
                'id' => $satu['id'],
                'peran' => $satu['peran'],
                'judul' => $satu['judul'],
                'kartu' => isset($satu['kartu']) ? ['judul' => $satu['kartu']['judul'], 'teks' => $teks($satu['kartu']['teks'])] : null,
                'butuh' => isset($satu['butuh']) ? [...$satu['butuh'], 'teks' => $teks($satu['butuh']['teks'])] : null,
                'buntu' => array_map(fn (array $sebab): array => [...$sebab, 'teks' => $teks($sebab['teks'])], $satu['buntu'] ?? []),
                'misi' => array_values(array_filter(array_column($satu['langkah'], 'misi'), is_int(...))),
            ], $adaNilai))->all(),
            'langkah' => $bab->flatMap(fn (array $satu, int $nomor): array => array_map(fn (array $langkah): array => array_filter([
                ...$langkah,
                'bab' => $nomor,
                'teks' => $teks($habis && isset($langkah['habis']) ? $langkah['habis'] : $langkah['teks']),
                'kosong' => $teks($habis && isset($langkah['habis']) ? $langkah['habis'] : $langkah['kosong'] ?? null),
                'habis' => null,
            ], $adaNilai), $satu['langkah']))->values()->all(),
        ];
    }

    /** Barang yang bisa dipinjam sekarang. Null bila habis: aset dipakai bersama semua ruang. */
    private static function contohBarang(): ?string
    {
        $kelompok = app(LoanGroups::class);
        $dipegang = $kelompok->heldBy(Filament::auth()->user());

        // Pengajuan ruang lain yang belum disetujui ikut dikurangkan, supaya dua pengunjung tidak diarahkan ke unit yang sama.
        $menunggu = BorrowingItem::query()->withoutGlobalScope(RuangScope::class)->where('item_status', BorrowingItemStatus::Requested)
            ->selectRaw('catalog_item_id, count(*) AS jumlah')->groupBy('catalog_item_id')->toBase()->pluck('jumlah', 'catalog_item_id');
        $sisa = fn (KartuPinjam $kartu): int => $kartu->tersedia() - (int) $menunggu->only($kartu->jenis->modelKeys())->sum();

        return $kelompok->cards(Filament::auth()->user())
            ->reject(fn (KartuPinjam $kartu): bool => isset($dipegang[$kartu->kunci]) || $sisa($kartu) < 1 || $kartu->lewatBatasJam(now()))
            ->sortByDesc($sisa)
            ->first()?->nama;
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
                'pesan' => static::satuHalaman(Pesan::getUrl(panel: 'student'), 'Pesan', 'nav-pesan'),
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
