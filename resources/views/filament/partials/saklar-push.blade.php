{{-- Saklar "Notifikasi di perangkat ini" di menu pengguna (public/js/pikat-push.js). --}}
<div class="pikat-saklar-suara pikat-saklar-push" x-data>
    <span id="pikat-saklar-push-label" class="pikat-saklar-suara-label">Notifikasi di perangkat ini</span>
    {{-- x-effect mengembalikan posisinya bila penyalaannya batal. "click.stop" supaya tidak menimpa x-on:click bawaan toggle. --}}
    <x-filament::toggle
        state="false"
        x-effect="state = ($store.pikatPush.sibuk, $store.pikatPush.menyala)"
        x-on:click.stop="$store.pikatPush.ubah()"
        x-bind:disabled="! $store.pikatPush.bisaDiubah"
        aria-labelledby="pikat-saklar-push-label"
        aria-describedby="pikat-saklar-push-kalimat"
    />
    <p id="pikat-saklar-push-kalimat" class="pikat-saklar-push-kalimat" role="status" x-text="$store.pikatPush.kalimat"></p>
    <x-filament::link
        tag="button"
        type="button"
        size="sm"
        x-cloak
        x-show="$store.pikatPush.menyala"
        x-on:click="$store.pikatPush.coba()"
        x-bind:disabled="$store.pikatPush.sibuk"
    >
        Kirim percobaan
    </x-filament::link>
</div>
