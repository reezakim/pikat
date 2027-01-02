<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Label QR A4 | PIKAT</title>
    <link rel="icon" href="{{ asset('brand/favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/pikat-cetak-label.css') }}?v={{ filemtime(public_path('css/pikat-cetak-label.css')) }}">
    <script src="{{ asset('js/pikat-cetak-label.js') }}?v={{ filemtime(public_path('js/pikat-cetak-label.js')) }}" defer></script>
</head>
<body>
    <header class="pikat-cetak-toolbar">
        <div class="pikat-cetak-toolbar-inner">
            <div class="pikat-cetak-judul-grup">
                <a class="pikat-cetak-kembali" href="{{ $urlAset }}">Kembali ke Unit Aset</a>
                <h1 class="pikat-cetak-judul">Cetak Label QR A4</h1>
                <p class="pikat-cetak-ringkas">
                    @if ($items->isEmpty())
                        Tidak ada label yang siap dicetak.
                    @else
                        {{ $items->count() }} stiker ({{ count($halaman) }} lembar A4)@if ($mulai > 1), mulai kotak ke-{{ $mulai }} (melewati {{ $mulai - 1 }} kotak pertama)@endif
                    @endif
                </p>
            </div>

            @if ($items->isNotEmpty())
                <div class="pikat-cetak-kontrol">
                    <form class="pikat-cetak-form-mulai" method="GET" action="{{ route('admin.aset.cetak-label') }}" data-form-mulai>
                        @if ($idsParam !== null)
                            <input type="hidden" name="ids" value="{{ $idsParam }}">
                        @endif
                        <label class="pikat-cetak-label-mulai" for="select-mulai-kotak">Mulai dari kotak ke-</label>
                        <select class="pikat-cetak-select" id="select-mulai-kotak" name="mulai" data-select-mulai>
                            @for ($kotak = 1; $kotak <= 24; $kotak++)
                                <option value="{{ $kotak }}" @selected($mulai === $kotak)>{{ $kotak }}</option>
                            @endfor
                        </select>
                        <noscript>
                            <button class="pikat-cetak-btn pikat-cetak-btn-sekunder" type="submit">Terapkan</button>
                        </noscript>
                    </form>

                    <button class="pikat-cetak-btn pikat-cetak-btn-utama" type="button" data-tombol-cetak>
                        Cetak / Simpan PDF
                    </button>

                    <form class="pikat-cetak-form-terpasang" method="POST" action="{{ route('admin.aset.cetak-label.terpasang') }}">
                        @csrf
                        @foreach ($items as $item)
                            <input type="hidden" name="ids[]" value="{{ $item['id'] }}">
                        @endforeach
                        <button class="pikat-cetak-btn pikat-cetak-btn-terpasang" type="submit">
                            Tandai Sudah Ditempel
                        </button>
                    </form>
                </div>
            @endif
        </div>

        @if (session('status'))
            <div class="pikat-cetak-pesan pikat-cetak-pesan-sukses" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($dariAntrean && $totalAntrean !== null && $totalAntrean > $items->count())
            <div class="pikat-cetak-pesan pikat-cetak-pesan-info" role="status">
                Menampilkan {{ $items->count() }} dari {{ $totalAntrean }} aset dalam antrean (batas {{ $maksCetak }} aset per cetak). Setelah ditandai sudah ditempel, sisa antrean muncul di sesi cetak berikutnya.
            </div>
        @endif
    </header>

    <main class="pikat-cetak-kanvas">
        @if ($items->isEmpty())
            <section class="pikat-cetak-kosong" aria-label="Antrean cetak kosong">
                <h2 class="pikat-cetak-kosong-judul">Belum ada aset dalam antrean cetak label</h2>
                <p class="pikat-cetak-kosong-teks">
                    Pilih aset di halaman Unit Aset lalu jalankan aksi <strong>Masuk antrean label</strong> atau <strong>Cetak label A4</strong>, atau antrekan langsung saat memeriksa barang kembali.
                </p>
                <a class="pikat-cetak-btn pikat-cetak-btn-utama" href="{{ $urlAset }}">Buka Unit Aset</a>
            </section>
        @else
            <div class="pikat-cetak-gulir">
                @foreach ($halaman as $indexHalaman => $daftarSlot)
                    <section class="pikat-lembar-a4" data-lembar-a4="{{ $indexHalaman + 1 }}" aria-label="Lembar A4 {{ $indexHalaman + 1 }}">
                        <div class="pikat-grid-stiker">
                            @foreach ($daftarSlot as $slot)
                                @if ($slot === null)
                                    <div class="pikat-stiker-kosong" data-stiker-kosong="true" aria-hidden="true"></div>
                                @else
                                    <article class="pikat-stiker" data-stiker-aset="{{ $slot['inventory_number'] }}">
                                        <div class="pikat-stiker-qr" aria-hidden="true">
                                            {!! $slot['qr_svg'] !!}
                                        </div>
                                        <div class="pikat-stiker-info">
                                            <div class="pikat-stiker-header">
                                                <div class="pikat-stiker-logo-kiri">
                                                    <img class="pikat-stiker-logo" src="{{ asset('brand/logo-smkn1katapang.png') }}" alt="Logo SMKN 1 Katapang" width="253" height="254" loading="eager">
                                                    <img class="pikat-stiker-logo" src="{{ asset('brand/logo-tjkt.png') }}" alt="Logo TJKT" width="421" height="512" loading="eager">
                                                </div>
                                                <img class="pikat-stiker-logo-pikat" src="{{ asset('brand/pikat-logo.svg') }}" alt="Logo PIKAT" width="355" height="100" loading="eager">
                                            </div>
                                            <div class="pikat-stiker-detail">
                                                <span class="pikat-stiker-nomor">{{ $slot['inventory_number'] }}</span>
                                                <span class="pikat-stiker-nama">{{ $slot['nama'] }}</span>
                                                <span class="pikat-stiker-lokasi">{{ $slot['lokasi'] }}</span>
                                            </div>
                                        </div>
                                    </article>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    </main>
</body>
</html>
