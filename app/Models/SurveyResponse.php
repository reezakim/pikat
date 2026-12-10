<?php

namespace App\Models;

use App\Support\Survei\BankSurvei;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu respons survei evaluasi (P33). Tidak pernah diubah setelah tersimpan.
 *
 * identitas: jawaban bagian Identitas yang diisi responden sendiri. jawaban: semua jawaban lain, dengan kunci
 * dari App\Support\Survei\BankSurvei. Respons Tally menyimpan kolom yang tidak dikenali di jawaban._lain.
 */
class SurveyResponse extends Model
{
    public const UPDATED_AT = null;

    public const SUMBER = ['demo' => 'Demo', 'sekolah' => 'Sekolah', 'tally' => 'Tally'];

    public const PERAN = ['siswa' => 'Siswa', 'toolman' => 'Toolman', 'kaprog' => 'Kaprog'];

    public const PERANGKAT = ['hp' => 'HP', 'laptop' => 'Laptop / Komputer', 'keduanya' => 'Keduanya'];

    public const HASIL = ['sendiri' => 'Berhasil sendiri', 'bantuan' => 'Dengan bantuan', 'gagal' => 'Tidak berhasil'];

    protected $fillable = [
        'sumber', 'peran_akun', 'user_id', 'identitas', 'jawaban', 'skor_sus', 'nps', 'perangkat', 'hasil_uji',
        'misi_selesai', 'misi_total', 'versi_aplikasi', 'tally_submission_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'identitas' => 'array',
            'jawaban' => 'array',
            'skor_sus' => 'float',
            'nps' => 'integer',
            'misi_selesai' => 'integer',
            'misi_total' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Semua jawaban dengan kunci BankSurvei, identitas lebih dulu. */
    public function semuaJawaban(): array
    {
        return [...($this->identitas ?? []), ...array_diff_key($this->jawaban ?? [], [BankSurvei::LAIN => true])];
    }

    /** Kolom ekspor Tally yang tidak dikenali saat impor, apa adanya. */
    public function kolomLain(): array
    {
        return $this->jawaban[BankSurvei::LAIN] ?? [];
    }
}
