<?php

use App\Enums\ConditionStatus;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\RekapPenandaTangan;
use App\Support\Rekap\RekapAset;
use App\Support\Rekap\TulisRekap;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/** Berkas .xlsx rekap dibuka lagi: isi, nama sheet, XML, dan pengaturan cetak. */
beforeEach(function () {
    $this->ruang = Location::factory()->create(['name' => 'R.Toolman']);
    $this->jenis = function (string $kategori, string $tipe, array $data = []): CatalogItem {
        $induk = Category::query()->firstOrCreate(['name' => $kategori]);

        return CatalogItem::query()->create(['category_id' => $induk->id, 'type_id' => AssetType::resolve($induk->id, $tipe)->id, ...$data]);
    };
    $this->aset = fn (CatalogItem $jenis, array $data = []): Asset => Asset::factory()->for($jenis)->create(['location_id' => $this->ruang->id, ...$data]);

    $this->berkas = function (): string {
        $berkas = tempnam(sys_get_temp_dir(), 'tes-rekap').'.xlsx';
        $this->sementara[] = $berkas;
        File::put($berkas, TulisRekap::isi(app(RekapAset::class)->susun(null, CarbonImmutable::parse('2026-12-26 10:00', 'Asia/Jakarta'))));

        return $berkas;
    };
    /** @return array<string, list<list<mixed>>> [nama sheet => baris] */
    $this->baca = function (string $berkas): array {
        $opsi = new Options;
        $opsi->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $pembaca = new Reader($opsi);
        $pembaca->open($berkas);
        $isi = [];
        foreach ($pembaca->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $baris) {
                $isi[$sheet->getName()][] = $baris->toArray();
            }
        }
        $pembaca->close();

        return $isi;
    };
    /** @return array<string, string> [nama berkas => isi] */
    $this->xml = function (string $berkas): array {
        $zip = new ZipArchive;
        $zip->open($berkas);
        $isi = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $isi[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $isi;
    };
    $this->cari = fn (array $sheet, string $teks): array => collect($sheet)->first(fn (array $baris): bool => in_array($teks, $baris, true)) ?? [];
});

afterEach(fn () => File::delete($this->sementara ?? []));

it('menulis sepasang sheet per lokasi dengan XML yang sah dan pengaturan cetak lengkap', function () {
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'));
    ($this->aset)(($this->jenis)('Alat Tangan', 'Obeng & <kunci>'), ['location_id' => Location::factory()->create(['name' => 'R. Guru'])->id]);
    $berkas = ($this->berkas)();
    $xml = ($this->xml)($berkas);

    expect(array_keys(($this->baca)($berkas)))->toBe(['KIR_Guru', 'KIA_Guru', 'KIR_Toolman', 'KIA_Toolman']);

    foreach ($xml as $nama => $isi) {
        if (preg_match('/\.(xml|rels|vml)$/', $nama)) {
            expect((new DOMDocument)->loadXML($isi))->toBeTrue($nama);
        }
        expect($isi)->not->toContain('<f>');
    }

    expect($xml['xl/worksheets/sheet1.xml'])
        ->toContain('orientation="landscape"', 'paperSize="9"', 'fitToHeight="0"', 'fitToWidth="1"', '&amp;L&amp;A&amp;RHalaman &amp;P dari &amp;N')
        ->and($xml['xl/workbook.xml'])->toContain('KIR_Guru!$8:$10', 'KIA_Guru!$10:$12', 'KIR_Toolman!$8:$10')
        ->and($xml['xl/styles.xml'])->toContain('00B0F0', 'Arial');
});

it('mengisi tabel KIR dan KIA dengan baris JUMLAH dan catatan belum diperiksa', function () {
    $meja = ($this->jenis)('Furniture', 'Meja', ['specification' => 'Siswa; Kayu; 200 x 65 x 65 cm']);
    ($this->aset)($meja, ['acquired_period' => 'Sep 2026']);
    ($this->aset)($meja, ['acquired_period' => 'Sep 2026', 'condition_status' => ConditionStatus::Unknown]);
    ($this->aset)($meja, ['acquired_period' => 'Sep 2026', 'condition_status' => ConditionStatus::Damaged]);
    ($this->aset)(($this->jenis)('Komputer', 'Laptop'), ['serial_number' => 'SN-9', 'condition_status' => ConditionStatus::Unknown]);
    $isi = ($this->baca)(($this->berkas)());

    expect($isi['KIR_Toolman'][0][0])->toBe('KARTU INVENTARIS RUANGAN (KIR)')
        ->and($isi['KIR_Toolman'][4])->toContain('SATUAN KERJA', ': SMK NEGERI 1 KATAPANG', 'Kode Lokasi : 12 10 01 08 01 .. .. 05')
        ->and($isi['KIR_Toolman'][5])->toContain(': RUANG TOOLMAN')
        ->and($isi['KIR_Toolman'][9])->toBe(range(1, 14))
        ->and($isi['KIR_Toolman'][10])->toBe([1, 'Meja Siswa', '', '', '200 x 65 x 65 cm', 'Kayu', 2026, '', 3, '', 1, '', 1, '1 belum diperiksa'])
        ->and($isi['KIR_Toolman'][11])->toBe([2, 'Laptop', '', 'SN-9', '', '', '', '', 1, '', '', '', '', '1 belum diperiksa'])
        ->and($isi['KIR_Toolman'][12])->toBe(['', 'JUMLAH', '', '', '', '', '', '', 4, '', 1, '', 1, '2 belum diperiksa'])
        ->and($isi['KIA_Toolman'][0])->toContain('LAMPIRAN 1', 'INVENTARISASI DAN IDENTIFIKASI SARANA/PRASARANA', 'IK - SAR -01/L1')
        ->and($isi['KIA_Toolman'][5])->toContain(': 2026/2027')
        ->and($isi['KIA_Toolman'][11])->toBe([1, 2, 3, 4, 5, '', 6, 7, 8, 9, 10, 11])
        ->and(array_slice($isi['KIA_Toolman'][12], 0, 2))->toBe(['1', 'Perabot'])
        ->and($isi['KIA_Toolman'][13])->toBe(['1.1', 'Meja Siswa', 'Kayu; 200 x 65 x 65 cm (1 belum diperiksa)', '', 3, 'buah', 2026, '', 1, '', 1, ''])
        ->and($isi['KIA_Toolman'][15])->toBe(['2.1', 'Laptop', '(1 belum diperiksa)', '', 1, 'buah', '', '', '', '', '', ''])
        ->and($isi['KIA_Toolman'][16])->toBe(['', 'JUMLAH', '(2 belum diperiksa)', '', 4, '', '', '', 1, '', 1, '']);
});

it('menyimpan nomor 1.10 dan teks berawalan rumus sebagai teks', function () {
    foreach (['=1+1', '+ / -', '-5', '@SUM(A1)'] as $i => $teks) {
        ($this->aset)(($this->jenis)('Alat Tangan', "Obeng {$i}", ['specification' => $teks, 'model' => $teks]), ['serial_number' => $teks]);
    }
    foreach (range(1, 6) as $i) {
        ($this->aset)(($this->jenis)('Alat Tangan', "Tang {$i}"));
    }
    $berkas = ($this->berkas)();
    $kia = collect(($this->baca)($berkas)['KIA_Toolman']);

    expect($kia->slice(13, 4)->map(fn (array $baris): array => [$baris[2], $baris[3]])->values()->all())
        ->toBe([['=1+1', '=1+1'], ['+ / -', '+ / -'], ['-5', '-5'], ['@SUM(A1)', '@SUM(A1)']])
        ->and($kia[22][0])->toBe('1.10')
        ->and(collect(($this->xml)($berkas))->filter(fn (string $isi): bool => str_contains($isi, '<f>') || str_contains($isi, '<f '))->keys()->all())->toBe([]);
});

it('mencetak jabatan, nama, dan NIP sebagai teks utuh', function () {
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'));
    RekapPenandaTangan::query()->create(['peran' => 'kepala_sekolah', 'nama' => 'Budi Karangan, M.Pd.', 'nip' => '123456789012345678']);
    RekapPenandaTangan::query()->create(['peran' => 'kepala_unit_kerja', 'nama' => 'Sari Karangan, S.Kom.', 'nip' => '876543210987654321']);
    $isi = ($this->baca)(($this->berkas)());
    $titik = str_repeat('.', 40);

    expect(($this->cari)($isi['KIR_Toolman'], 'Kepala SMK Negeri 1 Katapang'))->toContain('Waka Sarana Prasarana')
        ->and(($this->cari)($isi['KIR_Toolman'], 'Mengetahui :')[9])->toMatch('/^Katapang, {30}2026$/')
        ->and(($this->cari)($isi['KIR_Toolman'], 'Budi Karangan, M.Pd.'))->toContain($titik)->not->toContain('Sari Karangan, S.Kom.')
        ->and(($this->cari)($isi['KIR_Toolman'], 'NIP. 123456789012345678'))->toContain('NIP. '.str_repeat('.', 20))
        ->and(array_values(array_filter(($this->cari)($isi['KIA_Toolman'], 'Kepala SMKN 1 Katapang'))))->toBe(['Kepala SMKN 1 Katapang', 'Waka Sarana Prasarana', 'Kepala Unit Kerja'])
        ->and(array_values(array_filter(($this->cari)($isi['KIA_Toolman'], 'Budi Karangan, M.Pd.'))))->toBe(['Budi Karangan, M.Pd.', $titik, 'Sari Karangan, S.Kom.'])
        ->and(($this->cari)($isi['KIA_Toolman'], 'NIP. 876543210987654321'))->toContain('NIP. 123456789012345678');
});

it('menghapus berkas sementara, juga saat penulisan gagal', function () {
    ($this->aset)(($this->jenis)('Alat Tangan', 'Tang'));
    $sisa = fn (): array => glob(sys_get_temp_dir().'/rekap-*');
    $dokumen = app(RekapAset::class)->susun(null, now());
    $sebelum = $sisa();

    TulisRekap::isi($dokumen);
    expect($sisa())->toBe($sebelum);

    unset($dokumen['ruangan'][0]['kia']);
    expect(fn () => TulisRekap::isi($dokumen))->toThrow(ErrorException::class)
        ->and($sisa())->toBe($sebelum);
});
