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
<body>
    <header class="pikat-struk-toolbar">
        <div class="pikat-struk-toolbar-inner">
            <div class="pikat-struk-toolbar-info">
                <a class="pikat-struk-kembali" href="{{ $urlKembali }}">Kembali</a>
                <p class="pikat-struk-toolbar-judul">Cetak Struk Transaksi</p>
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
                            href="{{ route('admin.peminjaman.struk', ['borrowing' => $borrowing, 'format' => $kunci]) }}"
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
        <article class="pikat-struk-kertas is-{{ $format }}" data-format-struk="{{ $format }}">
            <div class="pikat-struk-grid">
                <div class="pikat-struk-kolom-utama">
                    <header class="pikat-struk-kepala">
                        @if (in_array($format, ['a5', 'a6'], true))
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

                    <section class="pikat-struk-bagian pikat-struk-bagian-peminjam" aria-labelledby="judul-peminjam">
                        <h2 id="judul-peminjam" class="pikat-struk-subjudul">Identitas peminjam</h2>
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

                    <section class="pikat-struk-bagian pikat-struk-bagian-barang" aria-labelledby="judul-barang">
                        <h2 id="judul-barang" class="pikat-struk-subjudul">
                            {{ $adalahBahan ? 'Daftar bahan' : 'Daftar barang' }} ({{ count($daftarBarang) }})
                        </h2>

                        @if ($daftarBarang === [])
                            <p class="pikat-struk-kosong">Belum ada barang yang disetujui pada transaksi ini.</p>
                        @else
                            <ul class="pikat-struk-daftar-barang">
                                @foreach ($daftarBarang as $barang)
                                    <li class="pikat-struk-item">
                                        <div class="pikat-struk-item-utama">
                                            @if ($barang['nomor'] !== null)
                                                <span class="pikat-struk-item-nomor pikat-struk-mono">{{ $barang['nomor'] }}</span>
                                            @endif
                                            <span class="pikat-struk-item-nama">{{ $barang['nama'] }}</span>
                                            @if ($barang['jumlah'] !== null)
                                                <span class="pikat-struk-item-jumlah">{{ $barang['jumlah'] }}</span>
                                            @endif
                                        </div>
                                        @if ($barang['kelengkapan'] !== null)
                                            <p class="pikat-struk-item-kelengkapan">Kelengkapan: {{ $barang['kelengkapan'] }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>

                    <section class="pikat-struk-bagian pikat-struk-bagian-petugas" aria-labelledby="judul-petugas">
                        <h2 id="judul-petugas" class="pikat-struk-subjudul">Penanggung jawab</h2>
                        <dl class="pikat-struk-daftar-meta">
                            <div>
                                <dt>Toolman</dt>
                                <dd>{{ $penanggungJawab }}</dd>
                            </div>
                            @if ($penyetuju !== null)
                                <div>
                                    <dt>Disetujui oleh</dt>
                                    <dd>{{ $penyetuju }}</dd>
                                </div>
                            @endif
                            @if ($catatan !== null)
                                <div>
                                    <dt>Catatan</dt>
                                    <dd>{{ $catatan }}</dd>
                                </div>
                            @endif
                        </dl>
                    </section>
                </div>

                <aside class="pikat-struk-kolom-samping" aria-label="Identitas transaksi dan pengesahan">
                    <section class="pikat-struk-transaksi" aria-label="Identitas transaksi">
                        <div class="pikat-struk-transaksi-info">
                            <p class="pikat-struk-kode pikat-struk-mono">{{ $borrowing->transaction_number }}</p>
                            <dl class="pikat-struk-daftar-meta">
                                <div>
                                    <dt>Status</dt>
                                    <dd>{{ $borrowing->status->getLabel() }}</dd>
                                </div>
                                <div>
                                    <dt>{{ $adalahBahan ? 'Waktu permintaan' : 'Waktu pinjam' }}</dt>
                                    <dd>{{ $waktuPinjam }}</dd>
                                </div>
                                <div>
                                    <dt>{{ $adalahBahan ? 'Pengembalian' : 'Batas kembali' }}</dt>
                                    <dd>{{ $batasKembali }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="pikat-struk-qr" aria-hidden="true">
                            {!! $qrSvg !!}
                        </div>
                    </section>

                    @if ($format === 'a5')
                        <section class="pikat-struk-paraf" data-blok-paraf aria-label="Kolom tanda tangan dan paraf">
                            <div class="pikat-struk-paraf-kolom">
                                <p class="pikat-struk-paraf-peran">Peminjam</p>
                                <div class="pikat-struk-paraf-ruang" aria-hidden="true"></div>
                                <p class="pikat-struk-paraf-nama">{{ $borrowing->user->name }}</p>
                            </div>
                            <div class="pikat-struk-paraf-kolom">
                                <p class="pikat-struk-paraf-peran">Toolman</p>
                                <div class="pikat-struk-paraf-ruang" aria-hidden="true"></div>
                                <p class="pikat-struk-paraf-nama">{{ $penanggungJawab }}</p>
                            </div>
                        </section>
                    @endif
                </aside>
            </div>

            <footer class="pikat-struk-kaki">
                <p>Dicetak dari PIKAT pada {{ $waktuCetak }}</p>
            </footer>
        </article>
    </main>
</body>
</html>
