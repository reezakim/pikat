@php
    use App\Support\Waktu;
@endphp

<x-filament-panels::page>
    <article class="pikat-pinjaman">
        <div class="pikat-orang">
            <img class="pikat-foto is-besar" src="{{ filament()->getUserAvatarUrl($siswa) }}" alt="Foto {{ $siswa->name }}">
            <dl class="pikat-ringkasan">
                <div><dt>Nama</dt><dd>{{ $siswa->name }}</dd></div>
                @unless ($siswa->isTeacher())
                    <div><dt>Kelas</dt><dd>{{ $siswa->class_name ?? 'Belum diisi' }}</dd></div>
                    <div><dt>NIS</dt><dd>{{ $siswa->student_number ?? 'Belum diisi' }}</dd></div>
                @endunless
                <div><dt>Status akun</dt><dd>{{ $siswa->is_active ? 'Aktif' : 'Diarsipkan '.Waktu::tampil($siswa->archived_at) }}</dd></div>
                @if ($siswa->archive_reason)
                    <div><dt>Alasan arsip</dt><dd>{{ $siswa->archive_reason }}</dd></div>
                @endif
            </dl>
        </div>
        <dl class="pikat-angka">
            <div><dt>Kali meminjam</dt><dd>{{ $jumlahPinjam }}</dd></div>
            <div><dt>Unit terlambat</dt><dd>{{ $terlambat->count() }}</dd></div>
            <div><dt>Unit rusak</dt><dd>{{ $rusak->count() }}</dd></div>
        </dl>
    </article>

    <x-filament::section heading="Riwayat pinjam dan minta">
        @if ($riwayat->isEmpty())
            <p class="pikat-bantu">Belum pernah mengajukan pinjaman atau permintaan.</p>
        @else
            <div class="pikat-gulir">
                <table class="pikat-tabel">
                    <thead><tr><th scope="col">Barang</th><th scope="col">Unit atau jumlah</th><th scope="col">Diajukan</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($riwayat as $item)
                            <tr wire:key="riwayat-{{ $item->id }}">
                                <td>{{ $item->staffName() }}</td>
                                <td class="pikat-nomor">{{ $item->isRequest() ? $item->quantityLabel() : ($item->asset?->inventory_number ?? '-') }}</td>
                                <td>{{ Waktu::tampil($item->borrowing->requested_at) }}</td>
                                <td><x-filament::badge :color="$item->item_status->getColor()">{{ $item->item_status->getLabel() }}</x-filament::badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-filament::pagination :paginator="$riwayat" />
        @endif
    </x-filament::section>

    <x-filament::section heading="Riwayat terlambat">
        @forelse ($terlambat as $item)
            <p class="pikat-catatan" wire:key="terlambat-{{ $item->id }}">
                <strong>{{ $item->unitLabel() }}</strong><br>
                {{ __('peminjaman.baris_profil_terlambat', ['waktu' => Waktu::tampil($item->borrowing->approved_due_at), 'diterima' => Waktu::tampil($item->returnInspection->received_at)]) }}
            </p>
        @empty
            <p class="pikat-bantu">Tidak ada pengembalian terlambat.</p>
        @endforelse
    </x-filament::section>

    <x-filament::section heading="Sanksi">
        @forelse ($sanksi as $baris)
            <div class="pikat-catatan" wire:key="sanksi-{{ $baris->id }}">
                <x-filament::badge :color="$baris->statusColor()">{{ $baris->statusLabel() }}</x-filament::badge>
                <p>Terlambat mengembalikan {{ $baris->cause() }}, dicatat {{ Waktu::tampil($baris->triggered_at) }}.</p>
                @if ($baris->starts_at)
                    <p>Mulai {{ Waktu::tampil($baris->starts_at) }}, sampai {{ Waktu::tampil($baris->ends_at) }}@if ($baris->isRunning()), sisa {{ Waktu::hitungMundur($baris->ends_at) }}@endif.</p>
                @endif
                @if ($baris->released_at)
                    <p>Dicabut {{ Waktu::tampil($baris->released_at) }} oleh {{ $baris->releaser?->name ?? 'petugas' }}: {{ $baris->release_reason }}</p>
                @endif
            </div>
        @empty
            <p class="pikat-bantu">Tidak pernah kena sanksi.</p>
        @endforelse
    </x-filament::section>

    <x-filament::section heading="Riwayat kerusakan">
        @forelse ($rusak as $item)
            <p class="pikat-catatan" wire:key="rusak-{{ $item->id }}">
                <strong>{{ $item->unitLabel() }}</strong><br>
                Diperiksa {{ Waktu::tampil($item->returnInspection->completed_at) }}: {{ $item->returnInspection->notes ?? '-' }}
                @if ($item->followUp)<br>{{ $item->followUp->historyLine(auth()->user()) }}@endif
            </p>
        @empty
            <p class="pikat-bantu">Tidak ada barang yang kembali dalam keadaan rusak.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
