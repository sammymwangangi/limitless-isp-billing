#Requires -RunAsAdministrator
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$ruleName = 'Limitless-Lab-Portal-TCP'
$settings = @{
    Enabled = 'True'; Direction = 'Inbound'; Action = 'Allow'; Profile = 'Any'
    Protocol = 'TCP'; LocalPort = 8080; LocalAddress = '192.168.88.254'
    RemoteAddress = '192.168.90.0/24'
}
if (Get-NetFirewallRule -Name $ruleName -ErrorAction SilentlyContinue) {
    Set-NetFirewallRule -Name $ruleName @settings | Out-Null
} else {
    New-NetFirewallRule -Name $ruleName -DisplayName 'Limitless lab subscriber portal' @settings | Out-Null
}
Write-Output 'Portal TCP 8080 allowed only from the test Wi-Fi subnet.'
