<?php

namespace App\Services;

use App\Enums\PeranPenandaTangan;
use App\Exceptions\WorkflowException;
use App\Models\RekapPenandaTangan;
use App\Models\User;
use App\Support\CsvBerkas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Menyimpan penanda tangan rekap KIR dan KIA. */
class PenandaTanganRekap
{
    public const NIP_SALAH = 'NIP harus 18 angka.';

    public function __construct(private AuditLogger $audit) {}

    /** @param  array<string, array{nama?: ?string, nip?: ?string}>  $data  kuncinya nilai PeranPenandaTangan, peran yang tidak dikirim tidak berubah */
    public function simpan(array $data, User $actor): void
    {
        Gate::forUser($actor)->authorize('manage', RekapPenandaTangan::class);

        DB::transaction(function () use ($data, $actor): void {
            foreach (PeranPenandaTangan::cases() as $peran) {
                if (is_array($isian = $data[$peran->value] ?? null)) {
                    $this->simpanSatu($peran, $isian, $actor);
                }
            }
        });
    }

    /** @param  array{nama?: ?string, nip?: ?string}  $isian */
    private function simpanSatu(PeranPenandaTangan $peran, array $isian, User $actor): void
    {
        $nip = self::rapikanNip($isian['nip'] ?? null);

        if ($nip !== null && preg_match('/^[0-9]{18}$/D', $nip) !== 1) {
            throw new WorkflowException("{$peran->getLabel()}: ".self::NIP_SALAH);
        }

        $baris = RekapPenandaTangan::query()->where('peran', $peran)->lockForUpdate()->first() ?? new RekapPenandaTangan(['peran' => $peran]);
        $nama = CsvBerkas::rapikan((string) ($isian['nama'] ?? '')) ?: null;
        $namaLama = $baris->nama;
        $nipDiubah = $baris->nip !== $nip;

        // Peran yang belum pernah diisi dan tetap kosong tidak membuat baris atau catatan.
        if ($namaLama === $nama && ! $nipDiubah) {
            return;
        }

        $baris->fill(['nama' => $nama, 'nip' => $nip])->save();

        // NIP data pribadi: audit log cukup tahu bahwa nilainya berubah.
        $this->audit->record('rekap.signer_updated', $baris, $actor, ['nama' => $namaLama], [
            'peran' => $peran->value, 'nama' => $baris->nama, 'nip_diubah' => $nipDiubah,
        ]);
    }

    public static function rapikanNip(?string $nip): ?string
    {
        $nip = preg_replace('/\s+/u', '', (string) $nip);

        return $nip === '' ? null : $nip;
    }
}
