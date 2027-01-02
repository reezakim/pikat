<div class="pikat-pinjaman">
    <img class="pikat-foto-aset" src="{{ \App\Filament\Support\FotoBarang::url($aset->displayPhoto(), $aset->catalogItem) }}" alt="Foto {{ $aset->inventory_number }}">

    <dl class="pikat-ringkasan">
        <div><dt>Barang</dt><dd>{{ $aset->catalogItem->name }}</dd></div>
        <div><dt>Spesifikasi</dt><dd>{{ $aset->catalogItem->specification ?? 'Belum diisi' }}</dd></div>
        <div><dt>Kondisi</dt><dd>{{ $aset->condition_status->getLabel() }}</dd></div>
        @if ($aset->needs_verification)
            <div><dt>Verifikasi</dt><dd class="pikat-bahaya">Perlu verifikasi. Belum bisa dipinjam.</dd></div>
        @endif
        <div><dt>Status</dt><dd>{{ $aset->operational_status->getLabel() }}</dd></div>
        <div>
            <dt>Label QR</dt>
            <dd>
                @if ($aset->isLabeled() && $aset->isLabelQueued())
                    Sudah berlabel ({{ \App\Support\Waktu::tampil($aset->labeled_at) }}), antre cetak ulang
                @elseif ($aset->isLabeled())
                    Sudah berlabel ({{ \App\Support\Waktu::tampil($aset->labeled_at) }})
                @elseif ($aset->isLabelQueued())
                    Antre cetak label
                @else
                    Belum berlabel
                @endif
            </dd>
        </div>
        @if ($aset->khusus_guru)
            <div><dt>Siapa yang boleh meminjam</dt><dd>{{ \App\Models\Asset::MARK_TEACHER }}</dd></div>
        @endif
        <div><dt>Peminjam sekarang</dt><dd>{{ $peminjam ? "{$peminjam->name}, {$peminjam->keteranganPeminjam()}" : 'Tidak ada' }}</dd></div>
        <div>
            <dt>Riwayat kerusakan</dt>
            <dd>
                @forelse ($riwayat as $kasus)
                    <span class="pikat-baris">{{ $kasus->borrowingItem->borrowing->transaction_number }}: {{ $kasus->historyLine(auth()->user()) }}</span>
                @empty
                    Tidak ada
                @endforelse
            </dd>
        </div>
    </dl>
</div>
