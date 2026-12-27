@php($jalur = $getStatePath())
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="pikat-jam"
        wire:ignore
        wire:key="{{ $getLivewireKey() }}.pilih-jam"
        x-data="pikatJam({ nilai: $wire.{{ $applyStateBindingModifiers("\$entangle('{$jalur}')") }}, ...@js($getPengaturan()) })"
        :class="{ 'is-lewat': lewat, 'is-kosong': ! ada }"
    >
        <div class="pikat-jam-lama" role="group" aria-label="Lama pinjam">
            <template x-for="satu in lama" :key="satu.menit">
                <button type="button" x-text="satu.label" @click="pilihLama(satu.menit)" :aria-pressed="terpilih(satu.menit)"></button>
            </template>
        </div>

        <div class="pikat-jam-angka">
            <button type="button" aria-label="Kurangi 15 menit" @click="geser(-15)" :disabled="! ada || waktu <= awal">&minus;</button>
            <p><strong x-text="jam"></strong> <span x-text="keterangan"></span></p>
            <button type="button" aria-label="Tambah 15 menit" @click="geser(15)">+</button>
        </div>

        <input
            type="range" id="{{ $getId() }}" step="300000"
            :min="awal" :max="akhir" :value="ada ? waktu : awal" :style="`--isi: ${persen}%`"
            :aria-valuetext="`${jam} ${keterangan}`"
            @input="atur(Number($event.target.value))"
        >
        <div class="pikat-jam-ujung" aria-hidden="true"><span x-text="ujungAwal"></span><span x-text="format(akhir)"></span></div>

        <label class="pikat-jam-hari">Tanggal <input
            type="date" :min="hariIni"
            x-effect="if (tanggal !== $el.value && document.activeElement !== $el) $el.value = tanggal"
            @change="pilihTanggal($event.target.value)" @blur="$el.value = tanggal"
        ></label>
    </div>
</x-dynamic-component>
