[CmdletBinding()]
param()
$ErrorActionPreference = 'Stop'
$projectDirectory = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$privateDirectory = Join-Path $projectDirectory 'storage\app\private\radius-lab'
$script = Join-Path $PSScriptRoot 'reconcile-payments.php'
$existing = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" | Where-Object { $_.CommandLine -like "*$script*--watch*" }
if ($existing) { Write-Output 'Sandbox payment reconciliation is already running.'; return }
$process = Start-Process (Get-Command php.exe).Source -ArgumentList @(('"' + $script + '"'), '--watch') -WorkingDirectory $projectDirectory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $privateDirectory 'reconciliation-stdout.log') -RedirectStandardError (Join-Path $privateDirectory 'reconciliation-stderr.log')
Set-Content (Join-Path $privateDirectory 'reconciliation.pid') $process.Id
Write-Output 'Sandbox payment reconciliation started.'
