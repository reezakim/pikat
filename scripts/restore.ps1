# Memulihkan cadangan ke database BARU (pikat_restore), tidak menimpa database utama.
# Dengan -Storage, foto dipulihkan ke storage/app proyek ini, hanya bila masih kosong.
# Contoh: .\scripts\restore.ps1 backups\pikat-20261201-150000.dump -Storage backups\pikat-20261201-150000-storage.tar.gz
# Proyek mengikuti COMPOSE_PROJECT_NAME dan COMPOSE_FILE, dari environment atau .env.
param([Parameter(Mandatory)][string]$File, [string]$Storage)
$ErrorActionPreference = 'Stop'
if (-not (Test-Path $File)) { throw "Berkas tidak ditemukan: $File" }
if ($Storage -and -not (Test-Path $Storage)) { throw "Berkas tidak ditemukan: $Storage" }
$File = (Resolve-Path $File).Path
if ($Storage) { $Storage = (Resolve-Path $Storage).Path }
Set-Location (Split-Path $PSScriptRoot)

docker compose cp $File db:/tmp/restore.dump
if ($LASTEXITCODE -ne 0) { throw 'Menyalin cadangan ke container gagal.' }

docker compose exec -T db sh -c 'createdb -U "$POSTGRES_USER" pikat_restore && pg_restore -U "$POSTGRES_USER" -d pikat_restore --no-owner --exit-on-error /tmp/restore.dump'
if ($LASTEXITCODE -ne 0) { throw 'Restore gagal. Jika pikat_restore sudah ada, periksa dulu isinya sebelum menghapusnya.' }

docker compose exec -T db sh -c 'rm -f /tmp/restore.dump; psql -U "$POSTGRES_USER" -d pikat_restore -c "select (select count(*) from assets) as aset, (select count(*) from borrowings) as transaksi, (select count(*) from users) as pengguna"'
Write-Host 'Restore selesai di database pikat_restore. Ubah DB_DATABASE di .env bila ingin memakainya.'

if ($Storage) {
    docker compose exec -T app sh -c 'test -z "$(find storage/app -type f ! -name .gitignore ! -path "*/livewire-tmp/*" | head -n 1)"'
    if ($LASTEXITCODE -ne 0) { throw 'Ditolak: storage/app sudah berisi berkas. Foto tidak dipulihkan.' }

    docker compose cp $Storage app:/tmp/restore-storage.tar.gz
    if ($LASTEXITCODE -ne 0) { throw 'Menyalin cadangan foto ke container gagal.' }

    docker compose exec -T app sh -c 'tar -xzf /tmp/restore-storage.tar.gz -C /var/www/html/storage && chown -R www-data:www-data /var/www/html/storage/app && rm -f /tmp/restore-storage.tar.gz'
    if ($LASTEXITCODE -ne 0) { throw 'Memulihkan foto gagal.' }
    Write-Host 'Foto dipulihkan ke storage/app.'
}
