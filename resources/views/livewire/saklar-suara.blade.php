{{-- Saklar "Suara notifikasi" di menu pengguna (App\Livewire\SaklarSuara). --}}
<div class="pikat-saklar-suara">
    <span id="pikat-saklar-suara-label" class="pikat-saklar-suara-label">Suara notifikasi</span>
    <x-filament::toggle
        :state="$aktif ? 'true' : 'false'"
        wire:click="ubah"
        wire:key="saklar-suara-{{ $aktif ? 'nyala' : 'mati' }}"
        aria-labelledby="pikat-saklar-suara-label"
    />
    <x-filament::link
        tag="button"
        type="button"
        size="sm"
        x-on:click="window.PikatSuara?.coba()"
        :disabled="! $aktif"
    >
        Coba suara
    </x-filament::link>
</div>
