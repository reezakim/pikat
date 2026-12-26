<?php

namespace App\Support;

use App\Notifications\PemberitahuanPikat;
use Illuminate\Support\Str;

/** Yang tampil di layar HP, termasuk saat terkunci: tanpa nama orang, kelas, alasan, isi pesan, atau sanksi (P48). */
final readonly class IsiPush
{
    /** @param  bool  $gabung  menggantikan notifikasi sejenis yang masih tampil, bukan menambah satu lagi */
    public function __construct(
        public string $judul,
        public string $isi,
        public string $alamat,
        public string $tag,
        public bool $gabung = false,
        public bool $penting = false,
    ) {}

    public static function dari(PemberitahuanPikat $notifikasi, bool $gabung): self
    {
        return new self(
            $notifikasi->judulPush(),
            $notifikasi->isiPush(),
            self::jalur($notifikasi->tautan()),
            // Ikut menjadi header Topic, yang paling panjang 32 karakter dan tidak terenkripsi. Jenis kabarnya disamarkan.
            $gabung ? substr(hash('sha256', $notifikasi::class), 0, 24) : (string) Str::uuid(),
            $gabung,
            $notifikasi->suara() === PemberitahuanPikat::SUARA_PENTING,
        );
    }

    public static function percobaan(): self
    {
        return new self('Notifikasi percobaan', 'Notifikasi PIKAT di perangkat ini berfungsi.', '/', 'percobaan', true);
    }

    /** Tanpa skema dan host. Query dan fragmen ikut, karena sebagian tautan membuka baris tertentu. */
    public static function jalur(string $tautan): string
    {
        $bagian = parse_url($tautan) ?: [];

        return '/'.ltrim($bagian['path'] ?? '', '/')
            .(isset($bagian['query']) ? "?{$bagian['query']}" : '')
            .(isset($bagian['fragment']) ? "#{$bagian['fragment']}" : '');
    }

    public function json(): string
    {
        return json_encode([
            'judul' => $this->judul, 'isi' => $this->isi, 'alamat' => $this->alamat, 'tag' => $this->tag, 'gabung' => $this->gabung,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
