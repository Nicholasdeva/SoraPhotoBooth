# Sora Photobooth — Windows Launcher (first version)

## Install
1. Extract this ZIP.
2. Copy these files into the project's `scripts` folder:
   - `Sora-Launcher.ps1`
   - `Start-Sora.vbs`
   - `Stop-Sora.vbs`
   - `Restart-Sora.vbs`
   - `Open-Sora.vbs`
3. Project location expected by this launcher:
   `C:\Users\Nicho\Downloads\sora-photobooth`
4. Caddy expected at:
   `C:\Tools\Caddy\caddy.exe`

## Use without a terminal
Double-click:
- `Start-Sora.vbs` to start Laravel + Caddy in the background.
- `Stop-Sora.vbs` to stop both.
- `Restart-Sora.vbs` to restart both.
- `Open-Sora.vbs` to open `https://sora.home.arpa`.

The first start may take up to 90 seconds. Logs and PID files are stored in:
`storage\framework\sora-runtime`

## Optional auto-start at sign-in
Open PowerShell in the project folder and run:
```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\scripts\Sora-Launcher.ps1" -Action InstallAutoStart
```
To remove:
```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\scripts\Sora-Launcher.ps1" -Action RemoveAutoStart
```
This creates/removes a shortcut in the current Windows user's Startup folder. It starts after that user signs in, not before Windows login.

## Status
```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\scripts\Sora-Launcher.ps1" -Action Status
```

## Notes
- This first version uses the existing `Start-SoraPhotobooth.ps1 -Lan` and `deployment\Caddyfile.example`.
- It does not edit `.env`, the SQLite database, photos, Caddy certificates, or firewall rules.
- `APP_URL`, `APP_DEBUG`, `DB_CONNECTION`, and `SESSION_SECURE_COOKIE` must remain configured for LAN as already checked.
- If Windows Firewall blocks other devices, configure the existing Sora firewall script separately; do not disable the firewall globally.
- To use from iPad/production laptop, those devices still need network name resolution for `sora.home.arpa` and trust of Caddy's local CA certificate.
- If startup fails, inspect `laravel.out.log`, `laravel.err.log`, `caddy.out.log`, `caddy.err.log`, and `launcher.log` in `storage\framework\sora-runtime`.
- This is a first operational launcher, not a Windows service. Auto-start occurs at user sign-in.
