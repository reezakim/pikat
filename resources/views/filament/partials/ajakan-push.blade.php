{{-- Ajakan menyalakan notifikasi HP (P48). Yang menentukan tampil atau tidaknya App\Support\Push::ajakan() dan browser. --}}
<section class="pikat-ajakan" x-data x-cloak x-show="$store.pikatPush?.ajakan" wire:key="ajakan-push" wire:ignore aria-label="Notifikasi HP">
    <x-filament::icon icon="heroicon-o-bell-alert" class="pikat-ikon" />
    <div>
        <h2>{{ $judul }}</h2>
        <p role="status" x-text="$store.pikatPush?.kalimat"></p>
        <div class="pikat-ajakan-aksi">
            <x-filament::button
                size="sm"
                x-show="$store.pikatPush?.keadaan === 'mati'"
                x-on:click="$store.pikatPush.nyalakan()"
                x-bind:disabled="$store.pikatPush?.sibuk"
            >
                Nyalakan
            </x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="$store.pikatPush.tutupAjakan()">Tutup</x-filament::button>
        </div>
    </div>
</section>
