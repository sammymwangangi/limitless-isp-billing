[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$labDirectory = Join-Path $PSScriptRoot '..\..\storage\app\private\radius-lab'
$pidPath = Join-Path $labDirectory 'wsl-keepalive.pid'
$running = $false
if (Test-Path -LiteralPath $pidPath) {
    $keeperId = 0
    if ([int]::TryParse((Get-Content -LiteralPath $pidPath -Raw).Trim(), [ref]$keeperId)) {
        $keeper = Get-CimInstance Win32_Process -Filter "ProcessId = $keeperId" -ErrorAction SilentlyContinue
        $running = $keeper -and $keeper.Name -eq 'wsl.exe' -and $keeper.CommandLine -match 'Ubuntu-26\.04.*sleep.*infinity'
    }
}
if (-not $running) {
    # A systemd service alone does not keep a WSL distribution running.
    $keeper = Start-Process wsl.exe -ArgumentList @('-d', 'Ubuntu-26.04', '--exec', 'sleep', 'infinity') -WindowStyle Hidden -PassThru
    Set-Content -LiteralPath $pidPath -Value $keeper.Id -Encoding ascii
}
wsl -d Ubuntu-26.04 -u root -- systemctl start freeradius
if ($LASTEXITCODE -ne 0) { throw 'FreeRADIUS failed to start.' }
wsl -d Ubuntu-26.04 -u root -- systemctl is-active freeradius
if ($LASTEXITCODE -ne 0) { throw 'FreeRADIUS is not active.' }
Write-Output 'FreeRADIUS is running in Ubuntu. Run this script again after restarting Windows.'
