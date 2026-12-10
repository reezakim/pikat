import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Aset yang dibundel Vite. Gaya panel tetap di public/css/pikat.css (dimuat langsung oleh panel Filament).
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/pikat-suara.js'],
            refresh: false,
        }),
    ],
});
