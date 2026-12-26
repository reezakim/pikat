<?php

namespace App\Models;

use App\Enums\PeranPenandaTangan;
use Illuminate\Database\Eloquent\Model;

/** Nama dan NIP di blok tanda tangan rekap KIR dan KIA. Diubah lewat App\Services\PenandaTanganRekap. */
class RekapPenandaTangan extends Model
{
    protected $table = 'rekap_penanda_tangan';

    protected $fillable = ['peran', 'nama', 'nip'];

    protected function casts(): array
    {
        return ['peran' => PeranPenandaTangan::class];
    }

    /** @return array<string, array{nama: ?string, nip: ?string}> semua peran, yang belum diisi bernilai null */
    public static function semua(): array
    {
        $tersimpan = self::query()->get()->keyBy(fn (self $baris): string => $baris->peran->value);

        return collect(PeranPenandaTangan::cases())->mapWithKeys(fn (PeranPenandaTangan $peran): array => [$peran->value => [
            'nama' => $tersimpan->get($peran->value)?->nama,
            'nip' => $tersimpan->get($peran->value)?->nip,
        ]])->all();
    }
}
