# Cadangan database dan berkas unggahan (storage/app) PIKAT ke folder backups\. Jalankan dari root repo: .\scripts\backup.ps1
$ErrorActionPreference = 'Stop'
$folder = Join-Path (Split-Path $PSScriptRoot) 'backups'
New-Item -ItemType Directory -Force $folder | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
Set-Location (Split-Path $PSScriptRoot)
# Nama proyek ikut di nama berkas, supaya cadangan demo dan production tidak tertukar.
$project = ((docker compose config) | Select-String '^name: (.+)$').Matches[0].Groups[1].Value
if (-not $project) { throw 'Nama proyek Docker Compose tidak terbaca.' }
$name = "$project-$stamp.dump"
$storageName = "$project-$stamp-storage.tar.gz"

docker compose exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc -f /tmp/pikat.dump'
if ($LASTEXITCODE -ne 0) { throw 'pg_dump gagal. Pastikan layanan db berjalan.' }

docker compose cp db:/tmp/pikat.dump (Join-Path $folder $name)
if ($LASTEXITCODE -ne 0) { throw 'Menyalin hasil cadangan gagal.' }

docker compose exec -T db rm -f /tmp/pikat.dump
Write-Host "Cadangan tersimpan: backups\$name"

# Lewat berkas di container, karena pengalihan PowerShell merusak data biner.
docker compose exec -T app tar -czf /tmp/pikat-storage.tar.gz --exclude=app/private/livewire-tmp -C /var/www/html/storage app
if ($LASTEXITCODE -ne 0) { throw 'Mencadangkan storage/app gagal. Pastikan layanan app berjalan.' }

docker compose cp app:/tmp/pikat-storage.tar.gz (Join-Path $folder $storageName)
if ($LASTEXITCODE -ne 0) { throw 'Menyalin cadangan storage/app gagal.' }

docker compose exec -T app rm -f /tmp/pikat-storage.tar.gz
Write-Host "Cadangan tersimpan: backups\$storageName"
