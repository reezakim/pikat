// Animasi diagram alur peminjaman (resources/views/filament/partials/tur-alur.blade.php), dipakai bersama sambutan tur
// demo (pikat-tur.js) dan sambutan pengenalan siswa (pikat-pengenalan.js). Kartu barang bergerak melewati simpul.
// prefers-reduced-motion: diagram diam, semua simpul tampil tanpa kartu bergerak.
import { gsap } from 'gsap';

/**
 * @param {HTMLElement} alur  elemen [data-tur-alur]
 * @param {HTMLElement|null} kendali  tombol Putar ulang dan Lewati animasi, disembunyikan saat animasi dikurangi
 */
export const pasangAlur = (alur, kendali) => {
    let media = null;
    let garis = null;

    /** Satu timeline: kartu barang bergerak melewati semua simpul (sekitar 1 detik per simpul). */
    const bangun = (tegak) => {
        const simpul = Array.from(alur.querySelectorAll('[data-tur-simpul]'));
        const nomor = simpul.map((el) => el.querySelector('.pikat-alur-nomor'));
        const kartu = alur.querySelector('[data-tur-kartu]');
        const teksKartu = alur.querySelector('[data-tur-kartu-teks]');
        const teksAwal = teksKartu.textContent;

        const posisi = (el) => {
            const wadah = alur.getBoundingClientRect();
            const kotakSimpul = el.getBoundingClientRect();

            return tegak
                ? { x: 0, y: kotakSimpul.top - wadah.top + (kotakSimpul.height - kartu.offsetHeight) / 2 }
                : { x: kotakSimpul.left - wadah.left + (kotakSimpul.width - kartu.offsetWidth) / 2, y: 0 };
        };

        const tl = gsap.timeline({ defaults: { ease: 'power2.inOut' } });

        tl.call(() => {
            simpul.forEach((el) => el.classList.remove('is-lewat'));
            teksKartu.textContent = teksAwal;
        });
        tl.set(kartu, { x: () => posisi(simpul[0]).x, y: () => posisi(simpul[0]).y });
        tl.fromTo(kartu, { autoAlpha: 0, scale: 0.9 }, { autoAlpha: 1, scale: 1, duration: 0.4, ease: 'power2.out' });

        simpul.forEach((el, i) => {
            if (i > 0) {
                tl.to(kartu, { x: () => posisi(el).x, y: () => posisi(el).y, duration: 0.55 }, '+=0.15');
            }

            // Simpul tindak lanjut Kaprog hanya ada di diagram tur demo.
            if (el.dataset.turFakta === 'pesan-dikirim') {
                tl.call(() => {
                    teksKartu.textContent = 'Bila rusak';
                }, null, '<');
            }

            tl.call(() => el.classList.add('is-lewat'));
            tl.fromTo(nomor[i], { scale: 1 }, { scale: 1.2, duration: 0.18, yoyo: true, repeat: 1, ease: 'power1.out' });
        });

        tl.to({}, { duration: 0.6 });

        return tl;
    };

    const ukurUlang = () => {
        if (garis !== null) {
            const kemajuan = garis.progress();
            garis.invalidate().progress(kemajuan);
        }
    };

    return {
        mulai() {
            media = gsap.matchMedia();
            media.add(
                // Callback hanya berjalan bila salah satu kondisi cocok, jadi lebar dan sempit sama-sama didaftarkan.
                {
                    lebar: '(min-width: 640px)',
                    sempit: '(max-width: 639.98px)',
                    kurang: '(prefers-reduced-motion: reduce)',
                },
                (konteks) => {
                    const { lebar, kurang } = konteks.conditions;

                    alur.classList.toggle('is-diam', kurang);

                    if (kendali) {
                        kendali.hidden = kurang;
                    }

                    if (kurang) {
                        alur.querySelectorAll('[data-tur-simpul]').forEach((el) => el.classList.add('is-lewat'));
                        garis = null;

                        return;
                    }

                    garis = bangun(!lebar);

                    return () => {
                        garis = null;
                    };
                },
            );
            window.addEventListener('resize', ukurUlang);
        },
        hentikan() {
            media?.revert();
            media = null;
            garis = null;
            window.removeEventListener('resize', ukurUlang);
        },
        ulang() {
            garis?.restart();
        },
        lewati() {
            garis?.progress(1);
        },
    };
};
