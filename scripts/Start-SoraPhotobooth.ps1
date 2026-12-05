[CmdletBinding()]
param(
    [ValidateRange(1, 65535)]
    [int]$Port = 8000,
    [switch]$Lan,
    [switch]$RebuildAssets,
    [switch]$CheckOnly
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'Deployment.Common.ps1')

$projectRoot = Get-SoraProjectRoot
Set-Location -LiteralPath $projectRoot

foreach ($commandName in @('php', 'composer')) {
    if (-not (Get-Command $commandName -ErrorAction SilentlyContinue)) {
        throw "Required command '$commandName' is not on PATH."
    }
}

$phpOutput = @(& php -v)
if ($LASTEXITCODE -ne 0 -or $phpOutput.Count -eq 0) {
    throw 'Could not run the PHP CLI on PATH.'
}
$phpBanner = $phpOutput[0]
$phpVersion = if ($phpBanner -match '^PHP ([0-9]+\.[0-9]+)') { $Matches[1] } else { '' }
if ($phpVersion -ne '8.3') {
    throw "PHP 8.3 is required; found '$phpVersion'."
}

$requiredExtensions = @('ctype', 'curl', 'dom', 'fileinfo', 'filter', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'xml', 'gd')
$loadedExtensions = @(& php -m | ForEach-Object { $_.Trim().ToLowerInvariant() })
$missingExtensions = @($requiredExtensions | Where-Object { $loadedExtensions -notcontains $_ })
if ($missingExtensions.Count -gt 0) {
    throw "Enable these PHP extensions in the active PHP installation: $($missingExtensions -join ', ')."
}

if (-not (Test-Path -LiteralPath (Join-Path $projectRoot 'vendor/autoload.php'))) {
    throw 'Composer dependencies are missing. Run composer install first.'
}
if (-not (Test-Path -LiteralPath (Join-Path $projectRoot '.env'))) {
    throw 'The .env file is missing. Copy .env.example to .env and configure it first.'
}
if ([string]::IsNullOrWhiteSpace((Get-SoraEnvValue -Name 'APP_KEY'))) {
    throw 'APP_KEY is empty. Run php artisan key:generate first.'
}
if ((Get-SoraEnvValue -Name 'DB_CONNECTION' -DefaultValue 'sqlite') -ne 'sqlite') {
    throw 'Sora Photobooth local deployment requires DB_CONNECTION=sqlite.'
}
if (-not $Lan -and $Port -lt 1) {
    throw 'The server port must be between 1 and 65535.'
}
if ($Lan) {
    if ($Port -ne 8000) {
        throw 'Caddy is configured to proxy to Laravel port 8000; use the default -Port value.'
    }

    if ((Get-SoraEnvValue -Name 'APP_DEBUG' -DefaultValue 'false').ToLowerInvariant() -ne 'false') {
        throw 'APP_DEBUG must be false before enabling LAN access.'
    }

    $appUrl = Get-SoraEnvValue -Name 'APP_URL' -DefaultValue 'http://localhost'
    if ($appUrl -notmatch '^https://sora\.home\.arpa(?::443)?/?$') {
        throw 'Set APP_URL=https://sora.home.arpa before using -Lan.'
    }

    if ((Get-SoraEnvValue -Name 'SESSION_SECURE_COOKIE' -DefaultValue 'false').ToLowerInvariant() -ne 'true') {
        throw 'SESSION_SECURE_COOKIE must be true before enabling LAN access.'
    }
}

$runtimePaths = Get-SoraRuntimePaths
if (-not (Test-Path -LiteralPath $runtimePaths.DatabasePath -PathType Leaf)) {
    throw "SQLite database '$($runtimePaths.DatabasePath)' does not exist. Create it only if this is a fresh installation."
}
if (-not (Test-Path -LiteralPath $runtimePaths.StoragePath -PathType Container)) {
    New-Item -ItemType Directory -Path $runtimePaths.StoragePath -Force | Out-Null
}
$storageProbe = Join-Path $runtimePaths.StoragePath ('.write-check-' + [guid]::NewGuid().ToString('N'))
try {
    [System.IO.File]::WriteAllText($storageProbe, 'ok')
} finally {
    if (Test-Path -LiteralPath $storageProbe) {
        Remove-Item -LiteralPath $storageProbe -Force
    }
}

& php artisan config:clear --no-ansi
if ($LASTEXITCODE -ne 0) {
    throw 'Could not clear cached Laravel configuration.'
}
$migrationStatus = @(& php artisan migrate:status --no-ansi 2>&1)
if ($LASTEXITCODE -ne 0) {
    throw "Could not verify SQLite migrations:`n$($migrationStatus -join "`n")"
}
if (($migrationStatus -join "`n") -match '\bPending\b') {
    throw "Database migrations are pending. Review them and run 'php artisan migrate --force' before startup."
}

$manifest = Join-Path $projectRoot 'public/build/manifest.json'
if ($RebuildAssets -or -not (Test-Path -LiteralPath $manifest -PathType Leaf)) {
    if (-not (Get-Command 'npm.cmd' -ErrorAction SilentlyContinue)) {
        throw 'npm.cmd is required to build frontend assets.'
    }
    if (-not (Test-Path -LiteralPath (Join-Path $projectRoot 'node_modules'))) {
        throw 'Node dependencies are missing. Run npm.cmd ci first.'
    }

    & npm.cmd run build
    if ($LASTEXITCODE -ne 0) {
        throw 'Vite asset build failed.'
    }
}

if ($CheckOnly) {
    Write-Output 'Startup checks passed. No server was started and no migrations were run.'
    return
}

$serverHost = '127.0.0.1'
Write-Output "Starting the Laravel backend at http://$serverHost`:$Port (Ctrl+C to stop)."
if ($Lan) {
    Write-Output 'LAN clients must connect through Caddy at https://sora.home.arpa; the HTTP backend is loopback-only.'
}
Write-Output 'Do not expose the built-in Laravel server directly to a network or the internet.'
& php artisan serve --host=$serverHost --port=$Port
exit $LASTEXITCODE
