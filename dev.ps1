param([switch]$StopDatabase)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$env:Path = "$PSScriptRoot\.local\php;$PSScriptRoot\.local\pgsql\bin;$env:Path"

if ($StopDatabase) {
    pg_ctl -D .local/data stop -m fast
    return
}

pg_ctl -D .local/data status
if ($LASTEXITCODE -ne 0) {
    pg_ctl -D .local/data -l .local/postgres.log -o "-h 127.0.0.1 -p 55432" start
    if ($LASTEXITCODE -ne 0) { throw 'PostgreSQL failed to start. Check .local/postgres.log.' }
}
php artisan serve --host=127.0.0.1 --port=8000
