# Sora Photobooth

**A Local Web-Based Photobooth Management Application**

Sora Photobooth is a locally operated photobooth application designed to manage photo sessions, templates, photo editing, and photostrip exports.

Built with Laravel, the application provides an integrated workflow for photobooth operators, with support for local storage and access from other devices through a private local network.

## Features

- **Session Management** — Manage photobooth sessions and their results.
- **Template Management** — Upload, organize, version, and manage photobooth templates.
- **Strip Designer** — Design photostrips using available templates.
- **Photo Capture** — Capture images through supported browser camera devices.
- **Photo Editing** — Perform basic non-destructive photo editing while preserving original captures.
- **Photostrip Export** — Generate and export completed photostrips as PNG files.
- **QR Code Downloads** — Allow users to access completed session results through QR codes.
- **Admin Dashboard** — Manage application operations and resources.
- **Local Storage** — Keep templates, original photos, edited photos, and exports in private local storage.

## Technology Stack

| Technology | Purpose |
|---|---|
| PHP 8.3 | Backend programming |
| Laravel 12 | Application framework |
| SQLite | Local database |
| Blade | Server-side templating |
| JavaScript | Frontend interactions |
| HTML Canvas | Image processing |
| Tailwind CSS | Interface styling |
| Vite | Asset bundling |
| Caddy | Local HTTPS reverse proxy |

## System Requirements

- Windows 10/11
- PowerShell 5.1 or later
- PHP 8.3 with required extensions
- Composer 2.x
- Node.js 20 LTS or later
- npm

Required PHP extensions:

`ctype`, `curl`, `dom`, `fileinfo`, `filter`, `mbstring`, `openssl`, `pdo_sqlite`, `sqlite3`, `xml`, and `gd`.

## Installation

### 1. Install Dependencies

Open PowerShell in the project directory:

```powershell
composer install --no-interaction --prefer-dist
npm.cmd ci
Copy-Item .env.example .env
```

### 2. Configure Environment

Edit `.env` and retain the local configuration:

```env
DB_CONNECTION=sqlite
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
APP_DEBUG=false
```

Set `APP_URL` to the address used by the browser.

Keep `.env` and `APP_KEY` private.

### 3. Initialize Application

Create the SQLite database file if it does not already exist:

```powershell
if (-not (Test-Path database\database.sqlite)) {
    New-Item -ItemType File database\database.sqlite | Out-Null
}
```

Then execute:

```powershell
php artisan key:generate
php artisan config:clear
php artisan migrate --force
npm.cmd run build
php artisan app:make-admin
```

The `app:make-admin` command creates the first administrator interactively.

There is no public registration.

## Running the Application

Start the application locally:

```powershell
.\scripts\Start-SoraPhotobooth.ps1
```

Open:

`http://127.0.0.1:8000`

To run startup checks without starting the server:

```powershell
.\scripts\Start-SoraPhotobooth.ps1 -CheckOnly
```

The built-in Laravel server is intended for local operation on the Windows laptop. Do not expose it directly to the LAN or internet.

## Local Network Access

Sora Photobooth supports access from tablets and other devices through a private local network using Caddy HTTPS.

Default local hostname:

`https://sora.home.arpa`

The LAN configuration requires:

- A stable local IP address for the Windows laptop.
- Local DNS resolution for `sora.home.arpa`.
- Caddy installed separately on Windows.
- A trusted Caddy local root certificate on client devices.
- Windows firewall access restricted to private networks.

Start the Laravel backend:

```powershell
.\scripts\Start-SoraPhotobooth.ps1 -Lan
```

Start Caddy in another PowerShell window:

```powershell
.\scripts\Start-SoraCaddy.ps1
```

Configure the firewall using the supplied script:

```powershell
.\scripts\Configure-SoraFirewall.ps1
```

The Laravel backend binds to `127.0.0.1:8000`, while Caddy provides HTTPS access through port 443.

Do not expose port 8000, configure router port forwarding, or bypass browser certificate warnings.

For complete configuration instructions, refer to the deployment documentation in the repository.

## Camera Support

The application uses the browser's `getUserMedia` API to access supported camera devices.

Camera access requires a secure browser context, such as HTTPS or localhost, and explicit user permission.

A USB HDMI capture card may appear as a browser camera depending on its hardware, drivers, and browser compatibility.

**Current limitations:**
- Sony a6000 remote shutter control is not implemented or tested.
- Automatic transfer of original camera files is not implemented or tested.
- Camera preview and capture depend on the actual camera, capture card, laptop, and browser.
- Physical iPad camera compatibility has not been verified.

Captures are taken from the browser camera preview. Original captures are retained separately from edited outputs.

## Storage and Data

The default configuration uses local SQLite and Laravel private local storage.

| Data | Default Location |
|---|---|
| Database | `database/database.sqlite` |
| Templates | `storage/app/private` |
| Original photos | `storage/app/private` |
| Edited photos | `storage/app/private` |
| Final photostrips | `storage/app/private` |

Browser-based session metadata may also be stored in browser localStorage.

## Backup and Restore

Create a backup:

```powershell
.\scripts\Backup-SoraPhotobooth.ps1
```

Restore a backup:

```powershell
.\scripts\Restore-SoraPhotobooth.ps1 -BackupPath .\backups\sora-backup-YYYYMMDD-HHMMSS-fff
```

Backups include the SQLite database snapshot and private storage files.

Backups may contain sensitive photos and account information. Store them on encrypted, access-controlled drives and keep them outside Git.

## Testing

Run the Laravel test suite:

```powershell
php artisan test
```

Check code formatting:

```powershell
vendor\bin\pint --test
```

Validate JavaScript files:

```powershell
Get-ChildItem resources\js -Filter *.js -Recurse | ForEach-Object { node --check $_.FullName }
```

Run JavaScript tests:

```powershell
node --test tests\JavaScript\photo-editor.test.js
node --test tests\JavaScript\camera-bridge.test.js
```

Build frontend assets:

```powershell
npm.cmd run build
```

Check database migration status:

```powershell
php artisan migrate:status
```

## Security Notes

- Keep application configuration and credentials private.
- Do not commit `.env`, private photos, or backup files.
- Keep local storage private.
- Use HTTPS for access from other devices.
- Do not expose the Laravel development server directly to the internet.
- Never share the Caddy local CA private key.
- Do not run destructive database migrations on installations containing user data.

## Project Information

**Project:** Sora Photobooth

**Developer:** Nicholas Deva Yaman

**Organization:** Neyva Horizon

**Framework:** Laravel 12

**Platform:** Windows Local Environment

---

*Developed by Nicholas Deva Yaman as part of the Neyva Horizon digital product ecosystem.*
