<?php

namespace App\Support\Rekap;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Menulis dokumen dari RekapAset menjadi .xlsx, sepasang sheet KIR dan KIA per lokasi. Tidak menyentuh database.
 *
 * Kolom dan baris dihitung dari 1 di kelas ini. Hanya gabung() yang mengubahnya ke hitungan openspout.
 */
class TulisRekap
{
    private const LEBAR_KIR = [5, 30, 24, 12, 16, 16, 12, 16, 9, 14, 6, 6, 6, 20];

    private const LEBAR_KIA = [6, 30, 46, 24, 7, 8, 10, 16, 6, 6, 6, 14];

    private const BIRU = '00B0F0';

    /** Kolom isi tabel yang rata kiri, sisanya rata tengah. */
    private const KIRI_KIR = [2, 3, 14];

    private const KIRI_KIA = [2, 3, 4];

    private Options $opsi;

    private Writer $penulis;

    private int $sheet;

    private int $baris;

    /** @var array<string, Style> */
    private array $gaya = [];

    /**
     * Isi berkas .xlsx. Berkas sementaranya selalu dihapus, juga saat penulisan gagal.
     *
     * @param  array<string, mixed>  $dokumen
     */
    public static function isi(array $dokumen): string
    {
        $folder = sys_get_temp_dir().'/rekap-'.Str::uuid();
        File::makeDirectory($folder, 0700);

        try {
            (new self)->tulis("{$folder}/rekap.xlsx", $dokumen);

            return File::get("{$folder}/rekap.xlsx");
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /** @param  array<string, mixed>  $dokumen */
    public function tulis(string $berkas, array $dokumen): void
    {
        $this->opsi = new Options;
        $this->opsi->setTempFolder(dirname($berkas));
        $this->opsi->DEFAULT_ROW_STYLE = (new Style)->setFontName('Arial')->setFontSize(10);
        $this->opsi->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, fitToHeight: 0, fitToWidth: 1));
        $this->opsi->setPageMargin(new PageMargin(top: 0.5, right: 0.4, bottom: 0.5, left: 0.4));
        // openspout tidak meng-escape teks ini. Dengan & biasa XML-nya rusak dan semua format hilang.
        $this->opsi->setHeaderFooter(new HeaderFooter(oddFooter: '&amp;L&amp;A&amp;RHalaman &amp;P dari &amp;N'));

        $this->penulis = new Writer($this->opsi);
        $this->penulis->openToFile($berkas);

        foreach ($dokumen['ruangan'] as $i => $ruangan) {
            $this->mulaiSheet($i * 2, "KIR_{$ruangan['sheet']}", self::LEBAR_KIR);
            $this->kir($dokumen, $ruangan);
            $this->mulaiSheet($i * 2 + 1, "KIA_{$ruangan['sheet']}", self::LEBAR_KIA);
            $this->kia($dokumen, $ruangan);
        }

        $this->penulis->close();
    }

    /** @param  list<int>  $lebar */
    private function mulaiSheet(int $urutan, string $nama, array $lebar): void
    {
        $sheet = $urutan === 0 ? $this->penulis->getCurrentSheet() : $this->penulis->addNewSheetAndMakeItCurrent();
        $sheet->setName($nama);

        foreach ($lebar as $i => $satu) {
            $sheet->setColumnWidth($satu, $i + 1);
        }

        $this->sheet = $urutan;
        $this->baris = 0;
    }

    /**
     * @param  array<string, mixed>  $dokumen
     * @param  array<string, mixed>  $ruangan
     */
    private function kir(array $dokumen, array $ruangan): void
    {
        $kepala = $dokumen['kepala'];

        $this->gabung(1, 1, 14, 1);
        $this->tulisBaris([1 => 'KARTU INVENTARIS RUANGAN (KIR)'], 14, $this->gaya('judul'), 26);
        $this->keterangan(['PROPINSI' => $kepala['propinsi'], 'KABUPATEN' => $kepala['kabupaten'], 'UNIT' => $kepala['unit']]);
        $this->tulisBaris(
            [1 => 'SATUAN KERJA', 3 => ": {$kepala['satuan_kerja']}", 14 => "Kode Lokasi : {$kepala['kode_lokasi']}"],
            14, $this->gaya('kepala'), 17, [14 => $this->gaya('kepala-kanan')],
        );
        $this->keterangan(['RUANGAN' => $ruangan['ruangan']]);
        $this->kosong();

        $atas = $this->baris + 1;
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 14] as $kolom) {
            $this->gabung($kolom, $atas, $kolom, $atas + 1);
        }
        $this->gabung(11, $atas, 13, $atas);
        $this->tulisBaris([
            'No', 'Nama Barang/Jenis Barang', 'Merk/ Model', 'No. Seri Pabrik', 'Ukuran', 'Bahan', 'Tahun Pembelian/ Pembuatan',
            'No. Kode Barang', 'Jumlah Barang', 'Harga Beli/ Perolehan', 'Keadaan Barang', '', '', 'Keterangan Mutasi dll',
        ], 14, $this->gaya('judul-kolom'), 22);
        $this->tulisBaris([11 => 'B', 12 => 'KB', 13 => 'RB'], 14, $this->gaya('judul-kolom'), 22);
        $this->tulisBaris(range(1, 14), 14, $this->gaya('nomor-kolom'), 15);
        $this->ulangiKepala($atas);

        foreach ($ruangan['kir'] as $satu) {
            $this->tulisBaris([
                1 => $satu['no'], 2 => $satu['nama'], 3 => $satu['merk'], 4 => $satu['serial'], 5 => $satu['ukuran'], 6 => $satu['bahan'],
                // Kolom 8 (kode barang) dan 10 (harga) sengaja kosong. Nomor inventaris PIKAT bukan kode barang pemerintah.
                7 => $satu['tahun'], 9 => $satu['jumlah'], 14 => $this->belumDiperiksa($satu),
            ] + $this->kondisi($satu, 11), 14, $this->gaya('isi'), null, array_fill_keys(self::KIRI_KIR, $this->gaya('isi-kiri')));
        }

        $total = $ruangan['total'];
        $this->tulisBaris(
            [2 => 'JUMLAH', 9 => $total['jumlah'], 14 => $this->belumDiperiksa($total)] + $this->kondisi($total, 11),
            14, $this->gaya('jumlah'), 18,
        );

        $this->tandaTangan([
            2 => ['Mengetahui :', 'Kepala SMK Negeri 1 Katapang', $dokumen['penanda_tangan']['kepala_sekolah']],
            10 => [$this->tempatTanggal($dokumen), 'Waka Sarana Prasarana', $dokumen['penanda_tangan']['waka_sarpras']],
        ], 14, 'ttd');
    }

    /**
     * @param  array<string, mixed>  $dokumen
     * @param  array<string, mixed>  $ruangan
     */
    private function kia(array $dokumen, array $ruangan): void
    {
        $kepala = $dokumen['kepala'];

        $this->gabung(1, 1, 2, 1);
        $this->gabung(3, 1, 8, 1);
        $this->gabung(9, 1, 12, 1);
        $this->tulisBaris(
            [1 => 'LAMPIRAN 1', 3 => 'INVENTARISASI DAN IDENTIFIKASI SARANA/PRASARANA', 9 => $kepala['kode_dokumen']],
            12, $this->gaya('lampiran'), 22,
        );
        $this->kosong();
        $this->gabung(1, 3, 12, 3);
        $this->tulisBaris([1 => 'KARTU INVENTARIS AREA (RPK)'], 12, $this->gaya('judul'), 24);
        $this->kosong();
        $this->keterangan([
            'UNIT KERJA' => $kepala['unit_kerja'], 'TAHUN PELAJARAN' => $dokumen['tahun_pelajaran'],
            'AREA' => $ruangan['area'], 'LUAS AREA' => $ruangan['luas_area'],
        ]);
        $this->kosong();

        $atas = $this->baris + 1;
        foreach ([1, 2, 3, 4, 7, 8, 12] as $kolom) {
            $this->gabung($kolom, $atas, $kolom, $atas + 1);
        }
        $this->gabung(5, $atas, 6, $atas + 1);
        $this->gabung(9, $atas, 11, $atas);
        $this->gabung(5, $atas + 2, 6, $atas + 2);
        $this->tulisBaris([
            'No', 'Nama Sarana Prasarana', 'Spesifikasi', 'Merk/Model', 'Banyak', '', 'Tahun Masuk Barang', 'Suplier/Toko',
            'Kondisi', '', '', 'Sumber Dana',
        ], 12, $this->gaya('judul-kolom'), 22);
        $this->tulisBaris([9 => 'B', 10 => 'KB', 11 => 'RB'], 12, $this->gaya('judul-kolom'), 22);
        $this->tulisBaris([1, 2, 3, 4, 5, '', 6, 7, 8, 9, 10, 11], 12, $this->gaya('nomor-kolom'), 15);
        $this->ulangiKepala($atas);

        foreach ($ruangan['kia'] as $kelompok) {
            $this->tulisBaris([1 => $kelompok['no'], 2 => $kelompok['nama']], 12, $this->gaya('jumlah'), 17, [2 => $this->gaya('kelompok')]);

            foreach ($kelompok['baris'] as $satu) {
                $this->tulisBaris([
                    1 => $satu['no'], 2 => $satu['nama'], 3 => $this->denganBelumDiperiksa($satu), 4 => $satu['merk'],
                    // Kolom 8 (suplier) dan 12 (sumber dana) sengaja kosong: PIKAT tidak menyimpannya.
                    5 => $satu['jumlah'], 6 => 'buah', 7 => $satu['tahun'],
                ] + $this->kondisi($satu, 9), 12, $this->gaya('isi'), null, array_fill_keys(self::KIRI_KIA, $this->gaya('isi-kiri')));
            }
        }

        $total = $ruangan['total'];
        $this->tulisBaris(
            [2 => 'JUMLAH', 3 => $this->denganBelumDiperiksa(['spesifikasi' => '', ...$total]), 5 => $total['jumlah']] + $this->kondisi($total, 9),
            12, $this->gaya('jumlah'), 18,
        );

        $awal = $this->baris + 2;
        for ($baris = $awal; $baris < $awal + 7; $baris++) {
            $this->gabung(1, $baris, 2, $baris);
            $this->gabung(3, $baris, 4, $baris);
            $this->gabung(7, $baris, 12, $baris);
        }
        $this->tandaTangan([
            1 => ['Mengetahui :', 'Kepala SMKN 1 Katapang', $dokumen['penanda_tangan']['kepala_sekolah']],
            3 => ['', 'Waka Sarana Prasarana', $dokumen['penanda_tangan']['waka_sarpras']],
            7 => [$this->tempatTanggal($dokumen), 'Kepala Unit Kerja', $dokumen['penanda_tangan']['kepala_unit_kerja']],
        ], 12, 'ttd-tengah');
    }

    /**
     * Satu baris kosong, dua baris jabatan, tiga baris kosong untuk tanda tangan, lalu nama dan NIP.
     *
     * @param  array<int, array{string, string, array{nama: ?string, nip: ?string}}>  $kolom
     */
    private function tandaTangan(array $kolom, int $lebar, string $gaya): void
    {
        $this->kosong();
        $this->tulisBaris(array_map(fn (array $satu): string => $satu[0], $kolom), $lebar, $this->gaya($gaya), 17);
        $this->tulisBaris(array_map(fn (array $satu): string => $satu[1], $kolom), $lebar, $this->gaya($gaya), 17);
        $this->kosong(3);
        $this->tulisBaris(
            array_map(fn (array $satu): string => $satu[2]['nama'] ?? str_repeat('.', 40), $kolom), $lebar, $this->gaya($gaya), 17,
            // Titik-titik sudah berupa garis, jadi hanya nama yang digarisbawahi.
            array_map(fn (array $satu): Style => $this->gaya($satu[2]['nama'] === null ? $gaya : "{$gaya}-nama"), $kolom),
        );
        // Selalu teks, karena Excel membulatkan angka 18 digit.
        $this->tulisBaris(array_map(fn (array $satu): string => 'NIP. '.($satu[2]['nip'] ?? str_repeat('.', 20)), $kolom), $lebar, $this->gaya($gaya), 17);
    }

    /** Tanggal dan bulan ditulis tangan. */
    private function tempatTanggal(array $dokumen): string
    {
        return "{$dokumen['kepala']['kota']},".str_repeat(' ', 30).$dokumen['tahun'];
    }

    /**
     * @param  array<string, mixed>  $baris
     * @return array<int, ?int> jumlah B, KB, dan RB mulai dari kolom itu. Nol dikosongkan seperti format sekolah
     */
    private function kondisi(array $baris, int $kolom): array
    {
        return [$kolom => $baris['baik'] ?: null, $kolom + 1 => $baris['kurang_baik'] ?: null, $kolom + 2 => $baris['rusak'] ?: null];
    }

    /** @param  array<string, mixed>  $baris */
    private function belumDiperiksa(array $baris): string
    {
        return $baris['belum_diperiksa'] === 0 ? '' : "{$baris['belum_diperiksa']} belum diperiksa";
    }

    /** @param  array<string, mixed>  $baris */
    private function denganBelumDiperiksa(array $baris): string
    {
        $catatan = $this->belumDiperiksa($baris);

        return $catatan === '' ? $baris['spesifikasi'] : ltrim("{$baris['spesifikasi']} ({$catatan})");
    }

    /** @param  array<string, string>  $isi */
    private function keterangan(array $isi): void
    {
        foreach ($isi as $label => $nilai) {
            $this->tulisBaris([1 => $label, 3 => ": {$nilai}"], 3, $this->gaya('kepala'), 17);
        }
    }

    private function kosong(int $jumlah = 1): void
    {
        for ($i = 0; $i < $jumlah; $i++) {
            $this->penulis->addRow(new Row([]));
            $this->baris++;
        }
    }

    /**
     * @param  array<int, int|string|null>  $isi  kuncinya nomor kolom dari 1. Daftar biasa mulai dari kolom 1
     * @param  array<int, Style>  $khusus  gaya kolom yang berbeda dari gaya baris
     */
    private function tulisBaris(array $isi, int $lebar, Style $gaya, ?float $tinggi = null, array $khusus = []): void
    {
        if (array_is_list($isi)) {
            $isi = array_combine(range(1, count($isi)), $isi);
        }

        $sel = [];
        for ($kolom = 1; $kolom <= $lebar; $kolom++) {
            $sel[] = $this->sel($isi[$kolom] ?? null, $khusus[$kolom] ?? $gaya);
        }

        $baris = new Row($sel);
        if ($tinggi !== null) {
            $baris->setHeight($tinggi);
        }

        $this->penulis->addRow($baris);
        $this->baris++;
    }

    /** Cell::fromValue tidak dipakai: teks berawalan "=" akan menjadi rumus. */
    private function sel(int|string|null $nilai, Style $gaya): Cell
    {
        return match (true) {
            $nilai === null, $nilai === '' => new EmptyCell(null, $gaya),
            is_int($nilai) => new NumericCell($nilai, $gaya),
            default => new StringCell($nilai, $gaya),
        };
    }

    private function gabung(int $kolomAwal, int $barisAwal, int $kolomAkhir, int $barisAkhir): void
    {
        $this->opsi->mergeCells($kolomAwal - 1, $barisAwal, $kolomAkhir - 1, $barisAkhir, $this->sheet);
    }

    /** Tiga baris kepala tabel dicetak ulang di tiap halaman. */
    private function ulangiKepala(int $atas): void
    {
        $this->penulis->getCurrentSheet()->setPrintTitleRows('$'.$atas.':$'.($atas + 2));
    }

    private function gaya(string $nama): Style
    {
        return $this->gaya[$nama] ??= match ($nama) {
            'judul' => self::dasar(16, CellAlignment::CENTER, false)->setFontBold(),
            'kepala', 'ttd' => self::dasar(11, CellAlignment::LEFT, false),
            'kepala-kanan' => self::dasar(11, CellAlignment::RIGHT, false),
            'ttd-tengah' => self::dasar(11, CellAlignment::CENTER, false),
            'ttd-nama' => self::dasar(11, CellAlignment::LEFT, false)->setFontUnderline(),
            'ttd-tengah-nama' => self::dasar(11, CellAlignment::CENTER, false)->setFontUnderline(),
            'lampiran' => self::berbingkai(12, CellAlignment::CENTER),
            'judul-kolom', 'jumlah' => self::berbingkai(10, CellAlignment::CENTER)->setFontBold(),
            'kelompok' => self::berbingkai(10, CellAlignment::LEFT)->setFontBold(),
            'nomor-kolom' => self::berbingkai(9, CellAlignment::CENTER)->setFontItalic()->setBackgroundColor(self::BIRU),
            'isi' => self::berbingkai(10, CellAlignment::CENTER),
            'isi-kiri' => self::berbingkai(10, CellAlignment::LEFT),
        };
    }

    private static function dasar(int $ukuran, string $rata, bool $bungkus): Style
    {
        return (new Style)->setFontName('Arial')->setFontSize($ukuran)->setCellAlignment($rata)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)->setShouldWrapText($bungkus);
    }

    private static function berbingkai(int $ukuran, string $rata): Style
    {
        $sisi = fn (string $nama): BorderPart => new BorderPart($nama, Color::BLACK, Border::WIDTH_THIN, Border::STYLE_SOLID);

        return self::dasar($ukuran, $rata, true)
            ->setBorder(new Border($sisi(Border::LEFT), $sisi(Border::RIGHT), $sisi(Border::TOP), $sisi(Border::BOTTOM)));
    }
}
