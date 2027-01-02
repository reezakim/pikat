// Modul pemindai kamera QR lazy-loaded (html5-qrcode dibundel lokal via Vite, tanpa CDN).
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

let pemindaiAktif = null;
let sedangBerhenti = false;

function periksaDukunganSenter(instance) {
    try {
        const kamera = instance.getRunningTrackCameraCapabilities?.();
        if (kamera?.torchFeature?.().isSupported?.()) {
            return true;
        }

        const kapabilitas = instance.getRunningTrackCapabilities?.();
        return Boolean(kapabilitas?.torch);
    } catch {
        return false;
    }
}

/** Mulai kamera belakang dengan kotak bidik QR persegi proporsional dan detektor native bila didukung. */
export async function mulaiKameraQr(elementId, { onDecode, onError, onReady }) {
    await hentikanKameraQr();

    const instance = new Html5Qrcode(elementId, {
        formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
        useBarCodeDetectorIfSupported: true,
        verbose: false,
    });
    pemindaiAktif = instance;

    try {
        await instance.start(
            { facingMode: 'environment' },
            {
                fps: 15,
                qrbox: (lebar, tinggi) => {
                    const dasar = Math.min(lebar, tinggi);
                    const sisi = Math.max(150, Math.min(280, Math.floor(dasar * 0.72)));
                    return { width: sisi, height: sisi };
                },
                disableFlip: true,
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

        if (typeof onReady === 'function') {
            onReady({ dukunganSenter: periksaDukunganSenter(instance) });
        }
    } catch (galat) {
        if (pemindaiAktif === instance) {
            await hentikanKameraQr();
        }
        if (typeof onError === 'function') {
            onError(galat);
        }
    }
}

/** Nyalakan atau matikan lampu senter (torch) pada track kamera yang sedang berjalan. */
export async function aturSenterQr(aktif) {
    const instance = pemindaiAktif;
    if (!instance || !instance.isScanning) {
        return false;
    }

    const fiturSenter = instance.getRunningTrackCameraCapabilities?.()?.torchFeature?.();
    if (fiturSenter?.isSupported?.()) {
        await fiturSenter.apply(Boolean(aktif));
        return Boolean(fiturSenter.value?.() ?? aktif);
    }

    await instance.applyVideoConstraints({ advanced: [{ torch: Boolean(aktif) }] });
    return Boolean(aktif);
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
