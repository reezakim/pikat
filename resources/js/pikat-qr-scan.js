// Modul pemindai kamera QR lazy-loaded (html5-qrcode dibundel lokal via Vite, tanpa CDN).
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

let pemindaiAktif = null;
let sedangBerhenti = false;

/** Mulai kamera belakang pada elemen target dan hentikan otomatis setelah satu QR sah terbaca. */
export async function mulaiKameraQr(elementId, { onDecode, onError }) {
    await hentikanKameraQr();

    const instance = new Html5Qrcode(elementId, {
        formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
        verbose: false,
    });
    pemindaiAktif = instance;

    try {
        await instance.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: (lebar, tinggi) => {
                    const sisi = Math.max(160, Math.min(260, Math.floor(Math.min(lebar, tinggi) * 0.72)));
                    return { width: sisi, height: sisi };
                },
                aspectRatio: 1.333,
                disableFlip: false,
            },
            (teksTerbaca) => {
                if (typeof onDecode === 'function') {
                    onDecode(teksTerbaca);
                }
            },
            () => {
                // Frame tanpa QR diabaikan agar tidak membanjiri konsol.
            },
        );
    } catch (galat) {
        if (pemindaiAktif === instance) {
            await hentikanKameraQr();
        }
        if (typeof onError === 'function') {
            onError(galat);
        }
    }
}

/** Hentikan stream kamera dan bersihkan DOM pratinjau dengan aman. */
export async function hentikanKameraQr() {
    const instance = pemindaiAktif;
    if (!instance || sedangBerhenti) {
        return;
    }

    sedangBerhenti = true;
    pemindaiAktif = null;

    try {
        if (instance.isScanning) {
            await instance.stop();
        }
    } catch {
        // Stream sudah berhenti atau tab berpindah.
    }

    try {
        instance.clear();
    } catch {
        // Elemen pratinjau mungkin sudah diganti oleh navigasi SPA.
    } finally {
        sedangBerhenti = false;
    }
}
