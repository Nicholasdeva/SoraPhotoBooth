# Sony a6000 Camera Integration Audit

## Summary

Sora currently supports browser video preview and browser-frame snapshots. These snapshots are not original Sony JPEGs. The app does not claim that they were captured by the a6000.

The Sony ILCE-6000 Help Guide documents USB `PC Remote` mode and the Sony `Remote Camera Control` desktop application, including shooting and saving images to the computer. This establishes that a Sony-supported tethered workflow exists for this camera model. It does not establish that the camera, cable, Windows 11 driver, and currently available Sony software work together on this laptop. The camera was not present during this audit, so shutter and tethered transfer remain unverified on this installation.

Sora now allows an operator to start a session without browser preview, use the physical camera shutter or Sony software manually, and import the camera's JPEG into an explicit session slot. An optional ARW file is preserved as a private sidecar. Automatic shutter commands and automatic camera transfer remain unavailable.

## Audit findings

| Path | Evidence and status |
| --- | --- |
| HDMI preview | Windows previously enumerated the capture card as generic `USB Video` (VID `345F`, PID `2109`). This indicates a UVC video device, not a Sony camera. Browser preview can use a recognized video device after permission is granted, but live HDMI signal and snapshot quality were not hardware-tested in this session. |
| USB PC Remote | **Documented for ILCE-6000.** Sony's Help Guide says to set `MENU → Setup → USB Connection → PC Remote`; the Remote Camera Control page documents shooting and direct computer storage. No Sony camera was detected in the current Windows Plug-and-Play query, and Sony desktop software was not tested with the camera. |
| USB MTP / Mass Storage | **Documented modes, device behavior unverified here.** Sony documents `Auto`, `Mass Storage`, `MTP`, and `PC Remote`; the guide describes MTP for Windows 7/8. MTP is a Windows Portable Devices workflow, not necessarily a normal drive letter. |
| Wi-Fi Smart Remote Embedded | **Camera capability documented; not a Sora API.** Sony describes control from a smartphone using its companion app and sending the shot to that phone. No supported Windows API or local interface for Sora was established. |
| Wi-Fi image transfer | Sony documents sending stored images to a computer over a configured wireless network. This is a camera/software workflow, not proof of an automatic import API into the active Sora session. |
| gphoto2 / PTP | The libgphoto2 camera list has an ILCE-6000 profile, but its capability notes do not establish reliable capture on this Windows host. `gphoto2` is not installed or available on `PATH`; no dependency was added. This remains experimental and was not used. |
| RM-VPR1 | **Not verified.** The reviewed ILCE-6000 Help Guide documents RMT-DSLR1/RMT-DSLR2 remote commander settings, not compatibility with RM-VPR1. Do not infer compatibility or connect an undocumented electrical trigger. |
| ARW | Sora preserves an optionally imported `.ARW` file byte-for-byte as a private sidecar. The editor and composition still require the accompanying JPEG; Sora does not decode or render ARW. |

### Device checks performed

- Windows Plug-and-Play enumeration did not return a Sony/ILCE device or VID `054C`.
- `gphoto2` was not found on `PATH`.
- PHP's EXIF extension is enabled; imported JPEG EXIF Make, Model, and DateTimeOriginal are recorded when present.
- No remote shutter, USB tether, Wi-Fi control, or camera-origin file transfer was exercised with a Sony a6000.

## Current architecture

```text
Browser UVC preview ──> JavaScript CameraBridge
                        ├─ BrowserPreviewAdapter (preview frame, not Sony original)
                        ├─ SonyShutterAdapter (explicit unsupported error)
                        ├─ OriginalTransferAdapter (manual import ready; auto transfer unsupported)
                        └─ CameraStatusAdapter (separate route statuses)

Sony physical shutter / Sony desktop software / memory card
             └─ operator-selected JPEG (+ optional ARW)
                    └─ authenticated Laravel session import
                           ├─ private local JPEG original
                           ├─ SHA-256 + import time + JPEG dimensions + EXIF
                           ├─ optional private ARW sidecar + SHA-256
                           └─ normal edit / slot composition / export flow
```

The browser preview adapter, shutter method, and file transfer method remain separate. The UI shows those paths independently. A separate Windows Camera Bridge daemon, health API, and remote capture endpoint have **not** been deployed: the only documented tethering route depends on Sony's desktop software, and it has not been validated on the actual device/host. Adding an endpoint that appeared to capture without such validation would risk a false success. The authenticated import endpoint is part of Laravel, not a claim that a separate hardware bridge exists.

## Operator workflow

1. Connect the HDMI capture card. Open Sora through `localhost` or a secure HTTPS origin, grant browser camera permission, and select the capture device when prompted.
2. If a browser preview is unavailable, start the session anyway. The capture button remains unavailable, but manual original import can still be used.
3. On the camera, use a physical shutter, or configure USB `PC Remote` and use Sony's compatible desktop software if available for the installed Windows version. The compatibility and operation of that software must be verified by the operator on the actual camera.
4. Copy/select the camera JPEG on the laptop, choose the intended session slot, and import it. Optionally select the matching `.ARW`.
5. Repeat for each slot, then use the usual edit, preview, and composition flow.

Sora stores imported JPEG bytes without re-encoding. Duplicate JPEG checksums are rejected when the same file is assigned to another photo slot. Replacing a slot removes its replaced local JPEG, edited image, and ARW sidecar. The optional ARW is available through an authorized download link and is not exposed as a public storage URL.

## Security and limitations

- Import, session, original-photo, edited-photo, composition, and ARW routes use the existing authenticated admin/staff middleware, session ownership checks, and Laravel CSRF protections.
- JPEG is validated as an image and limited to 12 MiB. ARW is limited to 100 MiB and accepted by extension; Sora does not parse the ARW container.
- PHP `upload_max_filesize` must allow at least 100 MiB and `post_max_size` must be larger than 100 MiB if importing ARW files; actual limits are controlled by the active CLI/web PHP configuration.
- Files are stored on the private local disk. No migration or cloud storage was added.
- The browser's `getUserMedia()` still requires a secure context (HTTPS or localhost). A normal HTTP LAN address may not be allowed to show preview by the browser.
- HDMI carries video only in this implementation. It does not provide remote shutter or original still-image transfer.
- No separate Camera Bridge API currently runs on Windows. The browser bridge's Sony shutter and automatic-transfer methods fail explicitly rather than simulate success.

## Automated validation

| Check | Result |
| --- | --- |
| `php artisan test` | PASS — 62 tests, 667 assertions |
| JavaScript syntax (`node --check` over `resources/js` and `tests/JavaScript`) | PASS |
| JavaScript tests (Photo Editor and Camera Bridge) | PASS — 6 tests |
| `vendor/bin/pint --test` for modified PHP files | PASS |
| `npm.cmd run build` | PASS |
| `php artisan migrate:status` | PASS — all listed migrations are `Ran`; no migration was added |
| Sony a6000 hardware tests (HDMI, USB PC Remote, remote shutter, transfer) | NOT TESTED |

## Hardware verification checklist

Keep all following items **NOT TESTED** until exercised with the actual a6000, capture card, USB cable, current Windows installation, and intended Sony software:

- [ ] HDMI feed is stable in the target browser; preview and browser snapshot are usable.
- [ ] With camera `USB Connection` set to `PC Remote`, Sony software recognizes ILCE-6000.
- [ ] A remote capture command triggers the physical camera and saves an image on the laptop.
- [ ] The transferred JPEG is camera-original and can be matched to the active Sora session.
- [ ] JPEG + optional ARW can be imported, edited through its JPEG, composed, and the original files remain unchanged.
- [ ] Camera reconnects and recovers after cable/device interruption.
- [ ] RM-VPR1 compatibility is confirmed from a Sony accessory compatibility document or tested with a documented, compatible setup.

## References

- [Sony ILCE-6000 Help Guide](https://helpguide.sony.net/gbmig/45349331/v1/en/index.html)
- [Sony USB Connection modes](https://helpguide.sony.net/gbmig/45349331/v1/en/contents/TP0000508320.html)
- [Sony Remote Camera Control for ILCE-6000](https://helpguide.sony.net/gbmig/45349331/v1/en/contents/TP0000508367.html)
- [Sony Smart Remote Embedded](https://helpguide.sony.net/gbmig/45349331/v1/en/contents/TP0000518263.html)
- [Sony Remote Ctrl settings](https://helpguide.sony.net/gbmig/45349331/v1/en/contents/TP0000523251.html)
- [Microsoft Windows Portable Devices](https://learn.microsoft.com/en-us/windows-hardware/drivers/portable/)
- [MDN: MediaDevices.getUserMedia() secure context](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia)
- [libgphoto2 Sony a6000 camera profile](https://raw.githubusercontent.com/gphoto/libgphoto2/master/camlibs/ptp2/cameras/sony-a6000.txt)
