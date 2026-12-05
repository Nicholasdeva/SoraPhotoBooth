#Requires -RunAsAdministrator
[CmdletBinding(SupportsShouldProcess = $true)]
param()

$ErrorActionPreference = 'Stop'
$ruleName = 'SoraPhotobooth-HTTPS-PrivateLAN'
$displayName = 'Sora Photobooth HTTPS (Private LAN)'

$existingRule = Get-NetFirewallRule -Name $ruleName -ErrorAction SilentlyContinue
if ($existingRule) {
    $existingRule | Remove-NetFirewallRule -WhatIf:$WhatIfPreference
}

New-NetFirewallRule `
    -Name $ruleName `
    -DisplayName $displayName `
    -Direction Inbound `
    -Action Allow `
    -Protocol TCP `
    -LocalPort 443 `
    -Profile Private `
    -RemoteAddress LocalSubnet `
    -EdgeTraversalPolicy Block `
    -WhatIf:$WhatIfPreference | Out-Null

if (-not $WhatIfPreference) {
    Write-Output 'Allowed TCP 443 from the local subnet on the Private profile only.'
    Write-Output 'No inbound rule was added for HTTP port 80 or Laravel port 8000.'
}
