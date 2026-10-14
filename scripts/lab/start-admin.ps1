[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$listener = Get-NetTCPConnection -State Listen -LocalPort 80 -ErrorAction SilentlyContinue
if ($listener) {
    $response = Invoke-WebRequest 'http://127.0.0.1/admin/login' -Headers @{ Host = 'miricho.limitless-isp-billing.test' } -UseBasicParsing -TimeoutSec 10
    if ($response.Content -notmatch 'Miricho') { throw 'Port 80 is occupied by an unexpected application.' }
    Write-Output 'Admin site is already running.'
    return
}
$process = Start-Process (Get-Command php.exe).Source -ArgumentList @('artisan', 'serve', '--host=127.0.0.1', '--port=80', '--no-reload') -WorkingDirectory $projectDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDirectory 'admin-stdout.log') -RedirectStandardError (Join-Path $privateDirectory 'admin-stderr.log')
Set-Content (Join-Path $privateDirectory 'admin.pid') $process.Id
Write-Output 'Admin site started.'
