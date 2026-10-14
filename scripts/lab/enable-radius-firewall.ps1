# Run in Administrator PowerShell. Permits only the MikroTik's RADIUS traffic.
#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    [string]$RouterAddress = '192.168.88.1',
    [string]$ServerAddress = '192.168.88.254'
)

$ErrorActionPreference = 'Stop'
$null = [System.Net.IPAddress]::Parse($RouterAddress)
$null = [System.Net.IPAddress]::Parse($ServerAddress)
$hostRule = 'Limitless-Lab-RADIUS-UDP'
$vmRule = 'Limitless-Lab-WSL-RADIUS-UDP'
$wslCreator = '{40E0AC32-46A5-438A-A0B2-2B479E8F2E90}'

if (Get-NetFirewallRule -Name $hostRule -ErrorAction SilentlyContinue) {
    Set-NetFirewallRule -Name $hostRule -Enabled True -Direction Inbound -Action Allow -Profile Any -Protocol UDP -LocalPort 1812,1813 -LocalAddress $ServerAddress -RemoteAddress $RouterAddress | Out-Null
} else {
    New-NetFirewallRule -Name $hostRule -DisplayName 'Limitless lab RADIUS from MikroTik' -Enabled True -Direction Inbound -Action Allow -Profile Any -Protocol UDP -LocalPort 1812,1813 -LocalAddress $ServerAddress -RemoteAddress $RouterAddress | Out-Null
}

if (Get-NetFirewallHyperVRule -Name $vmRule -ErrorAction SilentlyContinue) {
    Set-NetFirewallHyperVRule -Name $vmRule -Enabled True -Direction Inbound -Action Allow -Protocol UDP -LocalPorts 1812,1813 -LocalAddresses $ServerAddress -RemoteAddresses $RouterAddress | Out-Null
} else {
    New-NetFirewallHyperVRule -Name $vmRule -DisplayName 'Limitless lab RADIUS to Ubuntu WSL' -VMCreatorId $wslCreator -Enabled True -Direction Inbound -Action Allow -Protocol UDP -LocalPorts 1812,1813 -LocalAddresses $ServerAddress -RemoteAddresses $RouterAddress | Out-Null
}

Write-Output "RADIUS UDP 1812/1813 allowed from $RouterAddress to $ServerAddress (Windows and WSL)."
