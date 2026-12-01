<?php

namespace App\Support;

use App\Exceptions\WorkflowException;

/** Membaca CSV impor. Isi hanya dirapikan spasinya, huruf dan ejaan tidak diubah. Isi asli tetap tersedia di raw. */
class CsvBerkas
{
    /**
     * Nomor baris mengikuti berkas, baris judul adalah baris 1.
     *
     * @param  list<string>  $required  kolom yang wajib ada di judul
     * @param  list<string>  $optional
     * @return list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>
     */
    public static function baca(string $csv, array $required, array $optional = []): array
    {
        if (str_starts_with($csv, "\xEF\xBB\xBF")) {
            $csv = substr($csv, 3);
        }

        if (! mb_check_encoding($csv, 'UTF-8')) {
            throw new WorkflowException('Berkas bukan UTF-8. Simpan ulang dari Excel sebagai "CSV UTF-8".');
        }

        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $csv);
        rewind($stream);

        $separator = self::pemisah($csv);
        $header = null;
        $rows = [];
        $line = 1;

        while (true) {
            $start = ftell($stream);
            $fields = fgetcsv($stream, null, $separator, '"', '');

            if ($fields === false) {
                break;
            }

            $current = $line;
            $line += substr_count($csv, "\n", $start, ftell($stream) - $start);
            $raw = array_map(fn (?string $value): string => (string) $value, $fields);
            $fields = array_map(self::rapikan(...), $raw);

            if (implode('', $fields) === '') {
                continue;
            }

            if ($header === null) {
                $header = self::judul($fields, $required, $optional);

                continue;
            }

            $rows[] = self::baris($header, $raw, $fields, $current);
        }

        fclose($stream);

        if ($header === null || $rows === []) {
            throw new WorkflowException('Berkas tidak berisi baris data.');
        }

        return $rows;
    }

    public static function rapikan(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /** Ditentukan dari baris berisi yang pertama, yaitu judul kolom. */
    private static function pemisah(string $csv): string
    {
        $first = strtok(ltrim($csv), "\n") ?: '';

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }

    /**
     * @param  list<string>  $fields
     * @param  list<string>  $required
     * @param  list<string>  $optional
     * @return array<int, string> [posisi => nama kolom]
     */
    private static function judul(array $fields, array $required, array $optional): array
    {
        $header = array_filter(array_map(mb_strtolower(...), $fields), fn (string $name): bool => $name !== '');
        $unknown = array_diff($header, $required, $optional);
        $missing = array_diff($required, $header);

        if ($unknown !== []) {
            throw new WorkflowException('Kolom tidak dikenal: '.implode(', ', $unknown).'. Kolom yang dipakai: '.implode(', ', [...$required, ...$optional]).'.');
        }

        if ($missing !== []) {
            throw new WorkflowException('Kolom wajib tidak ada: '.implode(', ', $missing).'.');
        }

        if (count($header) !== count(array_unique($header))) {
            throw new WorkflowException('Ada judul kolom yang ditulis dua kali.');
        }

        return $header;
    }

    /**
     * @param  array<int, string>  $header
     * @param  list<string>  $raw
     * @param  list<string>  $fields
     * @return array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}
     */
    private static function baris(array $header, array $raw, array $fields, int $line): array
    {
        $values = [];
        $original = [];

        foreach ($header as $position => $name) {
            $values[$name] = $fields[$position] ?? '';
            $original[$name] = $raw[$position] ?? '';
        }

        $extra = implode('', array_diff_key($fields, $header));

        $error = match (true) {
            // Kutip yang tidak ditutup menelan baris berikutnya, jadi tidak boleh lolos diam-diam.
            str_contains(implode('', $raw), "\n") => 'ada baris baru di dalam isian, periksa tanda kutip yang tidak ditutup',
            $extra !== '' => 'jumlah kolom melebihi judul, periksa pemisah di dalam isian',
            preg_match('/[\x00-\x1F\x7F]/', implode('', $fields)) === 1 => 'berisi karakter kontrol',
            default => null,
        };

        return ['line' => $line, 'values' => $values, 'raw' => $original, 'error' => $error];
    }
}
