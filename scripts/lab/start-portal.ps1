[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
if (Test-Path (Join-Path $projectDirectory 'bootstrap\cache\config.php')) {
    throw 'Run php artisan config:clear first so the isolated lab settings can take effect.'
}
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$routerScript = Join-Path $PSScriptRoot 'portal-server.php'
$phpPath = (Get-Command php.exe -ErrorAction Stop).Source
$listener = Get-NetTCPConnection -State Listen -LocalPort 8080 -ErrorAction SilentlyContinue
if ($listener) {
    $existing = Get-CimInstance Win32_Process -Filter "ProcessId = $($listener[0].OwningProcess)"
    if ($existing.CommandLine -notlike "*$routerScript*") { throw 'Port 8080 is already in use by another process.' }
    Write-Output 'The lab portal is already running on port 8080.'
    return
}

$overrides = @{
    APP_DEBUG = 'false'
    APP_URL = 'http://miricho.limitless-isp-billing.test:8080'
    HOTSPOT_TENANT = 'miricho'
    HOTSPOT_LOGIN_URL = 'http://192.168.90.1/login'
    HOTSPOT_STATUS_URL = 'http://192.168.90.1/status'
    SESSION_SECURE_COOKIE = 'false'
}
$original = @{}
try {
    foreach ($key in $overrides.Keys) {
        $original[$key] = [Environment]::GetEnvironmentVariable($key, 'Process')
        [Environment]::SetEnvironmentVariable($key, $overrides[$key], 'Process')
    }
    $process = Start-Process -FilePath $phpPath -ArgumentList @('-S', '192.168.88.254:8080', ('"' + $routerScript + '"')) -WorkingDirectory $projectDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDirectory 'portal-stdout.log') -RedirectStandardError (Join-Path $privateDirectory 'portal-stderr.log')
    Set-Content -LiteralPath (Join-Path $privateDirectory 'portal.pid') -Value $process.Id -Encoding ascii
} finally {
    foreach ($key in $original.Keys) {
        [Environment]::SetEnvironmentVariable($key, $original[$key], 'Process')
    }
}
Write-Output 'Lab portal started: http://miricho.limitless-isp-billing.test:8080/portal'
