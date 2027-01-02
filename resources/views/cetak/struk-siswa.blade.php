<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judul }} {{ $borrowing->transaction_number }} | PIKAT</title>
    <link rel="icon" href="{{ asset('brand/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/pikat-cetak-struk.css') }}?v={{ filemtime(public_path('css/pikat-cetak-struk.css')) }}">
    <link rel="stylesheet" href="{{ asset("css/pikat-struk-{$format}.css") }}?v={{ filemtime(public_path("css/pikat-struk-{$format}.css")) }}">
    <script src="{{ asset('js/pikat-cetak-struk.js') }}?v={{ filemtime(public_path('js/pikat-cetak-struk.js')) }}" defer></script>
</head>
<body data-auto-print="{{ $autoPrint ? '1' : '0' }}">
    <header class="pikat-struk-toolbar">
        <div class="pikat-struk-toolbar-inner">
            <div class="pikat-struk-toolbar-info">
                <a class="pikat-struk-kembali" href="{{ $urlKembali }}">Kembali ke Pinjaman saya</a>
                <p class="pikat-struk-toolbar-judul">Cetak Struk Antrean</p>
                <p class="pikat-struk-toolbar-sub">
                    <span class="pikat-struk-mono">{{ $borrowing->transaction_number }}</span>
                    <span>({{ $borrowing->status->getLabel() }})</span>
                </p>
            </div>

            <div class="pikat-struk-toolbar-aksi">
                <nav class="pikat-struk-switcher" aria-label="Pilih ukuran kertas cetak">
                    @foreach ([
                        'a5' => 'Nota A5',
                        'a6' => 'Nota A6',
                        'thermal58' => 'Thermal 58mm',
                        'thermal80' => 'Thermal 80mm',
                    ] as $kunci => $label)
                        <a
                            href="{{ route('siswa.peminjaman.struk', ['borrowing' => $borrowing, 'format' => $kunci]) }}"
                            @class(['pikat-struk-opsi', 'is-aktif' => $format === $kunci])
                            @if ($format === $kunci) aria-current="page" @endif
                        >{{ $label }}</a>
                    @endforeach
                </nav>

                <button class="pikat-struk-btn-cetak" type="button" data-tombol-cetak>
                    Cetak / Simpan PDF
                </button>
            </div>
        </div>
    </header>

    <main class="pikat-struk-kanvas">
        <article class="pikat-struk-kertas is-{{ $format }} is-antrean" data-format-struk="{{ $format }}">
            <div class="pikat-struk-grid">
                <div class="pikat-struk-kolom-utama">
                    <header class="pikat-struk-kepala">
                        @if (in_array($format, ['a6', 'a5'], true))
                            <div class="pikat-struk-merek-baris">
                                <img
                                    class="pikat-struk-ikon-merek"
                                    src="{{ asset('brand/pikat-ikon.svg') }}"
                                    alt=""
                                    width="24"
                                    height="24"
                                    loading="eager"
                                >
                                <p class="pikat-struk-lembaga">PIKAT · Lab TJKT SMKN 1 Katapang</p>
                            </div>
                        @else
                            <p class="pikat-struk-lembaga">PIKAT · Lab TJKT SMKN 1 Katapang</p>
                        @endif
                        <h1 class="pikat-struk-judul">{{ $judul }}</h1>
                    </header>

                    <section class="pikat-struk-bagian pikat-struk-bagian-peminjam" aria-labelledby="judul-peminjam-siswa">
                        <h2 id="judul-peminjam-siswa" class="pikat-struk-subjudul">Identitas peminjam</h2>
                        <dl class="pikat-struk-daftar-meta">
                            <div>
                                <dt>Nama</dt>
                                <dd>{{ $borrowing->user->name }}</dd>
                            </div>
                            <div>
                                <dt>Kelas / Peran</dt>
                                <dd>{{ $borrowing->user->keteranganPeminjam() }}</dd>
                            </div>
                            <div>
                                <dt>Tujuan</dt>
                                <dd>{{ $borrowing->purpose }}</dd>
                            </div>
                        </dl>
                    </section>

                    <section class="pikat-struk-bagian pikat-struk-bagian-barang" aria-labelledby="judul-barang-siswa">
                        <h2 id="judul-barang-siswa" class="pikat-struk-subjudul">
                            {{ $adalahBahan ? 'Bahan diminta' : 'Alat diajukan' }} ({{ count($daftarBarang) }})
                        </h2>

                        <ul class="pikat-struk-daftar-barang">
                            @foreach ($daftarBarang as $barang)
                                <li class="pikat-struk-item">
                                    <div class="pikat-struk-item-utama">
                                        <span class="pikat-struk-item-nama">{{ $barang['nama'] }}</span>
                                        <span class="pikat-struk-item-jumlah pikat-struk-mono">{{ $barang['jumlah'] }}</span>
                                    </div>
                                    @if ($barang['kurang'] !== null)
                                        <p class="pikat-struk-item-kelengkapan">{{ $barang['kurang'] }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </div>

                <aside class="pikat-struk-kolom-samping" aria-label="Kode transaksi dan QR antrean">
                    <section class="pikat-struk-transaksi" aria-label="Kode antrean dan QR transaksi">
                        <div class="pikat-struk-transaksi-info">
                            <p class="pikat-struk-kode pikat-struk-mono">{{ $borrowing->transaction_number }}</p>
                            <dl class="pikat-struk-daftar-meta">
                                <div>
                                    <dt>Waktu ajukan</dt>
                                    <dd>{{ $waktuPengajuan }}</dd>
                                </div>
                                <div>
                                    <dt>{{ $adalahBahan ? 'Pengembalian' : 'Diminta kembali' }}</dt>
                                    <dd>{{ $waktuKembali }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="pikat-struk-qr" aria-hidden="true">
                            {!! $qrSvg !!}
                        </div>
                    </section>

                    <p class="pikat-struk-instruksi" role="note">
                        Serahkan struk ini ke meja Toolman
                    </p>
                </aside>
            </div>

            <footer class="pikat-struk-kaki">
                <p>Dicetak dari PIKAT pada {{ $waktuCetak }}</p>
            </footer>
        </article>
    </main>
</body>
</html>
