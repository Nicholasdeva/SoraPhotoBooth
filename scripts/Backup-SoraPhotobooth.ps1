[CmdletBinding(SupportsShouldProcess = $true)]
param(
    [string]$BackupRoot = 'backups',
    [string]$DatabasePath,
    [string]$StoragePath
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'Deployment.Common.ps1')

$runtimePaths = Get-SoraRuntimePaths -DatabasePath $DatabasePath -StoragePath $StoragePath
$backupRootPath = Resolve-SoraLocalPath -Path $BackupRoot
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss-fff'
$backupPath = Join-Path $backupRootPath "sora-backup-$stamp"
$backupDatabase = Join-Path $backupPath 'database.sqlite'
$backupStorage = Join-Path $backupPath 'storage/app/private'

if (Test-Path -LiteralPath $backupPath) {
    throw "Refusing to overwrite existing backup '$backupPath'."
}
if (-not (Test-Path -LiteralPath $runtimePaths.StoragePath -PathType Container)) {
    throw "Local private storage '$($runtimePaths.StoragePath)' does not exist."
}
if (-not $PSCmdlet.ShouldProcess($backupPath, 'Create a new local database and storage backup')) {
    return
}

New-Item -ItemType Directory -Path (Split-Path -Parent $backupStorage) -Force | Out-Null
try {
    New-SoraSqliteSnapshot -SourcePath $runtimePaths.DatabasePath -DestinationPath $backupDatabase
    Copy-Item -LiteralPath $runtimePaths.StoragePath -Destination $backupStorage -Recurse -Force
    Write-Output "Backup created: $backupPath"
    Write-Output 'Contains a consistent SQLite snapshot and a copy of storage/app/private.'
} catch {
    if (Test-Path -LiteralPath $backupPath) {
        Remove-Item -LiteralPath $backupPath -Recurse -Force
    }
    throw
}
