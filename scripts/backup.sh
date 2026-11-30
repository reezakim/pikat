#!/bin/sh
# Cadangan database dan berkas unggahan (storage/app) PIKAT ke folder backups/.
# Jalankan di server Linux: sh scripts/backup.sh
# Proyek mengikuti COMPOSE_PROJECT_NAME dan COMPOSE_FILE, dari environment atau .env.
set -eu
umask 077
cd "$(dirname "$0")/.."
mkdir -p backups
stamp="$(date +%Y%m%d-%H%M%S)"
# Nama proyek ikut di nama berkas, supaya cadangan demo dan production tidak tertukar.
project="$(docker compose config | sed -n 's/^name: //p' | head -n 1)"
[ -n "$project" ] || { echo "Nama proyek Docker Compose tidak terbaca." >&2; exit 1; }
file="backups/$project-$stamp.dump"
files="backups/$project-$stamp-storage.tar.gz"

# Ditulis ke berkas sementara dulu supaya hasil yang gagal tidak terlihat seperti cadangan sah.
trap 'rm -f "$file.tmp" "$files.tmp"' EXIT
docker compose exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc --no-owner --no-privileges' > "$file.tmp"
docker compose exec -T db pg_restore --list < "$file.tmp" > /dev/null

# livewire-tmp hanya unggahan sementara yang belum diolah, jadi tidak dicadangkan.
docker compose exec -T app tar -czf - --exclude=app/private/livewire-tmp -C /var/www/html/storage app > "$files.tmp"
tar -tzf "$files.tmp" > /dev/null

mv "$file.tmp" "$file"
mv "$files.tmp" "$files"
echo "Cadangan tersimpan: $file"
echo "Cadangan tersimpan: $files"
