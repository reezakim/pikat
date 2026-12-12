@php
    use App\Support\Waktu;
@endphp

@forelse ($pergerakan as $gerak)
    <div class="pikat-catatan" wire:key="gerak-{{ $gerak->id }}">
        <strong>{{ $gerak->type->getLabel() }}: {{ $gerak->quantity > 0 ? '+' : '' }}{{ $saldo->label($gerak->quantity) }}</strong>
        <span class="pikat-baris pikat-kecil">
            {{ Waktu::tampil($gerak->created_at) }}, {{ $gerak->creator?->name ?? ($gerak->created_by === null ? 'konsol' : 'petugas') }}
            @if ($gerak->borrowingItem)
                , <span class="pikat-nomor">{{ $gerak->borrowingItem->borrowing->transaction_number }}</span>
            @endif
            @if ($gerak->source_reference)
                , sumber: {{ $gerak->source_reference }}
            @endif
            @if ($gerak->acquired_period)
                , tahun: {{ $gerak->acquired_period }}
            @endif
        </span>
        @if ($gerak->note)
            <span class="pikat-baris pikat-isi-pesan">{{ $gerak->note }}</span>
        @endif
    </div>
@empty
    <p class="pikat-bantu">Belum ada pergerakan.</p>
@endforelse
