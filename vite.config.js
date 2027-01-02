import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Aset yang dibundel Vite. Gaya panel tetap di public/css/pikat.css (dimuat langsung oleh panel Filament).
// pikat-tur.js (GSAP, driver.js, dan gayanya) hanya dimuat saat fitur demo menyala (PIKAT_FITUR_DEMO), dari partial tur.
// pikat-pengenalan.js hanya dimuat saat pengenalan siswa akan tampil; GSAP dan driver.js dimuat lazy dari skrip itu.
// pikat-qr-pemicu.js hanya dimuat di panel Admin; pikat-qr-scan.js (html5-qrcode) di-import dinamis saat Scan QR diklik.
export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/js/pikat-suara.js',
                'resources/js/pikat-tur.js',
                'resources/js/pikat-pengenalan.js',
                'resources/js/pikat-qr-pemicu.js',
                'resources/js/pikat-scanner-hp.js',
            ],
            refresh: false,
        }),
    ],
});
