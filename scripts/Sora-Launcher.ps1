[CmdletBinding()]
param(
    [ValidateSet('Start','Stop','Restart','Status','Open','InstallAutoStart','RemoveAutoStart')]
    [string]$Action = 'Start'
)

$ErrorActionPreference = 'Stop'
$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$Runtime = Join-Path $ProjectRoot 'storage\framework\sora-runtime'
$LaravelScript = Join-Path $PSScriptRoot 'Start-SoraPhotobooth.ps1'
$CaddyFile = Join-Path $ProjectRoot 'deployment\Caddyfile.example'
$CaddyExe = 'C:\Tools\Caddy\caddy.exe'
$Url = 'https://sora.home.arpa'
$StartupFolder = [Environment]::GetFolderPath('Startup')
$StartupShortcut = Join-Path $StartupFolder 'Sora Photobooth.lnk'

New-Item -ItemType Directory -Path $Runtime -Force | Out-Null
$LaravelPidFile = Join-Path $Runtime 'laravel.pid'
$CaddyPidFile = Join-Path $Runtime 'caddy.pid'
$LaravelOut = Join-Path $Runtime 'laravel.out.log'
$LaravelErr = Join-Path $Runtime 'laravel.err.log'
$CaddyOut = Join-Path $Runtime 'caddy.out.log'
$CaddyErr = Join-Path $Runtime 'caddy.err.log'
$ManagerLog = Join-Path $Runtime 'launcher.log'

function Write-Log([string]$Message) {
    Add-Content -LiteralPath $ManagerLog -Value ("[{0}] {1}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message)
}

function Get-RecordedProcess([string]$PidFile, [string]$ExpectedText) {
    if (-not (Test-Path -LiteralPath $PidFile)) { return $null }
    $raw = (Get-Content -LiteralPath $PidFile -Raw).Trim()
    $processId = 0
    if (-not [int]::TryParse($raw, [ref]$processId)) {
        Remove-Item -LiteralPath $PidFile -Force -ErrorAction SilentlyContinue
        return $null
    }
    $proc = Get-CimInstance Win32_Process -Filter "ProcessId = $processId" -ErrorAction SilentlyContinue
    if ($null -eq $proc -or $proc.CommandLine -notlike "*$ExpectedText*") {
        Remove-Item -LiteralPath $PidFile -Force -ErrorAction SilentlyContinue
        return $null
    }
    return $proc
}

function Stop-RecordedProcess([string]$PidFile, [string]$ExpectedText, [switch]$Tree) {
    $proc = Get-RecordedProcess -PidFile $PidFile -ExpectedText $ExpectedText
    if ($null -ne $proc) {
        if ($Tree) {
            & taskkill.exe /PID $proc.ProcessId /T /F 2>&1 | Out-Null
        } else {
            Stop-Process -Id $proc.ProcessId -Force -ErrorAction SilentlyContinue
        }
    }
    Remove-Item -LiteralPath $PidFile -Force -ErrorAction SilentlyContinue
}

function Test-TcpPort([int]$Port) {
    $client = [System.Net.Sockets.TcpClient]::new()
    try {
        $task = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $task.AsyncWaitHandle.WaitOne(1000, $false)) { return $false }
        $client.EndConnect($task)
        return $true
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

function Wait-TcpPort([int]$Port, [int]$Seconds, [System.Diagnostics.Process]$Process) {
    $until = (Get-Date).AddSeconds($Seconds)
    while ((Get-Date) -lt $until) {
        if (Test-TcpPort $Port) { return $true }
        if ($null -ne $Process) {
            $Process.Refresh()
            if ($Process.HasExited) { return $false }
        }
        Start-Sleep -Milliseconds 500
    }
    return (Test-TcpPort $Port)
}

function Stop-Sora {
    Write-Log 'Stopping Sora services.'
    Stop-RecordedProcess -PidFile $CaddyPidFile -ExpectedText 'Caddyfile.example'
    Stop-RecordedProcess -PidFile $LaravelPidFile -ExpectedText 'Start-SoraPhotobooth.ps1' -Tree
    Write-Log 'Stop command completed.'
}

function Start-Sora {
    if (-not (Test-Path -LiteralPath $LaravelScript)) { throw "Laravel startup script not found: $LaravelScript" }
    if (-not (Test-Path -LiteralPath $CaddyFile)) { throw "Caddyfile not found: $CaddyFile" }
    if (-not (Test-Path -LiteralPath $CaddyExe)) { throw "Caddy executable not found: $CaddyExe" }

    $existingLaravel = Get-RecordedProcess -PidFile $LaravelPidFile -ExpectedText 'Start-SoraPhotobooth.ps1'
    $existingCaddy = Get-RecordedProcess -PidFile $CaddyPidFile -ExpectedText 'Caddyfile.example'
    if ($null -ne $existingLaravel -and $null -ne $existingCaddy -and (Test-TcpPort 8000) -and (Test-TcpPort 443)) {
        Write-Log 'Sora is already running.'
        return
    }

    Stop-Sora

    foreach ($port in @(8000,443,2019)) {
        if (Test-TcpPort $port) {
            throw "Port $port is already in use. Sora was not started; inspect the application using that port."
        }
    }

    Write-Log 'Starting Laravel backend.'
    $ps = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $laravelArgs = "-NoProfile -ExecutionPolicy Bypass -File `"$LaravelScript`" -Lan"
    $laravel = Start-Process -FilePath $ps -ArgumentList $laravelArgs -WorkingDirectory $ProjectRoot `
        -WindowStyle Hidden -RedirectStandardOutput $LaravelOut -RedirectStandardError $LaravelErr -PassThru
    Set-Content -LiteralPath $LaravelPidFile -Value $laravel.Id

    if (-not (Wait-TcpPort -Port 8000 -Seconds 60 -Process $laravel)) {
        Stop-RecordedProcess -PidFile $LaravelPidFile -ExpectedText 'Start-SoraPhotobooth.ps1' -Tree
        throw "Laravel did not become ready on port 8000. Check $LaravelOut and $LaravelErr"
    }

    Write-Log 'Starting Caddy HTTPS proxy.'
    $caddyArgs = "run --config `"$CaddyFile`" --adapter caddyfile"
    $caddy = Start-Process -FilePath $CaddyExe -ArgumentList $caddyArgs -WorkingDirectory $ProjectRoot `
        -WindowStyle Hidden -RedirectStandardOutput $CaddyOut -RedirectStandardError $CaddyErr -PassThru
    Set-Content -LiteralPath $CaddyPidFile -Value $caddy.Id

    if (-not (Wait-TcpPort -Port 443 -Seconds 30 -Process $caddy)) {
        Stop-RecordedProcess -PidFile $CaddyPidFile -ExpectedText 'Caddyfile.example'
        Stop-RecordedProcess -PidFile $LaravelPidFile -ExpectedText 'Start-SoraPhotobooth.ps1' -Tree
        throw "Caddy did not become ready on port 443. Check $CaddyOut and $CaddyErr"
    }

    Write-Log 'Sora is ready at https://sora.home.arpa'
}

function Install-AutoStart {
    $shell = New-Object -ComObject WScript.Shell
    $shortcut = $shell.CreateShortcut($StartupShortcut)
    $shortcut.TargetPath = Join-Path $env:SystemRoot 'System32\wscript.exe'
    $shortcut.Arguments = "`"$PSScriptRoot\Start-Sora.vbs`""
    $shortcut.WorkingDirectory = $ProjectRoot
    $shortcut.Description = 'Start Sora Photobooth in the background when you sign in.'
    $shortcut.Save()
    Write-Log 'Windows user-logon auto-start shortcut installed.'
}

function Remove-AutoStart {
    Remove-Item -LiteralPath $StartupShortcut -Force -ErrorAction SilentlyContinue
    Write-Log 'Windows user-logon auto-start shortcut removed.'
}

try {
    switch ($Action) {
        'Start' { Start-Sora }
        'Stop' { Stop-Sora }
        'Restart' { Stop-Sora; Start-Sora }
        'Status' {
            $laravel = (Test-TcpPort 8000)
            $caddy = (Test-TcpPort 443)
            Write-Output "Laravel (127.0.0.1:8000): $(if ($laravel) {'RUNNING'} else {'STOPPED'})"
            Write-Output "Caddy (HTTPS :443):       $(if ($caddy) {'RUNNING'} else {'STOPPED'})"
            Write-Output "URL: $Url"
        }
        'Open' { Start-Process $Url }
        'InstallAutoStart' { Install-AutoStart }
        'RemoveAutoStart' { Remove-AutoStart }
    }
} catch {
    Write-Log ("ERROR: " + $_.Exception.Message)
    throw
}
