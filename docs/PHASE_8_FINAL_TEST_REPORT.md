# Phase 8 final test report

Date: 2026-12-05

## Final validation

| Check | Status | Result |
|---|---|---|
| `php artisan test` | PASS | 46 tests, 368 assertions |
| `vendor/bin/pint --test` | PASS | No formatting issues |
| JavaScript syntax | PASS | 7 source/test files checked with `node --check` |
| Photo editor unit tests | PASS | 4 tests passed |
| `npm.cmd run build` | PASS | Vite build completed; JS 110.92 kB (37.66 kB gzip), CSS 78.80 kB (14.15 kB gzip) |
| `php artisan migrate:status` | PASS | 8 migrations reported `Ran`; none pending |
| `composer check-platform-reqs` | PASS | PHP 8.3.33 and Composer platform requirements satisfied |
| SQLite integrity | PASS | `PRAGMA integrity_check` returned `ok` |
| Startup `-CheckOnly` | PASS | Runtime, extensions, storage, and migration checks passed; no migration or server started |
| PowerShell/PHP deployment script syntax | PASS | All PowerShell scripts parsed; SQLite helper passed `php -l` |
| Backup/restore | PASS | Temporary isolated SQLite/storage fixture round-trip verified; temporary fixture removed |
| Local HTTP health | PASS | Loopback `/up` returned HTTP 200; temporary server stopped |
| LAN safety guard | PASS | Startup refuses LAN binding while debug is enabled |

Runtime versions checked: PHP 8.3.33, Composer 2.10.3, Node 24.22.0, npm
11.19.1. No application migration was added or run during this phase.

## Phase 1–7 coverage

| Area | Status | Evidence / limits |
|---|---|---|
| Admin/Staff authentication, role authorization, logout | PASS | Feature tests cover both roles, inactive users, email rejection, and logout |
| Admin/Staff dashboards and statistics | PASS | Dashboard feature tests cover role-specific totals/navigation |
| Template upload, validation, metadata, category, activation/default, duplicate, archive/restore, search/sort/pagination, versions | PASS | Template-management and version feature tests |
| Designer creation, local assets, reopen, bounds validation, version restore | PASS | Designer feature tests cover persisted design and snapshot behavior |
| Designer drag/resize/layer/undo/redo interactions in a real browser | NOT TESTED | No browser-driven end-to-end session was run |
| Photobooth template/session settings, server capture upload, retake, persistence, history files, PNG download | PASS | Photobooth feature tests |
| Live camera preview and countdown on tablet | NOT TESTED | Requires browser permissions, HTTPS, and actual tablet/camera |
| Browser photo adjustment/filter/crop/rotation/flip/sharpness calculations | PASS | Node tests cover presets, composed settings, crop geometry, rotation, and pixel operations |
| Browser Canvas editor interaction and visual image-quality review | NOT TESTED | Unit tests do not replace a real-browser/device review |
| Original/edited file separation, revert, retake cleanup, editing metadata, access control | PASS | Photobooth feature tests |
| PNG composition storage and authorized download route | PASS | Feature tests verify local persistence, PNG response, and download behavior |
| Photostrip resolution/transparency visual output on real templates | NOT TESTED | Requires manual review of representative PNG and Designer templates |
| Private original/rendered/composition access by another Staff account | PASS | Feature test asserts 403 for photo, render, preview, and download endpoints |
| Login CSRF token rendering | PASS | Feature test confirms the login form contains Laravel's CSRF token |
| Rejection of tokenless requests in a real browser/server exchange | NOT TESTED | Laravel feature tests do not exercise the production browser middleware path |
| Local HTTPS proxy forwarded scheme | PASS | Feature test verifies the loopback proxy's HTTPS forwarded scheme |
| Actual tablet LAN access, firewall rule, local CA installation | NOT TESTED | Configuration is documented; no firewall rule or Caddy instance was installed |
| Sony a6000 HDMI capture-card detection/preview/snapshot/stability | NOT TESTED | Requires the actual camera, capture card, laptop, and tablet/browser |
| Sony remote shutter and original-file transfer | NOT TESTED | Not implemented; the application does not claim either capability |

## Deployment configuration findings

- The current `.env` was left untouched. At inspection it had
  `APP_DEBUG=true` and `APP_URL=http://127.0.0.1:8000`; therefore it is **not
  LAN-ready**. The `-Lan` startup guard correctly blocks it. Set
  `APP_DEBUG=false` and `APP_URL` to the chosen laptop LAN URL before enabling
  LAN binding.
- The current environment uses database sessions and the SQLite `sessions`
  table exists. The fresh-install `.env.example` now uses file sessions/cache
  and synchronous queues to avoid unnecessary database-backed runtime
  services.
- Plain HTTP LAN is documented for non-camera workflows only. Browser camera
  access requires HTTPS or localhost in browsers enforcing secure-context
  rules. An optional Caddy internal-CA example and loopback proxy trust are
  provided; certificate installation on a tablet remains a manual task.
- Database and application uploads remain local. The new backup script creates
  non-overwriting timestamped backups containing a SQLite `VACUUM INTO`
  snapshot and `storage/app/private`; restore prompts and retains a pre-restore
  copy.

## Manual checks required before LAN release

1. Choose a reserved laptop LAN IP, set `APP_DEBUG=false` and the matching
   `APP_URL`, clear config, and verify `Start-SoraPhotobooth.ps1 -Lan` remains
   blocked unless those settings are safe.
2. For camera use, start Laravel on loopback behind the documented HTTPS proxy;
   allow only its HTTPS port on the Windows Private firewall profile for the
   local subnet. Trust the proxy CA certificate on the tablet without exporting
   or copying its private key.
3. On the tablet, open the exact HTTPS URL, verify the browser reports a secure
   context, sign in as Admin and Staff in turn, and confirm the right dashboard
   and logout behavior.
4. Connect the HDMI capture card and Sony a6000. Confirm the capture card is
   listed by the browser, grant camera permission, inspect live preview, and
   leave preview active for at least ten minutes while checking for stalls or
   disconnects.
5. Test countdown, sequential capture, retake, edit/apply/cancel, compose, save,
   and download. Compare output dimensions to the selected template, inspect
   transparent areas, and verify the original capture remains unchanged.
6. If validating backup/restore operationally, use a separate test copy of
   local data first; verify the restored SQLite integrity and that template,
   original, edited, and exported files all open.
7. Record the camera model, capture-card model/driver, browser/OS versions,
   HTTPS trust result, preview stability, and output-quality result. Remote
   shutter and Sony original-file transfer remain unavailable regardless of
   HDMI preview success.

## Performance and release status

The production frontend bundle is small enough for local delivery based on
build output. Photo processing now avoids a duplicate full-size canvas for a
full-frame render and sharpness uses rolling scanlines rather than a second
full-resolution pixel copy. No quality-reducing downsampling was introduced.
Real tablet memory, high-resolution image processing time, and camera
throughput were not benchmarked.

**Release status: conditional local release candidate, not yet a fully
validated 1.0.0 deployment.** Automated software gates pass, but first set the
local `.env` safely for LAN and manually verify tablet HTTPS/camera permissions,
Windows Firewall, template interactions, and final output quality. Hardware
compatibility must remain unclaimed until tested with the actual Sony a6000 and
capture card.
