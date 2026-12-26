<dl class="pikat-ringkasan">
    <div>
        <dt>Barang</dt>
        <dd>
            @forelse ($isi as ['kartu' => $kartu, 'jumlah' => $jumlah, 'batas' => $batas])
                <div class="pikat-isi-keranjang" wire:key="isi-{{ $kartu->id() }}">
                    <span>
                        {{ $kartu->nama }}
                        @if ($kartu->kelengkapan())
                            <span class="pikat-baris pikat-kecil">{{ $kartu->kelengkapan() }}</span>
                        @endif
                    </span>
                    @include('filament.student.pengatur-jumlah')
                </div>
            @empty
                <span class="pikat-baris">Keranjang kosong. Tutup jendela ini, lalu pilih barang.</span>
            @endforelse
        </dd>
    </div>
</dl>
