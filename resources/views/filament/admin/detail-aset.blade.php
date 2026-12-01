<div class="pikat-pinjaman">
    <img class="pikat-foto-aset" src="{{ \App\Filament\Support\FotoBarang::url($aset->displayPhoto()) }}" alt="Foto {{ $aset->inventory_number }}">

    <dl class="pikat-ringkasan">
        <div><dt>Barang</dt><dd>{{ $aset->catalogItem->name }}</dd></div>
        <div><dt>Spesifikasi</dt><dd>{{ $aset->catalogItem->specification ?? 'Belum diisi' }}</dd></div>
        <div><dt>Kondisi</dt><dd>{{ $aset->condition_status->getLabel() }}</dd></div>
        @if ($aset->needs_verification)
            <div><dt>Verifikasi</dt><dd class="pikat-bahaya">Perlu verifikasi. Belum bisa dipinjam.</dd></div>
        @endif
        <div><dt>Status</dt><dd>{{ $aset->operational_status->getLabel() }}</dd></div>
        <div><dt>Peminjam sekarang</dt><dd>{{ $peminjam ? $peminjam->name.($peminjam->class_name ? ', '.$peminjam->class_name : '') : 'Tidak ada' }}</dd></div>
        <div>
            <dt>Riwayat kerusakan</dt>
            <dd>
                @forelse ($riwayat as $kasus)
                    <span class="pikat-baris">{{ $kasus->borrowingItem->borrowing->transaction_number }}: {{ $kasus->historyLine() }}</span>
                @empty
                    Tidak ada
                @endforelse
            </dd>
        </div>
    </dl>
</div>
