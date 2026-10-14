[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$mutex = New-Object System.Threading.Mutex($false, 'Local\LimitlessLabRecovery')
if (-not $mutex.WaitOne(0)) { $mutex.Dispose(); exit 0 }
$transcribing = $false
try {
    Set-Location $projectDirectory
    Start-Transcript -Path (Join-Path $privateDirectory 'recovery.log') -Append | Out-Null
    $transcribing = $true
    # WSL belongs to this Windows user. Run the scheduled task at that user's login.
    $ready = $false
    for ($attempt = 0; $attempt -lt 12; $attempt++) {
        $address = Get-NetIPAddress -AddressFamily IPv4 -IPAddress '192.168.88.254' -ErrorAction SilentlyContinue
        $database = Get-Service MySQL80 -ErrorAction SilentlyContinue
        if ($address -and $database.Status -eq 'Running') { $ready = $true; break }
        Start-Sleep -Seconds 5
    }
    if (-not $ready) { throw 'Waiting for PC address 192.168.88.254 and MySQL80. Scheduled task will retry.' }
    & (Join-Path $PSScriptRoot 'start-radius.ps1')
    & (Join-Path $PSScriptRoot 'start-payment-worker.ps1')
    & (Join-Path $PSScriptRoot 'start-payment-reconciler.ps1')
    & (Join-Path $PSScriptRoot 'start-admin.ps1')
    & (Join-Path $PSScriptRoot 'start-portal.ps1')
    # Restore LAN services even when the internet tunnel is temporarily unavailable.
    & (Join-Path $PSScriptRoot 'start-sandbox-callback.ps1')
    & (Join-Path $PSScriptRoot 'check-lab.ps1')
    Write-Output 'Lab recovery completed.'
} catch {
    Write-Output ('Lab recovery incomplete: ' + $_.Exception.Message)
    exit 1
} finally {
    if ($transcribing) { Stop-Transcript | Out-Null }
    $mutex.ReleaseMutex()
    $mutex.Dispose()
}
