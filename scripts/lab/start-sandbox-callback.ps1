[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$runtimePath = Join-Path $privateDirectory 'payment-runtime.json'
if (Test-Path (Join-Path $projectDirectory 'bootstrap\cache\config.php')) { throw 'Run php artisan config:clear before starting the lab.' }
$runtime = @{ callback_token = ([guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')) }
if (Test-Path $runtimePath) { $runtime = Get-Content $runtimePath -Raw | ConvertFrom-Json }
$runtime | ConvertTo-Json | Set-Content $runtimePath -Encoding ascii
$serverScript = Join-Path $PSScriptRoot 'callback-server.php'
$listener = Get-NetTCPConnection -State Listen -LocalPort 8090 -ErrorAction SilentlyContinue
if ($listener) {
    $existing = Get-CimInstance Win32_Process -Filter "ProcessId = $($listener[0].OwningProcess)"
    if ($existing.CommandLine -notlike "*$serverScript*") { throw 'Another process is using port 8090.' }
} else {
    $server = Start-Process (Get-Command php.exe).Source -ArgumentList @('-S', '127.0.0.1:8090', ('"' + $serverScript + '"')) -WorkingDirectory $projectDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDirectory 'callback-stdout.log') -RedirectStandardError (Join-Path $privateDirectory 'callback-stderr.log')
    Set-Content (Join-Path $privateDirectory 'callback.pid') $server.Id
}
$cloudflared = Join-Path $privateDirectory 'cloudflared.exe'
if (-not (Test-Path $cloudflared)) { throw 'Install the verified Cloudflare cloudflared executable in the private lab directory first.' }
$tunnelLog = Join-Path $privateDirectory 'callback-tunnel.log'
$existingTunnel = Get-CimInstance Win32_Process -Filter "Name = 'cloudflared.exe'" | Where-Object { $_.CommandLine -like '*127.0.0.1:8090*' }
if (-not $existingTunnel) {
    if (Test-Path $tunnelLog) { Clear-Content $tunnelLog }
    $tunnel = Start-Process $cloudflared -ArgumentList @('tunnel', '--no-autoupdate', '--url', 'http://127.0.0.1:8090', '--logfile', ('"' + $tunnelLog + '"')) -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDirectory 'tunnel-stdout.log') -RedirectStandardError (Join-Path $privateDirectory 'tunnel-stderr.log')
    Set-Content (Join-Path $privateDirectory 'callback-tunnel.pid') $tunnel.Id
}
$tunnelUrl = $null
for ($attempt = 0; $attempt -lt 30; $attempt++) {
    if (Test-Path $tunnelLog) {
        # Clear-Content and cloudflared startup can overlap for a moment. Do
        # not pass a null log value to Regex.Match while the new file is empty.
        $logText = Get-Content -LiteralPath $tunnelLog -Raw -ErrorAction SilentlyContinue
        if ($null -ne $logText) {
            $match = [regex]::Match($logText, 'https://[a-z0-9-]+\.trycloudflare\.com')
            if ($match.Success) { $tunnelUrl = $match.Value; break }
        }
    }
    Start-Sleep -Seconds 1
}
if (-not $tunnelUrl) { throw 'Tunnel URL was not issued. Check the private tunnel logs.' }
$settings = @{ callback_token = $runtime.callback_token; callback_url = ($tunnelUrl + '/sandbox/' + $runtime.callback_token + '/mpesa/callback'); tunnel_url = $tunnelUrl }
$settings | ConvertTo-Json | Set-Content $runtimePath -Encoding ascii
# New Quick Tunnel names can precede their DNS records. Check public DNS
# before the local Acrylic proxy, which caches NXDOMAIN for an hour.
$dnsReady = $false
for ($attempt = 0; $attempt -lt 12; $attempt++) {
    try {
        $records = Resolve-DnsName ([uri]$tunnelUrl).DnsSafeHost -Type A -Server 1.1.1.1 -DnsOnly -ErrorAction Stop
        if ($records | Where-Object { $_.IPAddress }) { $dnsReady = $true; break }
    } catch { }
    Start-Sleep -Seconds 5
}
if (-not $dnsReady) { throw 'Callback hostname is not in public DNS yet. Runtime saved; recovery can retry.' }
$response = Invoke-RestMethod ($tunnelUrl + '/health') -TimeoutSec 15
if ($response.service -ne 'limitless-sandbox-callback' -or $response.status -ne 'ready') {
    throw 'Callback tunnel is not serving the lab endpoint.'
}
Write-Output "Sandbox callback tunnel verified: $tunnelUrl (private callback path saved locally)."
