@php
    $record = $getRecord();
    $status = $record->operational_status;
@endphp

<div class="pikat-aset-status">
    <x-filament::badge :color="$status->getColor()" :icon="$status->getIcon()">
        {{ $status->getLabel() }}
    </x-filament::badge>

    @if ($record->needs_verification)
        <x-filament::badge color="warning" icon="heroicon-m-exclamation-triangle">
            {{ \App\Models\Asset::MARK_VERIFY }}
        </x-filament::badge>
    @endif

    @if ($record->khusus_guru)
        <x-filament::badge color="gray" icon="heroicon-m-academic-cap">
            {{ \App\Models\Asset::MARK_TEACHER }}
        </x-filament::badge>
    @endif
</div>
