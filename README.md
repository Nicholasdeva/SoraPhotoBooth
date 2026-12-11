# Sora Photobooth

Sora Photobooth is a local photo-booth application for operators. It combines a
versioned template library, a Strip Designer, browser-camera capture, basic
non-destructive photo editing, and local PNG photostrip export.

## Technology

- Windows Boot Camp; no Docker, Ubuntu, cloud service, or cloud storage required
- PHP 8.3, Laravel 12, SQLite
- Blade, JavaScript, HTML Canvas, Tailwind CSS, Vite
- Laravel private `local` storage for templates, original and edited photos, and
  exported compositions

## Requirements

- Windows 10/11 with PowerShell 5.1 or later
- PHP 8.3 on `PATH` with `ctype`, `curl`, `dom`, `fileinfo`, `filter`,
  `mbstring`, `openssl`, `pdo_sqlite`, `sqlite3`, `xml`, and `gd` enabled
- Composer 2.x
- Node.js 20 LTS or later and npm
- Write access to `database`, `storage`, `bootstrap/cache`, and `public/build`
- For camera preview, a browser with `getUserMedia` support and an allowed
  secure context (HTTPS or localhost)

The startup script checks PHP 8.3, required extensions, dependencies, SQLite,
storage writability, and migration status. Use `php -m` to inspect extensions
and `composer check-platform-reqs` to inspect Composer platform requirements.
If PowerShell blocks local scripts, review their source and use only an
organization-approved, process-scoped execution policy; do not lower the
machine-wide policy. If policy is managed by Group Policy, ask the administrator
to sign or approve the scripts. For an unmanaged local shell, a process-only
policy can be set with
`Set-ExecutionPolicy -Scope Process -ExecutionPolicy RemoteSigned`; this does
not change the machine-wide setting.

## Fresh installation

Open PowerShell in the project directory:

```powershell
composer install --no-interaction --prefer-dist
npm.cmd ci
Copy-Item .env.example .env
```

Edit `.env` before continuing. Keep `DB_CONNECTION=sqlite`,
`SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`,
`FILESYSTEM_DISK=local`, and `APP_DEBUG=false`. Set `APP_URL` to the URL used by
the browser. For QR downloads, set it to the HTTPS hostname reachable by the
phone (for example `https://sora.home.arpa`), never `localhost` or a loopback
address. Keep `.env` and `APP_KEY` private.

Create the SQLite file only if it does not already exist:

```powershell
if (-not (Test-Path database\database.sqlite)) {
    New-Item -ItemType File database\database.sqlite | Out-Null
}
php artisan key:generate
php artisan config:clear
php artisan migrate --force
npm.cmd run build
php artisan app:make-admin
```

`app:make-admin` creates the first Admin interactively. It prompts for username,
name, email, and a strong password. There is no public registration. Do not run
`migrate:fresh` or seed demo data on a real installation.

## Run on the laptop

Start the app bound to the laptop only:

```powershell
.\scripts\Start-SoraPhotobooth.ps1
```

With the default local `.env.example` settings, open
`http://127.0.0.1:8000`. Press Ctrl+C in the server window to stop it.
`-RebuildAssets` rebuilds Vite assets before startup. The script does not
install dependencies, generate keys, or run migrations automatically. When
`.env` uses the LAN HTTPS settings below, use `-Lan` and Caddy instead; do not
open the app over HTTP.

Run checks without starting the web server:

```powershell
.\scripts\Start-SoraPhotobooth.ps1 -CheckOnly
```

The bundled `php artisan serve` server is a local backend for this single
Windows laptop. Do not expose it directly to the LAN or internet. For tablet
and Staff access, use the Caddy HTTPS reverse proxy described below.

## Access from a tablet on the LAN

Use a private local DNS name and Caddy's internal CA. The configuration is
designed for `https://sora.home.arpa` on TCP 443; no public DNS, cloud service,
or internet connection is used after initial setup.

1. **Reserve and resolve the hostname.** In the Wi-Fi router, reserve a stable
   LAN address for the laptop and add a local DNS record
   `sora.home.arpa` pointing to that address. Put the laptop and clients on the
   same LAN/subnet. Mark the Windows network **Private**. A Windows hosts-file
   entry affects only that Windows device; iPad needs the router/local DNS name
   to resolve.
2. **Install Caddy on Windows.** Download the official Windows binary from
   [Caddy's download page](https://caddyserver.com/download) or its
   [official installation instructions](https://caddyserver.com/docs/install).
   Verify the release signature/checksum, place `caddy.exe` in a protected
   directory on `PATH`, and reopen PowerShell. Caddy is a separate executable,
   not a Composer/npm dependency. No Caddy binary is bundled in this project.
3. **Configure Laravel.** Copy the four LAN values from
   [`deployment/lan.env.example`](./deployment/lan.env.example) into the
   existing `.env`; preserve `APP_KEY`, database, and storage settings. Keep
   `SESSION_DOMAIN=null` (host-only cookie). Do not use the HTTP/IP address
   for LAN access. Clear cached configuration:

   ```powershell
   php artisan config:clear
   ```

4. **Start the backend and proxy.** In one PowerShell window, run:

   ```powershell
   .\scripts\Start-SoraPhotobooth.ps1 -Lan
   ```

   In another window, run:

   ```powershell
   .\scripts\Start-SoraCaddy.ps1
   ```

   The Laravel backend binds only to `127.0.0.1:8000`. Caddy binds HTTPS on
   port 443 and proxies locally to Laravel. Its configuration disables the
   automatic HTTP redirect listener; do not add a port-80 site. Keep both
   windows open while using the application. The built-in PHP server is
   single-threaded; concurrent upload/load suitability has not been measured.
5. **Allow only private HTTPS.** Run PowerShell as Administrator, review the
   script, then run:

   ```powershell
   .\scripts\Configure-SoraFirewall.ps1
   ```

   This manages only its named rule and allows TCP 443 from `LocalSubnet` on
   the **Private** profile. It does not open ports 80 or 8000. Do not configure
   router port forwarding or expose the app to the internet.
6. **Trust the Caddy root on each client.** Caddy generates a local CA when
   first used. On the laptop, `caddy trust` may be run from an elevated shell
   if automatic trust installation did not complete. For other Windows
   devices, import only `root.crt` into the Trusted Root Certification
   Authorities store after independently verifying its SHA-256 fingerprint.
   For iPad, transfer only `root.crt` through a trusted method, install the
   downloaded certificate profile, then enable full trust under
   **Settings → General → About → Certificate Trust Settings**. Never copy or
   share `root.key`, the CA private key, or the whole Caddy data directory.
   When Caddy runs interactively as the same Windows account, the root
   certificate is normally under
   `%APPDATA%\Caddy\pki\authorities\local\root.crt`; use `caddy environ` to
   confirm the active data directory. Print its fingerprint on the laptop
   before transferring the certificate:

   ```powershell
   certutil -hashfile "$env:APPDATA\Caddy\pki\authorities\local\root.crt" SHA256
   ```
7. **Verify access.** Once local DNS is configured and the CA is trusted, open
   `https://sora.home.arpa` on the laptop, iPad, and Staff laptop. The browser
   must show a trusted certificate; do not bypass certificate warnings.
   From a separate LAN device, port 443 should connect and port 8000 should
   fail. The Laravel port remains reachable only from the laptop itself.

`bootstrap/app.php` trusts forwarded headers only from `127.0.0.1`, which is
the Caddy upstream. Do not broaden this to all addresses. The `-Lan` startup
mode refuses `APP_DEBUG=true`, a non-HTTPS `APP_URL`, or a non-secure session
cookie, and always binds Laravel to loopback.

### Offline operation and camera

After Caddy, the application dependencies/assets, DNS, and client trust are
configured, serving and local CA certificate issuance work without internet.
The router/local DNS, Wi-Fi, laptop, Caddy, and Laravel must remain available.
The browser camera requires a trusted secure context and explicit permission;
Safari/iPad camera access has not been tested on physical hardware. See
[MDN's `getUserMedia` secure-context requirements](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia).

## Local data and backup

- SQLite database: `database/database.sqlite` by default (or `DB_DATABASE` in
  `.env`)
- Private files: `storage/app/private` (template assets, original and edited
  captures, final photostrips)
- Browser-only session metadata may also exist in the operator's browser
  localStorage; it is not a substitute for the SQLite database or file backup.

Stop the web server and avoid editing templates or capturing photos while
backing up. From the project root:

```powershell
.\scripts\Backup-SoraPhotobooth.ps1
```

Each run creates a new timestamped folder under `backups` and refuses to
overwrite an existing backup. It takes a consistent SQLite snapshot using
SQLite `VACUUM INTO` and copies `storage/app/private`. Backups contain sensitive
photos/account data; keep them on an encrypted, access-controlled local drive
and outside Git.

Restore only after stopping Laravel and any reverse proxy:

```powershell
.\scripts\Restore-SoraPhotobooth.ps1 -BackupPath .\backups\sora-backup-YYYYMMDD-HHMMSS-fff
```

PowerShell prompts before restoring. The script validates the backup database,
keeps a timestamped pre-restore snapshot of current database and private files,
then restores both. Do not close the PowerShell window during restore. Check
the printed restore-point path if recovery is needed. When `DB_DATABASE` points
outside the project, the backup contains the database snapshot but the backup
folder remains under `backups`.

## Tests and release

```powershell
php artisan test
vendor\bin\pint --test
Get-ChildItem resources\js -Filter *.js -Recurse | ForEach-Object { node --check $_.FullName }
node --test tests\JavaScript\photo-editor.test.js
node --test tests\JavaScript\camera-bridge.test.js
npm.cmd run build
php artisan migrate:status
```

Release notes for the current final phase are in
[`RELEASE_NOTES_1.0.0.md`](./RELEASE_NOTES_1.0.0.md).

## Camera and hardware limitations

The application requests browser camera devices through `getUserMedia`. A USB
HDMI capture card may appear as a browser camera if its driver and browser
expose it; detection, continuous preview, snapshot quality, and stability
depend on the actual laptop, card, camera, cabling, and browser. Sony a6000
remote shutter and automatic transfer of original camera files are not
implemented or tested. Captures are taken from the browser camera preview; the
original captured image is retained separately from its edited/rendered output. See
[`docs/SONY_A6000_CAMERA_AUDIT.md`](./docs/SONY_A6000_CAMERA_AUDIT.md) for the
compatibility audit and hardware verification checklist.

## Session downloads and QR codes

Completed sessions can be downloaded directly. The result page creates a
random, persistent access token for that session and encodes its public
download page in a QR code. The link does not expire while the session and its
files remain available. Treat it as a bearer link: anyone with the QR code can
view and download only that session's results. It supports individual photo
downloads and a ZIP containing the final photos and photostrip.

The QR URL uses `APP_URL`; set it to the HTTPS hostname reachable by client
devices. QR rendering happens locally in the browser and does not send the
token to a third-party QR service.

The app continues to use Laravel's storage abstraction. Local development uses
the private `local` disk. Supabase/S3-compatible object storage can be enabled
later by setting `FILESYSTEM_DISK=s3`, `AWS_ACCESS_KEY_ID`,
`AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT`,
and `AWS_USE_PATH_STYLE_ENDPOINT=true` in the production environment. Preserve
database and file paths during migration. Vercel is not compatible with this
project's current local SQLite and local filesystem assumptions without a
PostgreSQL/Supabase database, private object storage, persistent runtime
configuration, and Laravel serverless preparation. No deployment is performed
automatically.

## Troubleshooting

- **Startup says an extension is missing:** check the `php.ini` used by the
  `php` on `PATH` (`php --ini`), enable the named extension, restart the shell,
  and rerun the startup checks.
- **Composer reports a platform mismatch:** run `composer check-platform-reqs`
  and make sure CLI PHP is 8.3 with the listed extensions.
- **SQLite or migration error:** confirm `.env` uses `DB_CONNECTION=sqlite`,
  the configured database file exists, and review `php artisan migrate:status`.
  Apply pending migrations with `php artisan migrate --force`; never use
  `migrate:fresh` against user data.
- **Styles or JavaScript missing:** run `npm.cmd ci` and `npm.cmd run build`;
  confirm `public/build/manifest.json` exists.
- **Tablet cannot connect:** confirm the router resolves `sora.home.arpa` to
  the laptop, both devices use the same private subnet, Caddy is running, and
  the firewall rule allows TCP 443 on the Private profile. Do not open port
  8000; check that it is listening only on `127.0.0.1`.
- **Certificate warning:** do not bypass it. Verify the hostname and the
  SHA-256 fingerprint of the Caddy root certificate, then install/trust only
  that root on the client.
- **Camera permission unavailable:** use `https://sora.home.arpa` with a
  trusted certificate, grant camera permission, and check iPadOS/browser
  privacy settings. Plain HTTP LAN is not a secure context in typical
  browsers.
- **Template/photo file not found:** verify the local private storage folder
  and restore it together with the database; database-only restore is
  insufficient.
- **Admin cannot sign in:** confirm the account is active and use its username,
  not email. Do not create a second administrator with `app:make-admin`.
