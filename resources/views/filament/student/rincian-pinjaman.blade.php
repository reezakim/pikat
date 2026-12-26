@use('App\Support\Waktu')
<dl class="pikat-ringkasan">
    <div><dt>Tujuan</dt><dd>{{ $transaksi->purpose }}</dd></div>
    @if ($transaksi->isRequest())
        <div>
            <dt>Jumlah</dt>
            <dd>
                @foreach ($transaksi->items as $item)
                    <span class="pikat-baris">{{ $item->studentName() }}: {{ $item->quantityDetail() }}</span>
                @endforeach
            </dd>
        </div>
    @else
        <div>
            <dt>{{ $transaksi->approved_due_at ? __('peminjaman.waktu_kembali') : __('peminjaman.waktu_kembali_diminta') }}</dt>
            <dd>{{ Waktu::tampil($transaksi->dueAt()) }}</dd>
        </div>
    @endif
    @if ($transaksi->componentLines() !== [])
        <div>
            <dt>Kelengkapan</dt>
            <dd>
                @foreach ($transaksi->componentLines() as $nomor => $isi)
                    <span class="pikat-baris"><span class="pikat-nomor">{{ $nomor }}</span>: {{ $isi }}</span>
                @endforeach
            </dd>
        </div>
    @endif
    @if ($transaksi->extensions->isNotEmpty())
        <div>
            <dt>Tambah waktu</dt>
            <dd>
                @foreach ($transaksi->extensions as $permintaan)
                    <span class="pikat-baris">{{ $permintaan->summary() }}</span>
                @endforeach
            </dd>
        </div>
    @endif
</dl>
