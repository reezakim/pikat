<?php

namespace App\Support;

/** Membaca CSV siswa. */
class CsvSiswa
{
    /** @return list<array{line: int, name: string, class: string, nis: string, error: ?string}> */
    public static function baca(string $csv): array
    {
        return array_map(fn (array $row): array => [
            'line' => $row['line'],
            'name' => $row['values']['nama_lengkap'],
            'class' => $row['values']['kelas'],
            'nis' => $row['values']['nis'] ?? '',
            'error' => $row['error'],
        ], CsvBerkas::baca($csv, ['nama_lengkap', 'kelas'], ['nis']));
    }
}
