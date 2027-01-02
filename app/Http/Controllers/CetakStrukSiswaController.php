<?php

namespace App\Http\Controllers;

use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Borrowing;
use App\Support\QrLabelGenerator;
use App\Support\Waktu;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Halaman cetak struk antrean khusus peminjam pemilik transaksi (A6, A5, Thermal 58mm, Thermal 80mm). */
class CetakStrukSiswaController extends Controller
{
    private const CSP_CETAK_SISWA = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'";

    private const FORMAT_SAH = ['a6', 'a5', 'thermal58', 'thermal80'];

    public function __invoke(Request $request, Borrowing $borrowing, QrLabelGenerator $qr): Response
    {
        abort_unless((bool) config('pikat.kiosk_struk_aktif', false), 404);

        $pengguna = $request->user();

        abort_if($pengguna === null || ! $pengguna->is_active || $pengguna->must_change_password, 403);
        abort_unless((int) $borrowing->user_id === (int) $pengguna->id, 403);

        $bawaan = strtolower(trim((string) config('pikat.kiosk_struk_format', 'a5')));
        if (! in_array($bawaan, self::FORMAT_SAH, true)) {
            $bawaan = 'a5';
        }

        $mentah = is_string($request->query('format')) ? strtolower(trim($request->query('format'))) : '';
        $format = in_array($mentah, self::FORMAT_SAH, true) ? $mentah : $bawaan;
        $autoPrint = (string) $request->query('auto') === '1';

        $borrowing->load([
            'user.role',
            'items.catalogItem.type',
            'items.catalogItem.manufacturer',
            'items.asset',
        ]);

        $adalahBahan = $borrowing->isRequest();
        $judul = $adalahBahan ? 'Struk Permintaan Bahan' : 'Struk Antrean Peminjaman';

        $daftarBarang = array_map(
            fn (array $baris): array => [
                'nama' => $baris['nama'],
                'jumlah' => $baris['jumlah'],
                'kurang' => $baris['kurang'],
            ],
            $borrowing->itemLines(forStudent: true),
        );

        return response()
            ->view('cetak.struk-siswa', [
                'borrowing' => $borrowing,
                'format' => $format,
                'autoPrint' => $autoPrint,
                'judul' => $judul,
                'adalahBahan' => $adalahBahan,
                'qrSvg' => $qr->svg($borrowing->transaction_number),
                'waktuPengajuan' => Waktu::tampil($borrowing->requested_at),
                'waktuKembali' => $adalahBahan ? 'Habis pakai (tidak dikembalikan)' : Waktu::tampil($borrowing->dueAt()),
                'daftarBarang' => $daftarBarang,
                'urlKembali' => PinjamanSaya::getUrl(panel: 'student'),
                'waktuCetak' => Waktu::tampil(now()),
            ])
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Content-Security-Policy', self::CSP_CETAK_SISWA)
            ->header('Cache-Control', 'private, no-store');
    }
}
