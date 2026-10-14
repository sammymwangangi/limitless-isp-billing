[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$checks = [ordered]@{}
$checks.mysql = (Get-Service MySQL80).Status -eq 'Running'
$radiusState = wsl -d Ubuntu-26.04 -u root -- systemctl is-active freeradius
$checks.radius = $LASTEXITCODE -eq 0 -and ($radiusState -join '').Trim() -eq 'active'
foreach ($page in @(
    @{ Name = 'admin'; Url = 'http://127.0.0.1/admin/login'; HostName = 'miricho.limitless-isp-billing.test' },
    @{ Name = 'portal'; Url = 'http://192.168.88.254:8080/portal'; HostName = 'miricho.limitless-isp-billing.test:8080' }
)) {
    try {
        $response = Invoke-WebRequest $page.Url -Headers @{ Host = $page.HostName } -UseBasicParsing -TimeoutSec 10
        $checks[$page.Name] = $response.StatusCode -eq 200 -and $response.Content -match 'Miricho'
    } catch { $checks[$page.Name] = $false }
}
try {
    $runtime = Get-Content (Join-Path $privateDirectory 'payment-runtime.json') -Raw | ConvertFrom-Json
    $response = Invoke-RestMethod ($runtime.tunnel_url + '/health') -TimeoutSec 15
    $checks.callback = $response.service -eq 'limitless-sandbox-callback' -and $response.status -eq 'ready'
    # An empty POST is rejected before any transaction lookup or mutation.
    try {
        $null = Invoke-WebRequest $runtime.callback_url -Method Post -ContentType 'application/json' -Body '{}' -UseBasicParsing -TimeoutSec 15
        $checks.callback = $false
    } catch {
        $checks.callback = $checks.callback -and $null -ne $_.Exception.Response -and [int]$_.Exception.Response.StatusCode -eq 400
    }
} catch { $checks.callback = $false }
$checks.queue = $false
try {
    $output = & php (Join-Path $PSScriptRoot 'probe-payment-queue.php')
    $probe = $output | ConvertFrom-Json
    for ($attempt = 0; $attempt -lt 10; $attempt++) {
        $resultPath = Join-Path $privateDirectory 'queue-probe-result.json'
        if (Test-Path $resultPath) {
            $result = Get-Content $resultPath -Raw | ConvertFrom-Json
            if ($result.probe -eq $probe.queued_probe -and $result.tenant -eq 'miricho') { $checks.queue = $true; break }
        }
        Start-Sleep -Seconds 1
    }
} catch { $checks.queue = $false }
$report = @{ checked_at = (Get-Date -Format o); checks = $checks }
$checks.reconciliation = $false
try {
    $heartbeat = Get-Content (Join-Path $privateDirectory 'reconciliation-health.json') -Raw | ConvertFrom-Json
    $age = ((Get-Date) - [datetime]$heartbeat.checked_at).TotalSeconds
    $process = Get-CimInstance Win32_Process -Filter "ProcessId = $($heartbeat.pid)"
    $checks.reconciliation = $heartbeat.exit_code -eq 0 -and $age -ge 0 -and $age -lt 180 -and $process.CommandLine -like '*reconcile-payments.php*--watch*'
} catch { $checks.reconciliation = $false }
$report | ConvertTo-Json -Depth 4 | Set-Content (Join-Path $privateDirectory 'recovery-health.json')
$report | ConvertTo-Json -Depth 4 | Write-Output
if ($checks.Values -contains $false) { throw 'One or more lab health checks failed.' }
