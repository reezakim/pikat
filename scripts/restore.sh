#!/bin/sh
# Memulihkan cadangan ke proyek yang MASIH KOSONG. Menolak bila database atau storage/app sudah berisi.
#
#   sh scripts/restore.sh backups/pikat-prod-TANGGAL.dump backups/pikat-prod-TANGGAL-storage.tar.gz
#
# Proyek mengikuti COMPOSE_PROJECT_NAME dan COMPOSE_FILE, dari environment atau .env.
set -eu

if [ $# -lt 1 ] || [ $# -gt 2 ]; then
    echo "Pemakaian: sh scripts/restore.sh BERKAS.dump [BERKAS-storage.tar.gz]" >&2
    exit 2
fi

for path in "$@"; do
    [ -f "$path" ] || { echo "Berkas tidak ditemukan: $path" >&2; exit 2; }
done

# Jalur berkas dibuat mutlak sebelum pindah ke root proyek.
dump="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
files=""
[ $# -lt 2 ] || files="$(cd "$(dirname "$2")" && pwd)/$(basename "$2")"
cd "$(dirname "$0")/.."

project="$(docker compose config | sed -n 's/^name: //p' | head -n 1)"
[ -n "$project" ] || { echo "Nama proyek Docker Compose tidak terbaca." >&2; exit 1; }
echo "Proyek tujuan: $project"

[ -z "$files" ] || tar -tzf "$files" > /dev/null
docker compose up -d --wait db
docker compose exec -T db pg_restore --list < "$dump" > /dev/null

tables="$(docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "select count(*) from information_schema.tables where table_schema = current_schema()"')"
if [ "$tables" != "0" ]; then
    echo "Ditolak: database proyek $project sudah berisi $tables tabel. Tidak ada yang diubah." >&2
    exit 1
fi

# Container sementara memakai volume yang sama tanpa menjalankan aplikasi (migrasi belum boleh jalan).
if [ -n "$files" ]; then
    used="$(docker compose run --rm --no-deps -T --entrypoint sh app -c 'find storage/app -type f ! -name .gitignore ! -path "*/livewire-tmp/*" | wc -l')"
    if [ "$(echo "$used" | tr -d '[:space:]')" != "0" ]; then
        echo "Ditolak: storage/app proyek $project sudah berisi berkas. Tidak ada yang diubah." >&2
        exit 1
    fi
fi

docker compose exec -T db sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-privileges --exit-on-error --single-transaction' < "$dump"

if [ -n "$files" ]; then
    docker compose run --rm --no-deps -T --entrypoint sh app -c 'tar -xzf - -C /var/www/html/storage && chown -R www-data:www-data /var/www/html/storage/app' < "$files"
else
    echo "Peringatan: foto tidak dipulihkan, karena berkas storage tidak disebut." >&2
fi

docker compose exec -T db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "select (select count(*) from assets) as aset, (select count(*) from borrowings) as transaksi, (select count(*) from users) as pengguna"'
echo "Selesai. Nyalakan aplikasi: docker compose up -d --wait"
