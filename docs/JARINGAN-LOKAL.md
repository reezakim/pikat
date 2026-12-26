# Jaringan lokal tanpa HTTPS

Panduan untuk membuka PIKAT production lewat `http://IP_SERVER:8081` di jaringan sekolah, tanpa Cloudflare Tunnel dan tanpa sertifikat. Production mewajibkan tunnel dan HTTPS. Ini satu-satunya pengecualian, dan hanya diaktifkan lewat `.env`. `bin/siapkan-env production` selalu menulis mode tunnel, jadi ubah `.env` hasilnya dengan langkah di bawah.

## Risiko yang diterima

- **Kata sandi dan cookie sesi terkirim tanpa enkripsi.** Siapa pun yang bisa menyadap jaringan yang sama, misalnya lewat Wi-Fi bersama, dapat membacanya dan masuk sebagai pengguna itu, termasuk sebagai Admin.
- Isi halaman, termasuk nama, kelas, NIS, dan foto siswa, juga terbaca dan bisa diubah di perjalanan.
- Browser menampilkan "Tidak aman". Itu benar, bukan gangguan.

Pakai hanya di jaringan yang dikelola sekolah. Jangan membuka port ini ke internet atau meneruskannya di router. Jangan memakai kata sandi yang sama dengan layanan lain.

## Mengaktifkan

Semua perintah dijalankan dari direktori production. Cadangkan dulu: `sh scripts/backup.sh` dan `cp -p .env .env.sebelum-lan`. Salinan itu memuat rahasia, jadi simpan di luar folder proyek atau hapus setelah selesai.

Ubah baris berikut di `.env`, dengan IP server yang sebenarnya:

| Variabel | Nilai | Alasan |
|---|---|---|
| `APP_URL` | `http://IP_SERVER:8081` | Alamat yang dibuka pengguna. Bila ada dua baris `APP_URL`, sisakan satu |
| `SESSION_SECURE_COOKIE` | `false` | Cookie berlabel secure tidak dikirim lewat http, jadi login gagal |
| `APP_PORT` | `IP_SERVER:8081` | Bawaannya hanya dari server itu sendiri. Memakai IP membatasi ke jaringan itu saja |
| `TRUSTED_PROXIES` | kosong | Tidak ada proxy. Bila dibiarkan, alamat IP bisa dipalsukan untuk melewati batas percobaan login |
| `COMPOSE_FILE` | `docker-compose.prod.yml` | Tanpa layanan tunnel |

`APP_ENV`, `APP_DEBUG`, `APP_KEY`, dan `DB_PASSWORD` tidak diubah.

Lalu terapkan. Hak baca diatur ulang karena penyunting bisa membuat berkas baru yang tidak terbaca container:

```bash
sudo chgrp 33 .env && chmod 640 .env
docker compose config | head -n 1
docker compose up -d --force-recreate --remove-orphans --wait
```

Baris kedua harus menampilkan `name: pikat-prod`. `--remove-orphans` menghentikan container tunnel dari proyek ini.

Saat menyala, `pikat:periksa-env` mencetak peringatan "tanpa https di production (mode jaringan lokal ...)" di `docker compose logs app`. Itu wajar di mode ini. Bila container malah berhenti dengan "APP_ENV=production butuh APP_URL https", `SESSION_SECURE_COOKIE=false` belum terpasang.

### Notifikasi real time

Opsional. Setelah lima baris di atas benar, jalankan `bin/siapkan-env realtime`, lalu `docker compose up -d --build --wait`. Skrip memakai IP di `APP_PORT` dan membuka port `8090` untuk WebSocket, jadi port itu juga harus bisa dijangkau dari komputer siswa. Sinyalnya kosong, tanpa nama atau barang. Lihat [RUNBOOK.md](RUNBOOK.md#notifikasi-real-time).

### Notifikasi HP

**Tidak bisa menyala di mode ini.** Browser HP hanya mengizinkannya di alamat HTTPS, dan tidak ada pengaturan PIKAT yang bisa melewatinya. Saklar di menu pengguna akan menjelaskan hal yang sama. Biarkan `PIKAT_PUSH=false`. Lonceng, suara, dan real time tetap berjalan. Setelah kembali ke HTTPS, ikuti [RUNBOOK.md](RUNBOOK.md#notifikasi-hp).

## Memeriksa

1. Dari komputer lain di jaringan, buka `http://IP_SERVER:8081/up`.
2. Masuk sebagai siswa di `/siswa` dan sebagai petugas di `/admin`.
3. Pastikan alamat itu tidak bisa dibuka dari luar jaringan sekolah.

| Gejala | Periksa |
|---|---|
| Kembali ke halaman masuk, atau pesan halaman kedaluwarsa (419) | `SESSION_SECURE_COOKIE=false`, container sudah dibuat ulang, cookie lama di browser dihapus |
| Browser berpindah sendiri ke https | Nama domain pernah dibuka lewat https dan diingat browser. Pakai alamat IP |
| Galat 500 setelah menyunting `.env` | Jalankan ulang `chgrp` dan `chmod` di atas |
| Tidak bisa dibuka dari komputer lain | `APP_PORT`, dan `docker compose ps` |

Port yang dibuka Docker **melewati aturan ufw**. IP server sebaiknya tetap (reservasi DHCP), karena `APP_PORT` dan `APP_URL` memakainya.

## Kapan beralih ke HTTPS

Beralih bila salah satu terjadi:
- PIKAT dibuka dari luar jaringan sekolah.
- Jaringannya dipakai bersama tamu atau Wi-Fi tanpa kata sandi.
- Akun siswa dipakai rutin dalam jumlah besar, atau data yang disimpan bertambah sensitif.
- Ada dugaan akun dipakai orang lain.
- Domain atau sertifikat sudah tersedia.
- Pengguna membutuhkan notifikasi di HP.

## Kembali ke HTTPS

1. Jalankan `bin/siapkan-env production` (domain dan token tunnel), atau kembalikan kelima variabel ke nilai di `.env.production.example` dengan `APP_URL` https yang sebenarnya. Bila real time menyala, kosongkan `PIKAT_REALTIME_PORT` dan `REVERB_PORT_HOST`, lalu jalankan lagi `bin/siapkan-env realtime`.
2. Jalankan lagi perintah terapkan di atas, lalu pastikan halaman masuk memakai `https://` dan tidak bisa dipakai masuk lewat http.
3. Hapus semua sesi dan "ingat saya", karena cookie lama pernah terkirim tanpa enkripsi. Semua pengguna harus masuk lagi:

   ```bash
   docker compose exec -u www-data app php artisan tinker --execute="DB::table('sessions')->delete(); DB::table('users')->update(['remember_token' => null]);"
   ```
4. Minta semua pengguna mengganti kata sandi, mulai dari Admin dan Toolman.
