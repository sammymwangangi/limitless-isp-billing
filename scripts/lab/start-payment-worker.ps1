[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$existing = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" | Where-Object { $_.CommandLine -like '*queue:work*--queue=limitless-sandbox*' }
if ($existing) { Write-Output 'Sandbox queue worker is already running.'; return }
$overrides = @{ QUEUE_CONNECTION = 'database'; DB_QUEUE_CONNECTION = 'mysql'; DB_QUEUE = 'limitless-sandbox'; APP_DEBUG = 'false' }
$original = @{}
try {
    foreach ($key in $overrides.Keys) {
        $original[$key] = [Environment]::GetEnvironmentVariable($key, 'Process')
        [Environment]::SetEnvironmentVariable($key, $overrides[$key], 'Process')
    }
    $process = Start-Process (Get-Command php.exe).Source -ArgumentList @('artisan', 'queue:work', 'database', '--queue=limitless-sandbox', '--sleep=1', '--tries=3', '--timeout=60') -WorkingDirectory $projectDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDirectory 'payment-worker-stdout.log') -RedirectStandardError (Join-Path $privateDirectory 'payment-worker-stderr.log')
    Set-Content (Join-Path $privateDirectory 'payment-worker.pid') $process.Id
} finally {
    foreach ($key in $original.Keys) { [Environment]::SetEnvironmentVariable($key, $original[$key], 'Process') }
}
Write-Output 'Sandbox database queue worker started.'
