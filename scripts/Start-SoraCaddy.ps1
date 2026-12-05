[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$caddyfile = Join-Path $projectRoot 'deployment/Caddyfile.example'
$caddyCommand = Get-Command caddy -CommandType Application -ErrorAction SilentlyContinue

if (-not $caddyCommand) {
    throw 'Caddy is not on PATH. Install the official Windows Caddy binary and reopen PowerShell.'
}
if (-not (Test-Path -LiteralPath $caddyfile -PathType Leaf)) {
    throw "Caddyfile '$caddyfile' was not found."
}

& $caddyCommand.Source validate --config $caddyfile --adapter caddyfile
if ($LASTEXITCODE -ne 0) {
    throw 'Caddy configuration validation failed.'
}

Write-Output 'Starting Caddy HTTPS at https://sora.home.arpa on port 443. Press Ctrl+C to stop.'
& $caddyCommand.Source run --config $caddyfile --adapter caddyfile
exit $LASTEXITCODE
