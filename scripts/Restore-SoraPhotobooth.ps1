[CmdletBinding(SupportsShouldProcess = $true, ConfirmImpact = 'High')]
param(
    [Parameter(Mandatory = $true)]
    [string]$BackupPath,
    [string]$BackupRoot = 'backups',
    [string]$DatabasePath,
    [string]$StoragePath
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'Deployment.Common.ps1')

$runtimePaths = Get-SoraRuntimePaths -DatabasePath $DatabasePath -StoragePath $StoragePath
$backupPath = Resolve-SoraLocalPath -Path $BackupPath
$backupDatabase = Join-Path $backupPath 'database.sqlite'
$backupStorage = Join-Path $backupPath 'storage/app/private'
$backupRootPath = Resolve-SoraLocalPath -Path $BackupRoot

if (-not (Test-Path -LiteralPath $backupDatabase -PathType Leaf)) {
    throw "Backup database '$backupDatabase' is missing."
}
if (-not (Test-Path -LiteralPath $backupStorage -PathType Container)) {
    throw "Backup private storage '$backupStorage' is missing."
}
Test-SoraSqliteDatabase -Path $backupDatabase

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss-fff'
$restorePoint = Join-Path $backupRootPath "pre-restore-$stamp"
$databaseDirectory = Split-Path -Parent $runtimePaths.DatabasePath
$storageParent = Split-Path -Parent $runtimePaths.StoragePath
$stagedDatabase = Join-Path $databaseDirectory ('.sora-restore-' + $stamp + '.sqlite')
$stagedStorage = Join-Path $storageParent ('.sora-private-restore-' + $stamp)
$rollbackStorage = Join-Path $storageParent ('.sora-private-before-restore-' + $stamp)
$failedStorage = Join-Path $restorePoint 'storage/app/failed-restore'
$storageMoved = $false

if (-not $PSCmdlet.ShouldProcess(
    $runtimePaths.DatabasePath,
    "Restore database and private storage from '$backupPath' (a pre-restore snapshot will be retained)"
)) {
    return
}

New-Item -ItemType Directory -Path $restorePoint -Force | Out-Null
try {
    if (Test-Path -LiteralPath $runtimePaths.DatabasePath -PathType Leaf) {
        New-SoraSqliteSnapshot `
            -SourcePath $runtimePaths.DatabasePath `
            -DestinationPath (Join-Path $restorePoint 'database.sqlite')
    }
    if (Test-Path -LiteralPath $runtimePaths.StoragePath -PathType Container) {
        $preRestoreStorage = Join-Path $restorePoint 'storage/app/private'
        New-Item -ItemType Directory -Path (Split-Path -Parent $preRestoreStorage) -Force | Out-Null
        Copy-Item -LiteralPath $runtimePaths.StoragePath -Destination $preRestoreStorage -Recurse -Force
    }

    New-Item -ItemType Directory -Path $databaseDirectory -Force | Out-Null
    Copy-Item -LiteralPath $backupDatabase -Destination $stagedDatabase
    Test-SoraSqliteDatabase -Path $stagedDatabase
    New-Item -ItemType Directory -Path $storageParent -Force | Out-Null
    Copy-Item -LiteralPath $backupStorage -Destination $stagedStorage -Recurse -Force

    if (Test-Path -LiteralPath $runtimePaths.StoragePath -PathType Container) {
        Move-Item -LiteralPath $runtimePaths.StoragePath -Destination $rollbackStorage
        $storageMoved = $true
    }
    Move-Item -LiteralPath $stagedStorage -Destination $runtimePaths.StoragePath

    if (Test-Path -LiteralPath $runtimePaths.DatabasePath -PathType Leaf) {
        $databaseReplacementBackup = Join-Path $restorePoint 'database.sqlite.before-replacement'
        [System.IO.File]::Replace($stagedDatabase, $runtimePaths.DatabasePath, $databaseReplacementBackup)
    } else {
        Move-Item -LiteralPath $stagedDatabase -Destination $runtimePaths.DatabasePath
    }

    $storageWasMoved = $storageMoved
    $storageMoved = $false
    if ($storageWasMoved -and (Test-Path -LiteralPath $rollbackStorage)) {
        try {
            Remove-Item -LiteralPath $rollbackStorage -Recurse -Force
        } catch {
            Write-Warning "Restore succeeded, but temporary storage '$rollbackStorage' could not be removed."
        }
    }
    Write-Output "Restore completed from: $backupPath"
    Write-Output "Pre-restore snapshot retained at: $restorePoint"
} catch {
    if ($storageMoved -and (Test-Path -LiteralPath $rollbackStorage -PathType Container)) {
        if (Test-Path -LiteralPath $runtimePaths.StoragePath) {
            New-Item -ItemType Directory -Path (Split-Path -Parent $failedStorage) -Force | Out-Null
            Move-Item -LiteralPath $runtimePaths.StoragePath -Destination $failedStorage
        }
        Move-Item -LiteralPath $rollbackStorage -Destination $runtimePaths.StoragePath
    }
    if (Test-Path -LiteralPath $stagedDatabase) {
        Remove-Item -LiteralPath $stagedDatabase -Force
    }
    if (Test-Path -LiteralPath $stagedStorage) {
        Remove-Item -LiteralPath $stagedStorage -Recurse -Force
    }
    throw
}
