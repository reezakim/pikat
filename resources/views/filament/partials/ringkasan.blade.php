{{--
    Ringkasan satu transaksi di atas jendela aksi: siapa, kelompok dan jumlahnya, tujuan, dan waktu kembali.
    Nomor unit ada di daftar di bawahnya, jadi tidak disebut di sini. Pilihan:
    $barang = false: barangnya sudah menjadi isi jendela (Tinjau). $unit: jendela untuk satu unit saja (Periksa).
--}}
@php
    use App\Support\Waktu;

    $barang ??= true;
    $unit ??= null;
@endphp

<div class="pikat-ringkas">
    <div class="pikat-ringkas-siapa">
        <img class="pikat-foto" src="{{ filament()->getUserAvatarUrl($borrowing->user) }}" alt="Foto {{ $borrowing->user->name }}">
        <div>
            <strong>{{ $borrowing->user->name }}</strong>
            <span class="pikat-baris pikat-bantu">{{ $borrowing->user->class_name ?? 'Kelas belum diisi' }} <span class="pikat-nomor">{{ $borrowing->transaction_number }}</span></span>
        </div>
    </div>

    <dl class="pikat-ringkasan">
        @if ($unit)
            <div>
                <dt>Barang</dt>
                <dd>{{ $unit->staffName() }} <span class="pikat-nomor">{{ $unit->asset?->inventory_number }}</span></dd>
            </div>
        @elseif ($borrowing->isRequest())
            <div>
                <dt>Barang</dt>
                <dd>
                    @foreach ($borrowing->items as $item)
                        <span class="pikat-baris">{{ $item->studentName() }}, {{ $item->quantityDetail() }}</span>
                    @endforeach
                </dd>
            </div>
        @elseif ($barang)
            <div>
                <dt>Barang</dt>
                <dd>
                    {{ $borrowing->studentSummary() }}
                    @if ($borrowing->cutoffLabel())
                        <x-filament::badge color="warning" icon="heroicon-m-clock">{{ $borrowing->cutoffLabel() }}</x-filament::badge>
                    @endif
                </dd>
            </div>
        @endif
        <div><dt>Tujuan</dt><dd>{{ $borrowing->purpose }}</dd></div>
        @unless ($borrowing->isRequest())
            <div><dt>{{ $borrowing->approved_due_at ? __('peminjaman.waktu_kembali') : __('peminjaman.waktu_kembali_diminta') }}</dt><dd>{{ Waktu::tampil($borrowing->dueAt()) }}</dd></div>
        @endunless
    </dl>
</div>
