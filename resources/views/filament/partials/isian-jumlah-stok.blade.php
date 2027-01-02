{{-- Kontrol tombol cepat (-1, +1, +5, +10) & proyeksi sisa stok live (0ms via Alpine $get) untuk input jumlah bahan habis pakai. --}}
@php
    $fmt = static fn (int $n): string => number_format($n, 0, ',', '.');
    $unitLabel = trim($satuan).(filled($kemasan) ? " ({$kemasan})" : '');
    $ambang = max((int) ($ambangMenipis ?? 0), (int) floor($tersedia * 0.1));

    $nilaiStr = is_scalar($nilaiAwal) ? trim((string) $nilaiAwal) : '';
    $angka = ($nilaiStr !== '' && preg_match('/^-?\d+$/', $nilaiStr)) ? (int) $nilaiStr : null;
    $dimintaLabel = $diminta !== null ? 'Diminta '.$fmt($diminta)." {$unitLabel} · " : '';
    $maksLabel = ($diminta === null && $maksPerPermintaan !== null)
        ? ' · Maks. '.$fmt($maksPerPermintaan)." {$unitLabel}"
        : '';

    if ($angka === null || ($diminta === null && $angka === 0)) {
        $nadaAwal = 'netral';
        $teksAwal = $dimintaLabel.'Tersedia '.$fmt($tersedia)." {$unitLabel}".$maksLabel;
    } elseif ($angka < 0) {
        $nadaAwal = 'bahaya';
        $teksAwal = 'Jumlah tidak boleh negatif.';
    } elseif ($diminta !== null && $angka === 0) {
        $nadaAwal = 'netral';
        $teksAwal = $dimintaLabel.'Stok '.$fmt($tersedia)." {$unitLabel} (tidak diberikan)";
    } elseif ($angka > $tersedia) {
        $nadaAwal = 'bahaya';
        $teksAwal = $dimintaLabel.'Melebihi stok tersedia ('.$fmt($tersedia)." {$unitLabel})";
    } else {
        $sisa = $tersedia - $angka;
        $melebihiBatas = $angka > $batas;
        $nadaAwal = match (true) {
            $melebihiBatas, $sisa === 0 => 'bahaya',
            $sisa <= $ambang => 'menipis',
            default => 'aman',
        };
        $ekor = match (true) {
            $melebihiBatas => ' (melebihi batas '.$fmt($batas)." {$unitLabel})",
            $sisa === 0 => ' (habis)',
            $sisa <= $ambang => ' (menipis)',
            default => '',
        };
        $teksAwal = $dimintaLabel.'Stok '.$fmt($tersedia).' → sisa '.$fmt($sisa)." {$unitLabel}".$ekor;
    }

    $langkah = array_values(array_filter(
        [1, 5, 10],
        static fn (int $step): bool => $step === 1 || $batas >= $step,
    ));
@endphp

<div
    class="pikat-bahan-bantu"
    x-data="{
        field: @js($field),
        tersedia: {{ (int) $tersedia }},
        batas: {{ (int) $batas }},
        min: {{ (int) $min }},
        ambang: {{ (int) $ambang }},
        unitLabel: @js($unitLabel),
        dimintaLabel: @js($dimintaLabel),
        maksLabel: @js($maksLabel),
        bolehNol: {{ $diminta !== null ? 'true' : 'false' }},
        fmt(n) { return Number(n).toLocaleString('id-ID'); },
        nilai() {
            const raw = $get(this.field);
            if (raw === null || raw === undefined || String(raw).trim() === '') return null;
            const parsed = Number(String(raw).trim());
            return Number.isInteger(parsed) ? parsed : null;
        },
        ubah(selisih) {
            const kini = this.nilai();
            const dasar = kini === null ? 0 : kini;
            const baru = Math.max(this.min, Math.min(this.batas, dasar + selisih));
            $set(this.field, String(baru));
        },
        status() {
            const n = this.nilai();
            if (n === null || (! this.bolehNol && n === 0)) {
                return { nada: 'netral', teks: `${this.dimintaLabel}Tersedia ${this.fmt(this.tersedia)} ${this.unitLabel}${this.maksLabel}` };
            }
            if (n < 0) {
                return { nada: 'bahaya', teks: 'Jumlah tidak boleh negatif.' };
            }
            if (this.bolehNol && n === 0) {
                return { nada: 'netral', teks: `${this.dimintaLabel}Stok ${this.fmt(this.tersedia)} ${this.unitLabel} (tidak diberikan)` };
            }
            if (n > this.tersedia) {
                return { nada: 'bahaya', teks: `${this.dimintaLabel}Melebihi stok tersedia (${this.fmt(this.tersedia)} ${this.unitLabel})` };
            }
            const sisa = this.tersedia - n;
            const lebihBatas = n > this.batas;
            const nada = (lebihBatas || sisa === 0) ? 'bahaya' : (sisa <= this.ambang ? 'menipis' : 'aman');
            const ekor = lebihBatas
                ? ` (melebihi batas ${this.fmt(this.batas)} ${this.unitLabel})`
                : (sisa === 0 ? ' (habis)' : (sisa <= this.ambang ? ' (menipis)' : ''));
            return { nada, teks: `${this.dimintaLabel}Stok ${this.fmt(this.tersedia)} → sisa ${this.fmt(sisa)} ${this.unitLabel}${ekor}` };
        },
        get nada() { return this.status().nada; },
        get teks() { return this.status().teks; },
        get bisaKurang() {
            const n = this.nilai();
            return n !== null && n > this.min;
        },
        get bisaTambah() {
            const n = this.nilai();
            return this.batas > 0 && (n === null || n < this.batas);
        },
    }"
>
    <div class="pikat-bahan-cepat" role="group" aria-label="Ubah cepat jumlah {{ $nama }}">
        <button
            type="button"
            class="pikat-bahan-btn"
            @click="ubah(-1)"
            :disabled="! bisaKurang"
            aria-label="Kurangi 1 {{ $nama }}"
        >&minus;1</button>
        @foreach ($langkah as $step)
            <button
                type="button"
                class="pikat-bahan-btn"
                @click="ubah({{ $step }})"
                :disabled="! bisaTambah"
                aria-label="Tambah {{ $step }} {{ $nama }}"
            >+{{ $step }}</button>
        @endforeach
    </div>

    <p
        @class([
            'pikat-bahan-stok',
            'is-menipis' => $nadaAwal === 'menipis',
            'is-bahaya' => $nadaAwal === 'bahaya',
            'is-aktif' => $nadaAwal !== 'netral',
        ])
        x-bind:class="{
            'is-aktif': nada !== 'netral',
            'is-menipis': nada === 'menipis',
            'is-bahaya': nada === 'bahaya',
        }"
        aria-live="polite"
        x-text="teks"
    >{{ $teksAwal }}</p>
</div>
