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
            <p class="pikat-masukan-label">Berhasil tanpa bantuan</p>
            <p class="pikat-masukan-angka" data-angka="sendiri">{{ $persen($r['sendiri']) }}</p>
            <p class="pikat-masukan-ket">{{ $r['hasil_n'] > 0 ? "Dari {$r['hasil_n']} respons yang menjawab hasil uji coba" : 'Belum ada jawaban hasil uji coba.' }}</p>
        </div>
    </section>

    @foreach ([
        ['Kemudahan penggunaan', $r['kemudahan'], 'Rata-rata tiap pernyataan, skala 1 (sangat tidak setuju) sampai 5 (sangat setuju). Pernyataan bertanda "makin rendah makin baik" adalah pernyataan negatif.'],
        ['Kebermanfaatan', $r['manfaat'], 'Rata-rata tiap pernyataan, skala 1 (sangat tidak setuju) sampai 5 (sangat setuju).'],
    ] as [$judul, $daftar, $keterangan])
        <x-filament::section :heading="$judul" :description="$keterangan">
            <ol class="pikat-masukan-manfaat">
                @foreach ($daftar as $butir)
                    <li data-butir="{{ $butir['kunci'] }}">
                        <span>{{ $butir['judul'] }}</span>
                        <span class="pikat-masukan-nilai">
                            <span data-rata="{{ $butir['kunci'] }}">{{ $koma($butir['rata']) }}</span>
                            <span class="pikat-masukan-ket">({{ $butir['n'] }} jawaban{{ $butir['negatif'] ? ', makin rendah makin baik' : '' }})</span>
                        </span>
                    </li>
                @endforeach
            </ol>
        </x-filament::section>
    @endforeach

    {{ $this->table }}
</x-filament-panels::page>
