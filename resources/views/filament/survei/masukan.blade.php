{{-- Masukan (P33): ringkasan dari respons yang tersaring filter tabel, lalu tabel respons. --}}
@php
    $r = $this->ringkasan();
    $persen = fn (?float $nilai): string => $nilai === null ? '-' : str_replace('.', ',', (string) $nilai).'%';
    $koma = fn (?float $nilai): string => $nilai === null ? '-' : str_replace('.', ',', number_format($nilai, 2, '.', ''));
@endphp
<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/pikat-survei.css') }}?v={{ (int) @filemtime(public_path('css/pikat-survei.css')) }}">

    <section class="pikat-masukan-ringkasan" aria-label="Ringkasan masukan" data-ringkasan-masukan>
        <div class="pikat-masukan-ubin">
            <p class="pikat-masukan-label">Jumlah respons</p>
            <p class="pikat-masukan-angka" data-angka="jumlah">{{ $r['jumlah'] }}</p>
        </div>
        <div class="pikat-masukan-ubin">
            <p class="pikat-masukan-label">Rata-rata SUS</p>
            <p class="pikat-masukan-angka" data-angka="sus">{{ \App\Support\Survei\Sus::tampil($r['sus']) }}</p>
            <p class="pikat-masukan-ket">
                @if ($r['sus'] === null)
                    Belum ada respons dengan 10 butir SUS lengkap.
                @else
                    {{ $r['predikat'] }} (patokan {{ \App\Support\Survei\Sus::RATA_RATA }}), dari {{ $r['sus_n'] }} respons lengkap
                @endif
            </p>
        </div>
        <div class="pikat-masukan-ubin">
            <p class="pikat-masukan-label">Skor NPS</p>
            <p class="pikat-masukan-angka" data-angka="nps">{{ $r['nps'] ?? '-' }}</p>
            <p class="pikat-masukan-ket">
                @if ($r['nps'] !== null)
                    {{ $r['promotor'] }} promotor (9-10), {{ $r['detraktor'] }} detraktor (0-6), dari {{ $r['nps_n'] }} respons
                @else
                    Belum ada jawaban NPS.
                @endif
            </p>
        </div>
        <div class="pikat-masukan-ubin">
            <p class="pikat-masukan-label">Berhasil tanpa bantuan</p>
            <p class="pikat-masukan-angka" data-angka="sendiri">{{ $persen($r['sendiri']) }}</p>
            <p class="pikat-masukan-ket">{{ $r['hasil_n'] > 0 ? "Dari {$r['hasil_n']} respons yang menjawab hasil uji coba" : 'Belum ada jawaban hasil uji coba.' }}</p>
        </div>
    </section>

    <x-filament::section heading="Kebermanfaatan" description="Rata-rata tiap pernyataan, skala 1 (sangat tidak setuju) sampai 5 (sangat setuju).">
        <ol class="pikat-masukan-manfaat">
            @foreach ($r['manfaat'] as $butir)
                <li data-manfaat="{{ $butir['kunci'] }}">
                    <span>{{ $butir['judul'] }}</span>
                    <span class="pikat-masukan-nilai">{{ $koma($butir['rata']) }} <span class="pikat-masukan-ket">({{ $butir['n'] }} jawaban)</span></span>
                </li>
            @endforeach
        </ol>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
