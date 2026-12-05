# Sora Photobooth 1.0.0

Initial local release candidate for Windows laptops and tablet operators on a
trusted local network.

## Included

- Username/password authentication with Admin and Staff authorization.
- Unified PNG Upload and Strip Designer template library with version history.
- Browser-camera photobooth sessions bound to immutable template versions.
- Local original/edited photo storage, browser-based photo processing, and PNG
  photostrip export.
- SQLite persistence and private local file storage.
- PowerShell startup, local data backup, and restore scripts.
- Optional LAN access; optional local HTTPS reverse-proxy example for browser
  camera access on tablets.

## Operational notes

- Use `APP_DEBUG=false` before LAN exposure and keep the Laravel built-in web
  server limited to a trusted local network.
- Browser camera access requires HTTPS or localhost. HTTP LAN access is not
  considered camera-ready.
- The Sony a6000 remote shutter and original-file transfer are not implemented
  or hardware-tested. An HDMI capture card may work as a browser camera, but
  must be verified with the actual equipment.
- Keep backups private and outside version control. Backup and restore must
  include both the SQLite database and `storage/app/private`.

## Verification

See [`docs/PHASE_8_FINAL_TEST_REPORT.md`](./docs/PHASE_8_FINAL_TEST_REPORT.md)
for automated test results, deployment checks, and hardware items that remain
untested.
