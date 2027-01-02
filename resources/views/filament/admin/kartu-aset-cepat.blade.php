@if ($konteks === null)
    <p class="pikat-kartu-scan-kosong">Data aset aktif tidak ditemukan.</p>
@else
    <div class="pikat-kartu-scan" data-kartu-aset-cepat="{{ $konteks['aset']->inventory_number }}">
        <div class="pikat-kartu-scan-atas">
            <img
                class="pikat-kartu-scan-foto"
                src="{{ $konteks['foto'] }}"
                alt="Foto {{ $konteks['aset']->inventory_number }}"
                width="76"
                height="76"
                loading="eager"
            >
            <div class="pikat-kartu-scan-identitas">
                <div class="pikat-kartu-scan-baris-status">
                    <span class="pikat-nomor pikat-kartu-scan-nomor">{{ $konteks['aset']->inventory_number }}</span>
                    <span class="pikat-kartu-scan-status is-{{ $konteks['status_nada'] }}">
                        {{ $konteks['status_label'] }}
                    </span>
                </div>
                <p class="pikat-kartu-scan-nama">{{ $konteks['nama'] }}</p>
            </div>
        </div>

        <dl class="pikat-kartu-scan-meta">
            <div>
                <dt>Lokasi</dt>
                <dd>{{ $konteks['lokasi'] }}</dd>
            </div>
            <div>
                <dt>Kondisi fisik</dt>
                <dd>{{ $konteks['kondisi'] }}</dd>
            </div>
            <div>
                <dt>Status label QR</dt>
                <dd>{{ $konteks['status_label_qr'] }}</dd>
            </div>
        </dl>

        @if ($konteks['transaksi'] !== null)
            <section class="pikat-kartu-scan-transaksi" aria-label="Ringkasan transaksi aktif">
                <div class="pikat-kartu-scan-transaksi-kepala">
                    <span class="pikat-kartu-scan-transaksi-judul">Transaksi aktif</span>
                    <span class="pikat-nomor pikat-kartu-scan-kode">{{ $konteks['transaksi']['kode'] }}</span>
                </div>

                <dl class="pikat-kartu-scan-meta">
                    <div>
                        <dt>Peminjam</dt>
                        <dd>{{ $konteks['transaksi']['peminjam'] }} ({{ $konteks['transaksi']['kelas'] }})</dd>
                    </div>
                    <div>
                        <dt>Batas waktu kembali</dt>
                        <dd @class(['pikat-bahaya' => $konteks['transaksi']['terlambat']])>
                            {{ $konteks['transaksi']['waktu_kembali'] }}
                            @if ($konteks['transaksi']['terlambat'])
                                (Terlambat)
                            @endif
                        </dd>
                    </div>
                    @if ($konteks['transaksi']['diterima'] !== null)
                        <div>
                            <dt>Diterima kembali</dt>
                            <dd>{{ $konteks['transaksi']['diterima'] }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($konteks['masalah_kelengkapan'] !== [])
                    <p class="pikat-kartu-scan-catatan" role="status">
                        Kelengkapan belum selesai: {{ implode(', ', $konteks['masalah_kelengkapan']) }}. Selesaikan kelengkapan sebelum memeriksa unit.
                    </p>
                @endif
            </section>
        @endif
    </div>
@endif
