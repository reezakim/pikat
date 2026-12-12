<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\MasukanBaru;
use App\Support\Survei\BankSurvei;
use App\Support\Survei\GerbangSurvei;
use App\Support\Survei\Turunan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Memvalidasi dan menyimpan satu respons survei dari dalam aplikasi (P33).
 *
 * Hanya pertanyaan yang tampil untuk jawaban itu yang dinilai dan disimpan; kunci lain dibuang. Kolom turunan
 * dihitung di sini, tidak pernah diterima dari browser.
 */
class PenerimaSurvei
{
    public function __construct(private Pemberitahuan $pemberitahuan) {}

    /**
     * @param  array<mixed>  $masukan
     * @return array<string, mixed> jawaban bersih dengan kunci BankSurvei, tanpa persetujuan
     *
     * @throws ValidationException kunci galat = kunci pertanyaan
     */
    public function bersihkan(array $masukan): array
    {
        $masukan = $this->rapikan($masukan);
        $aturan = [];
        $pesan = [];

        foreach (BankSurvei::terlihat($masukan) as $p) {
            $kunci = $p['kunci'];
            $wajib = $p['wajib'] ? 'required' : 'nullable';

            $aturan[$kunci] = match ($p['jenis']) {
                'pilihan' => [$wajib, 'string', Rule::in($p['opsi'])],
                'banyak' => [$wajib, 'array', ...($p['wajib'] ? ['min:1'] : [])],
                'teks' => [$wajib, 'string', 'max:150'],
                'paragraf' => [$wajib, 'string', 'max:2000'],
                'skala' => [$wajib, 'integer', "between:{$p['min']},{$p['max']}"],
            };

            if ($p['jenis'] === 'banyak') {
                $aturan["{$kunci}.*"] = ['string', 'distinct', Rule::in($p['opsi'])];
                $pesan["{$kunci}.required"] = 'Pilih minimal satu jawaban.';
                $pesan["{$kunci}.min"] = 'Pilih minimal satu jawaban.';
            }

            if ($p['jenis'] === 'pilihan' || $p['jenis'] === 'skala') {
                $pesan["{$kunci}.required"] = 'Pilih salah satu jawaban.';
            }

            if ($p['lainnya'] !== null && ($masukan[$kunci] ?? null) === $p['lainnya']) {
                $aturan["{$kunci}_lainnya"] = ['required', 'string', 'max:100'];
                $pesan["{$kunci}_lainnya.required"] = 'Tuliskan jawaban lainnya.';
            }
        }

        $aturan[BankSurvei::PERSETUJUAN][] = Rule::in([BankSurvei::BERSEDIA]);
        $pesan[BankSurvei::PERSETUJUAN.'.in'] = 'Jawaban hanya disimpan bila Anda bersedia mengisi survei.';

        $bersih = Validator::make($masukan, $aturan, [
            'required' => 'Pertanyaan ini wajib dijawab.',
            'in' => 'Pilih salah satu jawaban yang tersedia.',
            'integer' => 'Pilih salah satu angka.',
            'between' => 'Pilih salah satu angka.',
            'max' => 'Jawaban terlalu panjang (paling banyak :max karakter).',
            'string' => 'Jawaban tidak sah.',
            'array' => 'Jawaban tidak sah.',
            'distinct' => 'Jawaban tidak sah.',
            ...$pesan,
        ])->validate();

        // Validasi bertingkat (kunci.*) tidak menambah kunci baru, jadi hasilnya hanya pertanyaan yang tampil.
        unset($bersih[BankSurvei::PERSETUJUAN]);

        return array_filter($bersih, fn (mixed $nilai): bool => $nilai !== null && $nilai !== []);
    }

    /**
     * @param  array<string, mixed>  $jawaban  hasil bersihkan()
     */
    public function simpan(User $pengisi, array $jawaban, ?int $misiSelesai, ?int $misiTotal): SurveyResponse
    {
        [$identitas, $lain] = Turunan::pisah($jawaban);
        $ruang = $pengisi->demoRoom()->first();

        return DB::transaction(function () use ($pengisi, $identitas, $lain, $jawaban, $misiSelesai, $misiTotal, $ruang): SurveyResponse {
            $respons = SurveyResponse::create([
                'sumber' => GerbangSurvei::sumber(),
                'peran_akun' => GerbangSurvei::peranPengisi($pengisi),
                'user_id' => $pengisi->id,
                'identitas' => (object) $identitas,
                'jawaban' => (object) $lain,
                ...Turunan::dari($jawaban),
                'misi_selesai' => $misiTotal === null ? null : $misiSelesai,
                'misi_total' => $misiTotal,
                // Tur satu cerita (P36), dari ruangnya di database. Null untuk akun di luar ruang demo.
                'tur_bab' => $ruang?->tur_bab,
                'tur_selesai' => $ruang === null ? null : $ruang->tur_selesai_at !== null,
                'versi_aplikasi' => (string) config('pikat.versi'),
                'created_at' => now(),
            ]);

            $this->pemberitahuan->kePeran(RoleName::Admin, new MasukanBaru($respons));

            return $respons;
        });
    }

    /**
     * Teks dirapikan, isian kosong menjadi null, angka dari browser (string) menjadi integer.
     *
     * @param  array<mixed>  $masukan
     * @return array<string, mixed>
     */
    private function rapikan(array $masukan): array
    {
        $hasil = [];
        $perKunci = BankSurvei::perKunci();

        foreach ($masukan as $kunci => $nilai) {
            if (! is_string($kunci)) {
                continue;
            }

            $jenis = $perKunci[$kunci]['jenis'] ?? null;

            if (is_string($nilai)) {
                $nilai = trim($nilai);
                $nilai = $nilai === '' ? null : $nilai;
            }

            if ($jenis === 'skala' && is_string($nilai) && preg_match('/\A\d{1,2}\z/', $nilai) === 1) {
                $nilai = (int) $nilai;
            }

            $hasil[$kunci] = $nilai;
        }

        return $hasil;
    }
}
