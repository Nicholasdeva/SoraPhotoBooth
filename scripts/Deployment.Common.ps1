function Get-SoraProjectRoot {
    return (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
}

function Get-SoraEnvValue {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Name,
        [string]$DefaultValue = ''
    )

    $envFile = Join-Path (Get-SoraProjectRoot) '.env'
    if (-not (Test-Path -LiteralPath $envFile)) {
        return $DefaultValue
    }

    foreach ($line in Get-Content -LiteralPath $envFile) {
        if ($line -match ('^\s*' + [regex]::Escape($Name) + '\s*=\s*(.*)$')) {
            $value = $Matches[1].Trim()
            if ($value.Length -ge 2) {
                $firstCharacter = $value.Substring(0, 1)
                $lastCharacter = $value.Substring($value.Length - 1, 1)
                if (($firstCharacter -eq '"' -and $lastCharacter -eq '"') -or ($firstCharacter -eq "'" -and $lastCharacter -eq "'")) {
                    $value = $value.Substring(1, $value.Length - 2)
                }
            }

            return $value
        }
    }

    return $DefaultValue
}

function Resolve-SoraLocalPath {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Path
    )

    if ([System.IO.Path]::IsPathRooted($Path)) {
        return [System.IO.Path]::GetFullPath($Path)
    }

    return [System.IO.Path]::GetFullPath((Join-Path (Get-SoraProjectRoot) $Path))
}

function Get-SoraRuntimePaths {
    param(
        [string]$DatabasePath,
        [string]$StoragePath
    )

    if ([string]::IsNullOrWhiteSpace($DatabasePath)) {
        $DatabasePath = Get-SoraEnvValue -Name 'DB_DATABASE' -DefaultValue 'database/database.sqlite'
        if ([string]::IsNullOrWhiteSpace($DatabasePath)) {
            $DatabasePath = 'database/database.sqlite'
        }
    }
    if ([string]::IsNullOrWhiteSpace($DatabasePath) -or $DatabasePath -eq ':memory:') {
        throw 'A file-based SQLite database is required for local backup and restore.'
    }
    if ([string]::IsNullOrWhiteSpace($StoragePath)) {
        $StoragePath = 'storage/app/private'
    }

    return [pscustomobject]@{
        DatabasePath = Resolve-SoraLocalPath -Path $DatabasePath
        StoragePath = Resolve-SoraLocalPath -Path $StoragePath
    }
}

function Test-SoraSqliteDatabase {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Path
    )

    $sqliteScript = Join-Path $PSScriptRoot 'sqlite-maintenance.php'
    $result = & php $sqliteScript integrity $Path
    if ($LASTEXITCODE -ne 0 -or $result -ne 'ok') {
        throw "SQLite integrity check failed for '$Path'."
    }
}

function New-SoraSqliteSnapshot {
    param(
        [Parameter(Mandatory = $true)]
        [string]$SourcePath,
        [Parameter(Mandatory = $true)]
        [string]$DestinationPath
    )

    if (-not (Test-Path -LiteralPath $SourcePath -PathType Leaf)) {
        throw "SQLite database '$SourcePath' does not exist."
    }
    if (Test-Path -LiteralPath $DestinationPath) {
        throw "Refusing to overwrite existing snapshot '$DestinationPath'."
    }

    $destinationDirectory = Split-Path -Parent $DestinationPath
    New-Item -ItemType Directory -Path $destinationDirectory -Force | Out-Null
    $sqliteScript = Join-Path $PSScriptRoot 'sqlite-maintenance.php'
    & php $sqliteScript snapshot $SourcePath $DestinationPath
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $DestinationPath -PathType Leaf)) {
        throw "Could not create SQLite snapshot '$DestinationPath'."
    }

    Test-SoraSqliteDatabase -Path $DestinationPath
}
