# PIKAT — Restore ke Server Linux

Panduan ini untuk server yang **belum pernah** menjalankan PIKAT. Ikuti urutannya: database dipulihkan dulu, baru aplikasi dinyalakan.

## Isi paket

| Berkas | Isi |
|---|---|
| `pikat.dump` | Database PostgreSQL 17 (format custom) |
| `pikat-TANGGAL-storage.tar.gz` | Foto profil, foto model, dan foto aset (`storage/app`). Tidak ada di paket 30 November 2026 |
| `pikat-source.tar.gz` | Kode aplikasi |
| `pikat.bundle` | Riwayat Git lengkap (opsional) |
| `SHA256SUMS` | Sidik berkas untuk memeriksa salinan |

`.env` sengaja tidak ikut. Kunci aplikasi dan kata sandi database dibuat baru di server. Kata sandi akun PIKAT **tetap sama**, karena hash-nya tersimpan di database.

`pikat.dump` berisi data akun dan hash kata sandi, dan berkas storage berisi foto siswa. Jangan taruh keduanya di tempat publik.

## 1. Siapkan server

Butuh RAM minimal sekitar 2 GB, ruang kosong sekitar 5 GB, dan internet (untuk mengunduh image).

Pasang Docker Engine beserta plugin Compose menurut distro server: https://docs.docker.com/engine/install/

```bash
docker --version
docker compose version
```

Bila muncul `permission denied`, awali perintah `docker` dengan `sudo`.

## 2. Kirim paket ke server

Di Windows (PowerShell), dari folder `backups`. Ganti nama berkas, `user`, dan `IP_SERVER`:

```powershell
scp .\pikat-backup-TANGGAL.tar.gz user@IP_SERVER:~/
```

Di server:

```bash
tar -xzf ~/pikat-backup-*.tar.gz -C ~
cd ~/pikat-backup-*/
sha256sum -c SHA256SUMS
```

Semua baris harus `OK`. Bila ada `FAILED`, kirim ulang paketnya.

## 3. Pasang kode

```bash
sudo mkdir -p /opt/pikat
sudo chown "$USER": /opt/pikat
tar -xzf pikat-source.tar.gz -C /opt/pikat
cp pikat.dump /opt/pikat/
cd /opt/pikat
```

Semua langkah berikutnya dijalankan dari `/opt/pikat`.

## 4. Buat .env

```bash
cp .env.example .env
sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env
sed -i "s|^APP_URL=.*|APP_URL=http://IP_SERVER:8080|" .env
sudo chgrp 33 .env
chmod 640 .env
```

Ganti `IP_SERVER` pada baris `APP_URL`. Grup 33 adalah `www-data` di dalam container. Tanpa dua perintah terakhir, aplikasi tidak bisa membaca `.env`.

Atur siapa yang bisa mengakses, lewat `APP_PORT` di `.env`:
- `APP_PORT=8080`: bisa diakses dari jaringan.
- `APP_PORT=127.0.0.1:8080`: hanya dari server itu sendiri.

Port yang dibuka Docker **melewati aturan ufw**. Jangan mengandalkan ufw untuk menutup port ini.

## 5. Pulihkan database

```bash
docker compose up -d --wait db
docker compose cp pikat.dump db:/tmp/pikat.dump
docker compose exec -T db sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-privileges --exit-on-error --single-transaction /tmp/pikat.dump'
docker compose exec -T db rm -f /tmp/pikat.dump
```

`pg_restore` yang berhasil tidak menampilkan apa-apa. Periksa isinya:

```bash
docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "select (select count(*) from assets) as aset, (select count(*) from borrowings) as transaksi, (select count(*) from users) as pengguna"'
```

Untuk cadangan 30 November 2026, hasilnya harus: aset **15**, transaksi **0**, pengguna **4**.

## 6. Nyalakan aplikasi

```bash
docker compose up -d --build
docker compose ps
curl -i http://localhost:8080/up
```

Build pertama bisa beberapa menit. Yang diharapkan: `db` dan `app` berstatus `healthy`, dan `curl` menjawab `200 OK`.

**Jangan** menjalankan `db:seed`. Datanya sudah dari cadangan.

### Pulihkan foto

Lewati bila paket tidak memuat berkas `-storage.tar.gz`. Jalankan setelah aplikasi menyala, ganti nama berkasnya. Pakai berkas yang tanggalnya sama dengan `pikat.dump`:

```bash
docker compose exec -T app tar -xzf - -C /var/www/html/storage < pikat-TANGGAL-storage.tar.gz
docker compose exec -T app chown -R www-data:www-data /var/www/html/storage/app
docker compose exec -T app sh -c 'ls storage/app/private/avatars storage/app/public/photos | wc -l'
```

Tanpa langkah ini, akun tetap normal tetapi foto profil dan foto barang tidak tampil.

## 7. Uji

1. Buka `http://IP_SERVER:8080`. Siswa masuk di `/siswa`, petugas di `/admin`.
2. Masuk sebagai `toolman`, buka menu Aset, pastikan ada 15 aset.
3. Coba satu pinjaman sampai selesai. Pinjaman ini tetap tercatat di riwayat, jadi isi tujuannya "uji pemulihan":
   1. Sebagai siswa, ajukan satu alat dari Katalog.
   2. Sebagai Toolman, buka Meja Toolman. Klik **Tinjau**, pilih unitnya, lalu **Setujui**.
   3. Klik **Serahkan**, lalu **Terima kembali**. Unitnya menjadi "Menunggu pemeriksaan" dan belum bisa dipinjam.
   4. Klik **Periksa**, isi hasilnya, lalu **Selesai periksa**. Unit yang layak kembali "Tersedia".

Bila kata sandi lupa, buat yang baru. Kata sandinya dicetak sekali di layar:

```bash
docker compose exec app php artisan tinker --execute='$p = Illuminate\Support\Str::password(16, symbols: false); App\Models\User::where("username", "toolman")->firstOrFail()->update(["password" => $p]); echo $p.PHP_EOL;'
```

Ganti `toolman` dengan `admin`, `kaprog`, atau `siswa` sesuai kebutuhan.

Untuk production (tanpa data demo, proyek `pikat-prod`), ikuti [PENGOPERASIAN.md bagian Production](PENGOPERASIAN.md#production). Di sana `sh scripts/restore.sh` menggantikan langkah 5 dan pemulihan foto, dan menolak proyek yang sudah berisi data.

## 8. Cadangan rutin

```bash
sh scripts/backup.sh
```

Otomatis tiap pukul 01.00, lewat `crontab -e`:

```
0 1 * * * cd /opt/pikat && sh scripts/backup.sh >> backups/backup.log 2>&1
```

Setiap cadangan terdiri dari dua berkas: `.dump` (database) dan `-storage.tar.gz` (foto). Simpan keduanya. Layanan `db` dan `app` harus menyala.

Salin folder `backups/` ke komputer lain secara berkala. Cadangan di server yang sama ikut hilang bila disknya rusak. Berkas lama tidak dihapus otomatis.

## Bila ada masalah

| Gejala | Tindakan |
|---|---|
| `isi DB_PASSWORD di .env` | `.env` belum dibuat atau kosong. Ulangi langkah 4. |
| `APP_KEY belum diisi di .env` | Ulangi baris `APP_KEY` di langkah 4, lalu `docker compose up -d`. |
| `port is already allocated` | Ganti `APP_PORT` di `.env`, lalu `docker compose up -d`. |
| `password authentication failed` | `DB_PASSWORD` diubah setelah database dibuat. Kembalikan nilai lamanya. |
| `relation ... already exists` saat restore | Aplikasi sudah dinyalakan sebelum restore. Lihat di bawah. |
| Halaman galat 500 | `docker compose logs --tail=50 app` dan `docker compose exec app tail -n 50 storage/logs/laravel.log` |

Mengulang dari awal. Perintah pertama **menghapus seluruh database dan foto PIKAT di server ini**, jadi jalankan hanya bila belum ada data yang perlu disimpan:

```bash
docker compose down -v
```

Lalu ulangi dari langkah 5.

## Sebelum dibuka ke internet

Paket ini berstatus demo. Belum disiapkan:
- HTTPS dan Cloudflare Tunnel. Kode sudah mendukung proxy tepercaya (`TRUSTED_PROXIES`, lihat [PENGOPERASIAN.md bagian Production](PENGOPERASIAN.md#production)), tetapi `.env` demo tidak mengaktifkannya. Tanpa HTTPS, kata sandi terkirim tanpa enkripsi.
- Pengerasan produksi. `APP_ENV=demo` membuat `pikat:demo-reset` bisa menghapus semua transaksi.
- Akun demo. Nonaktifkan akun yang tidak dipakai.

Untuk saat ini, pakai hanya di jaringan lokal yang dipercaya.
