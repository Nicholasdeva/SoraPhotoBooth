import { CameraBridge } from './camera-bridge';
import { PhotoEditor } from './photo-editor';

const root = document.querySelector('[data-photobooth]');

if (root) {
    const camera = new CameraBridge();
    const templateList = JSON.parse(document.querySelector('[data-photobooth-templates]')?.textContent || '[]');
    const cameraStatus = document.querySelector('[data-camera-status]');
    const cameraLabel = document.querySelector('[data-camera-label]');
    const cameraVideo = document.querySelector('[data-camera-video]');
    const cameraPlaceholder = document.querySelector('[data-camera-placeholder]');
    const cameraDeviceWrap = document.querySelector('[data-camera-device-wrap]');
    const cameraDevice = document.querySelector('[data-camera-device]');
    const startButton = document.querySelector('[data-start-session]');
    const reconnectButton = document.querySelector('[data-reconnect-camera]');
    const photoCountInput = document.querySelector('[data-photo-count]');
    const countdownInput = document.querySelector('[data-countdown]');
    const captureButton = document.querySelector('[data-capture-photo]');
    const captureHint = document.querySelector('[data-capture-hint]');
    const manualImportTools = document.querySelector('[data-manual-import-tools]');
    const importPhotoInput = document.querySelector('[data-import-photo]');
    const importRawInput = document.querySelector('[data-import-raw]');
    const importPositionInput = document.querySelector('[data-import-position]');
    const importButton = document.querySelector('[data-import-button]');
    const countdownOverlay = document.querySelector('[data-countdown-overlay]');
    const captureProgress = document.querySelector('[data-capture-progress]');
    const sessionError = document.querySelector('[data-session-error]');
    const photosSection = document.querySelector('[data-captured-photos-section]');
    const photosGrid = document.querySelector('[data-captured-photos]');
    const previewButton = document.querySelector('[data-preview-composition]');
    const finalSection = document.querySelector('[data-final-section]');
    const finalStatus = document.querySelector('[data-final-status]');
    const compositionCanvas = document.querySelector('[data-composition-preview]');
    const saveButton = document.querySelector('[data-save-composition]');
    const downloadLink = document.querySelector('[data-download-composition]');
    const newSessionButton = document.querySelector('[data-new-session]');
    const localStorageStatus = document.querySelector('[data-local-storage-status]');

    let selectedTemplate = templateList.find((template) => template.isDefault) || templateList[0] || null;
    let currentSession = null;
    let capturedImages = new Map();
    let editedImages = new Map();
    let editingConfigs = new Map();
    let photoRecords = new Map();
    let compositionBlob = null;
    let isBusy = false;
    let previewDeviceId = '';

    const photoEditor = new PhotoEditor(
        document.querySelector('[data-photo-editor]'),
        async ({ position, blob, config, isOriginal }) => {
            const photo = photoRecords.get(position);
            if (!photo) throw new Error('Foto sesi tidak ditemukan. Coba ambil ulang foto tersebut.');

            if (isOriginal) {
                if (!editingConfigs.has(position)) return;
                await requestJson(photo.revert_url, { method: 'DELETE' });
                editedImages.delete(position);
                editingConfigs.delete(position);
            } else {
                const formData = new FormData();
                formData.append('edited_image', blob, `edited-${position}.png`);
                formData.append('editing', JSON.stringify(config));
                await requestJson(photo.edit_url, { method: 'POST', body: formData });
                editedImages.set(position, await blobToDataUrl(blob));
                editingConfigs.set(position, config);
            }

            compositionBlob = null;
            finalSection.classList.add('hidden');
            persistLocalMetadata('capturing');
            renderCapturedPhotos();
            captureHint.textContent = `Perubahan foto ${position} tersimpan.`;
        },
    );

    function showError(message) {
        sessionError.textContent = message;
        sessionError.classList.remove('hidden');
    }

    function clearError() {
        sessionError.textContent = '';
        sessionError.classList.add('hidden');
    }

    function setBusy(busy) {
        isBusy = busy;
        captureButton.disabled = busy || !currentSession || currentSession.status === 'completed' || !camera.stream;
        importButton.disabled = busy || !currentSession || currentSession.status === 'completed' || !importPhotoInput.files.length;
        startButton.disabled = busy || !selectedTemplate || Boolean(currentSession);
        saveButton.disabled = busy || !compositionBlob;
        if (currentSession) renderCapturedPhotos();
    }

    function updateCameraRouteStatuses(statuses) {
        const statusLabels = {
            preview_ready: 'Ready',
            disconnected: 'Disconnected',
            unsupported: 'Unsupported',
            experimental: 'Experimental',
            ready: 'Ready',
        };
        Object.entries(statuses).forEach(([route, details]) => {
            const element = document.querySelector(`[data-camera-route="${route}"]`);
            if (element) {
                element.textContent = `${statusLabels[details.status] || details.status}: ${details.detail}`;
            }
        });
    }

    function persistLocalMetadata(status) {
        if (!currentSession) {
            return;
        }

        try {
            const key = 'sora-photobooth.sessions';
            const sessions = JSON.parse(window.localStorage.getItem(key) || '[]')
                .filter((item) => item.id !== currentSession.id);
            sessions.unshift({
                id: currentSession.id,
                template: selectedTemplate.name,
                template_version: selectedTemplate.version,
                photo_count: currentSession.photo_count,
                countdown_seconds: currentSession.countdown_seconds,
                captured_positions: [...capturedImages.keys()].sort((a, b) => a - b),
                edited_positions: [...editedImages.keys()].sort((a, b) => a - b),
                editing: Object.fromEntries(editingConfigs),
                status,
                updated_at: new Date().toISOString(),
            });
            window.localStorage.setItem(key, JSON.stringify(sessions.slice(0, 30)));
            localStorageStatus.textContent = 'Metadata sesi juga tersimpan di penyimpanan browser.';
        } catch (error) {
            localStorageStatus.textContent = 'Metadata sesi gagal ditulis ke penyimpanan browser; file dan data server tetap tersimpan lokal.';
            console.error('Photobooth browser metadata storage failed.', error);
        }
    }

    async function importOriginalPhoto() {
        if (!currentSession || isBusy || !importPhotoInput.files.length) {
            return;
        }

        clearError();
        const position = Number(importPositionInput.value);
        const jpegFile = importPhotoInput.files[0];
        const rawFile = importRawInput.files[0];
        const formData = new FormData();
        formData.append('position', String(position));
        formData.append('photo', jpegFile);
        if (rawFile) {
            formData.append('raw_file', rawFile);
        }

        setBusy(true);
        try {
            const savedPhoto = await requestJson(currentSession.import_url, { method: 'POST', body: formData });
            const dataUrl = await blobToDataUrl(jpegFile);
            capturedImages.set(position, dataUrl);
            editedImages.delete(position);
            editingConfigs.delete(position);
            photoRecords.set(position, savedPhoto);
            delete captureButton.dataset.retakePosition;
            compositionBlob = null;
            finalSection.classList.add('hidden');
            importPhotoInput.value = '';
            importRawInput.value = '';
            persistLocalMetadata('capturing');
            renderCapturedPhotos();
            captureHint.textContent = rawFile
                ? `JPEG asli dan file ARW untuk foto ${position} tersimpan secara lokal.`
                : `JPEG asli foto ${position} tersimpan secara lokal.`;
        } catch (error) {
            showError(error.message);
        } finally {
            setBusy(false);
        }
    }

    async function requestJson(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': root.dataset.csrfToken,
                ...(options.headers || {}),
            },
        });
        const result = await response.json().catch(() => ({}));

        if (!response.ok) {
            const validationMessages = Object.values(result.errors || {}).flat();
            throw new Error(validationMessages[0] || result.message || `Permintaan gagal (${response.status}).`);
        }

        return result;
    }

    function blobToDataUrl(blob) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = () => reject(new Error('Hasil edit tersimpan, tetapi preview gagal dibaca browser.'));
            reader.readAsDataURL(blob);
        });
    }

    async function connectPreview(deviceId = '') {
        if (!navigator.mediaDevices?.getUserMedia) {
            throw new Error('Browser ini tidak menyediakan akses kamera. Gunakan browser terbaru melalui HTTPS atau localhost.');
        }

        await camera.startLivePreview(cameraVideo, deviceId);
        previewDeviceId = deviceId;
        cameraVideo.hidden = false;
        cameraPlaceholder.hidden = true;
        cameraLabel.textContent = 'Preview aktif dari kamera browser';
        cameraStatus.textContent = 'Preview browser aktif. Shutter dan transfer otomatis Sony belum tersedia; impor JPEG manual aktif.';
        updateCameraRouteStatuses(camera.getStatus());

        try {
            const devices = await camera.listPreviewDevices();
            cameraDevice.replaceChildren();
            devices.forEach((device, index) => {
                const option = document.createElement('option');
                option.value = device.deviceId;
                option.textContent = device.label || `Kamera ${index + 1}`;
                cameraDevice.append(option);
            });
            cameraDeviceWrap.hidden = devices.length < 2;
            if (previewDeviceId) {
                cameraDevice.value = previewDeviceId;
            }
        } catch (error) {
            cameraDeviceWrap.hidden = true;
            cameraStatus.textContent = 'Preview aktif, tetapi daftar perangkat kamera tidak dapat dibaca browser.';
            console.error('Photobooth camera device enumeration failed.', error);
        }
    }

    function selectTemplate(templateId) {
        selectedTemplate = templateList.find((template) => String(template.id) === templateId) || null;
        document.querySelectorAll('[data-select-template]').forEach((button) => {
            const selected = button.dataset.templateId === templateId;
            button.setAttribute('aria-pressed', String(selected));
            button.classList.toggle('border-indigo-500', selected);
            button.classList.toggle('bg-indigo-50', selected);
            button.classList.toggle('ring-2', selected);
            button.classList.toggle('ring-indigo-100', selected);
        });
        startButton.disabled = isBusy || !selectedTemplate || Boolean(currentSession);
    }

    function nextPhotoPosition() {
        const count = Number(currentSession?.photo_count || photoCountInput.value);
        for (let position = 1; position <= count; position += 1) {
            if (!capturedImages.has(position)) {
                return position;
            }
        }

        return null;
    }

    function renderCapturedPhotos() {
        photosGrid.replaceChildren();
        const count = Number(currentSession?.photo_count || photoCountInput.value);
        const selectedImportPosition = importPositionInput.value;
        importPositionInput.replaceChildren();

        for (let position = 1; position <= count; position += 1) {
            const importOption = document.createElement('option');
            importOption.value = String(position);
            importOption.textContent = capturedImages.has(position) ? `Slot ${position} · ganti foto` : `Slot ${position} · kosong`;
            importPositionInput.append(importOption);

            const originalUrl = capturedImages.get(position);
            const imageUrl = editedImages.get(position) || originalUrl;
            const card = document.createElement('article');
            card.className = 'overflow-hidden rounded-lg border border-slate-200 bg-white';
            if (imageUrl) {
                const image = document.createElement('img');
                image.src = imageUrl;
                image.alt = `Foto ${position}`;
                image.className = 'aspect-[3/4] w-full bg-slate-100 object-cover';
                card.append(image);

                const actions = document.createElement('div');
                actions.className = 'grid grid-cols-2 gap-1 p-1';
                const editButton = document.createElement('button');
                editButton.type = 'button';
                editButton.disabled = isBusy;
                editButton.className = 'min-h-9 rounded-md bg-amber-50 px-1 text-[10px] font-semibold text-amber-900 disabled:opacity-50';
                editButton.textContent = editedImages.has(position) ? 'Edit lagi' : 'Edit';
                editButton.addEventListener('click', async () => {
                    try {
                        await photoEditor.open(position, originalUrl, editingConfigs.get(position));
                    } catch (error) {
                        showError(error.message);
                    }
                });
                const retakeButton = document.createElement('button');
                retakeButton.type = 'button';
                retakeButton.disabled = isBusy;
                retakeButton.className = 'min-h-9 rounded-md bg-slate-100 px-1 text-[10px] font-semibold text-slate-700 disabled:opacity-50';
                retakeButton.textContent = 'Retake';
                retakeButton.addEventListener('click', () => {
                    captureButton.dataset.retakePosition = String(position);
                    importPositionInput.value = String(position);
                    captureHint.textContent = `Retake foto ${position} dipilih.`;
                    captureButton.textContent = `Retake foto ${position}`;
                    captureButton.disabled = isBusy || !camera.stream;
                });
                actions.append(editButton, retakeButton);
                const rawUrl = photoRecords.get(position)?.raw_url;
                if (rawUrl) {
                    const rawDownload = document.createElement('a');
                    rawDownload.href = rawUrl;
                    rawDownload.className = 'col-span-2 min-h-8 rounded-md bg-slate-50 px-1 py-2 text-center text-[10px] font-semibold text-slate-600';
                    rawDownload.textContent = 'Unduh ARW asli';
                    actions.append(rawDownload);
                }
                card.append(actions);
            } else {
                const label = document.createElement('div');
                label.className = 'flex aspect-[3/4] items-center justify-center px-1 text-[10px] text-slate-400';
                label.textContent = `Foto ${position}`;
                card.append(label);
            }

            photosGrid.append(card);
        }

        const total = capturedImages.size;
        captureProgress.textContent = `${total} / ${count}`;
        photosSection.classList.remove('hidden');
        previewButton.hidden = total !== count;
        captureButton.disabled = isBusy || !currentSession || !camera.stream;
        if ([...importPositionInput.options].some((option) => option.value === selectedImportPosition)) {
            importPositionInput.value = selectedImportPosition;
        } else {
            importPositionInput.value = String(nextPhotoPosition() || 1);
        }

        if (nextPhotoPosition() === null && !captureButton.dataset.retakePosition) {
            captureButton.textContent = 'Pilih foto untuk retake';
            captureButton.disabled = true;
            captureHint.textContent = 'Semua foto sudah diambil. Tekan foto yang ingin diulang atau lihat hasil.';
        } else if (!captureButton.dataset.retakePosition) {
            captureButton.textContent = `Ambil foto ${nextPhotoPosition()}`;
        }
    }

    async function beginSession() {
        clearError();
        if (!selectedTemplate || isBusy || currentSession) {
            return;
        }

        setBusy(true);
        let previewError = null;
        try {
            try {
                await connectPreview(cameraDevice.value || '');
            } catch (error) {
                previewError = error;
                cameraStatus.textContent = 'Preview HDMI/browser tidak tersedia. Sesi tetap dapat memakai impor JPEG manual.';
                cameraLabel.textContent = 'Preview kamera belum tersedia';
                updateCameraRouteStatuses(camera.getStatus());
            }

            currentSession = await requestJson(root.dataset.sessionUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    template_version_id: selectedTemplate.versionId,
                    photo_count: Number(photoCountInput.value),
                    countdown_seconds: Number(countdownInput.value),
                }),
            });
            startButton.hidden = true;
            reconnectButton.hidden = false;
            photoCountInput.disabled = true;
            countdownInput.disabled = true;
            manualImportTools.hidden = false;
            captureHint.textContent = previewError
                ? 'Gunakan shutter kamera secara manual, lalu impor JPEG asli ke slot sesi.'
                : 'Tekan tombol untuk snapshot preview, atau gunakan shutter kamera dan impor JPEG asli.';
            persistLocalMetadata('capturing');
            renderCapturedPhotos();
            captureButton.disabled = !camera.stream;
            if (!previewError) {
                cameraLabel.textContent = `Sesi #${currentSession.id} · ${currentSession.photo_count} foto`;
            }
        } catch (error) {
            showError(error.message);
            if (!currentSession) {
                cameraStatus.textContent = 'Sesi gagal dibuat. Periksa template atau sambungkan kembali.';
            }
        } finally {
            setBusy(false);
        }
    }

    async function capturePhoto() {
        if (!currentSession || currentSession.status === 'completed' || isBusy) {
            return;
        }

        clearError();
        const requestedPosition = Number(captureButton.dataset.retakePosition || nextPhotoPosition());
        if (!requestedPosition) {
            return;
        }

        setBusy(true);
        captureButton.textContent = 'Bersiap...';
        countdownOverlay.classList.remove('hidden');
        countdownOverlay.classList.add('flex');

        try {
            for (let remaining = currentSession.countdown_seconds; remaining > 0; remaining -= 1) {
                countdownOverlay.textContent = String(remaining);
                await new Promise((resolve) => window.setTimeout(resolve, 1000));
            }

            countdownOverlay.textContent = '0';
            const imageBlob = await camera.capturePreviewFrame();
            const formData = new FormData();
            formData.append('position', String(requestedPosition));
            formData.append('photo', imageBlob, `capture-${requestedPosition}.jpg`);
            const savedPhoto = await requestJson(currentSession.photos_url, { method: 'POST', body: formData });

            const dataUrl = await new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = () => resolve(reader.result);
                reader.onerror = () => reject(new Error('Snapshot tersimpan, tetapi preview foto gagal dibaca browser.'));
                reader.readAsDataURL(imageBlob);
            });
            capturedImages.set(requestedPosition, dataUrl);
            editedImages.delete(requestedPosition);
            editingConfigs.delete(requestedPosition);
            photoRecords.set(requestedPosition, savedPhoto);
            delete captureButton.dataset.retakePosition;
            compositionBlob = null;
            finalSection.classList.add('hidden');
            persistLocalMetadata('capturing');
            renderCapturedPhotos();
            captureHint.textContent = `Foto ${requestedPosition} tersimpan.`;
        } catch (error) {
            showError(error.message);
        } finally {
            countdownOverlay.classList.add('hidden');
            countdownOverlay.classList.remove('flex');
            setBusy(false);
            renderCapturedPhotos();
        }
    }

    function loadImage(source) {
        return new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('Overlay template atau foto gagal dimuat untuk komposisi.'));
            image.src = source;
        });
    }

    function resolvePhotoSlots(template, width, height, count) {
        const pngPhotoSlots = template.design?.canvas?.photo_slots;
        const normalizedSlots = Array.isArray(pngPhotoSlots)
            ? pngPhotoSlots.map((slot) => {
                const x = Number(slot.x);
                const y = Number(slot.y);
                const slotWidth = Number(slot.width);
                const slotHeight = Number(slot.height);

                if (
                    ![x, y, slotWidth, slotHeight].every(Number.isFinite)
                    || x < 0
                    || y < 0
                    || slotWidth <= 0
                    || slotHeight <= 0
                    || x + slotWidth > 1.000001
                    || y + slotHeight > 1.000001
                ) {
                    return null;
                }

                return {
                    x: x * width,
                    y: y * height,
                    width: slotWidth * width,
                    height: slotHeight * height,
                };
            }).filter(Boolean)
            : [];
        if (normalizedSlots.length >= count) {
            return { slots: normalizedSlots.slice(0, count), layout: 'template-photo-slots' };
        }

        const elements = template.design?.elements || [];
        const slots = elements
            .filter((element) => element.element_type === 'photo_slot')
            .sort((a, b) => (a.layer_order || 0) - (b.layer_order || 0))
            .map((element) => {
                const config = element.config || {};
                const x = Number(config.x ?? config.left);
                const y = Number(config.y ?? config.top);
                const slotWidth = Number(config.width ?? config.w);
                const slotHeight = Number(config.height ?? config.h);
                if (![x, y, slotWidth, slotHeight].every(Number.isFinite) || slotWidth <= 0 || slotHeight <= 0) {
                    return null;
                }

                const normalized = Math.max(x, y, slotWidth, slotHeight) <= 1;
                return {
                    x: normalized ? x * width : x,
                    y: normalized ? y * height : y,
                    width: normalized ? slotWidth * width : slotWidth,
                    height: normalized ? slotHeight * height : slotHeight,
                };
            })
            .filter(Boolean);

        if (slots.length >= count) {
            return { slots: slots.slice(0, count), layout: 'template-photo-slots' };
        }

        const margin = Math.round(width * 0.08);
        const gap = Math.max(8, Math.round(height * 0.012));
        const slotHeight = (height - margin * 2 - gap * (count - 1)) / count;

        return {
            slots: Array.from({ length: count }, (_, index) => ({
                x: margin,
                y: margin + index * (slotHeight + gap),
                width: width - margin * 2,
                height: slotHeight,
            })),
            layout: 'vertical-even-slots',
        };
    }

    function drawCover(context, image, slot) {
        const scale = Math.max(slot.width / image.width, slot.height / image.height);
        const width = image.width * scale;
        const height = image.height * scale;
        context.save();
        context.beginPath();
        context.rect(slot.x, slot.y, slot.width, slot.height);
        context.clip();
        context.drawImage(image, slot.x + (slot.width - width) / 2, slot.y + (slot.height - height) / 2, width, height);
        context.restore();
    }

    async function buildComposition() {
        if (capturedImages.size !== currentSession.photo_count) {
            throw new Error('Ambil semua foto sebelum membuat preview hasil.');
        }

        const overlay = await loadImage(selectedTemplate.overlayUrl);
        const width = overlay.naturalWidth;
        const height = overlay.naturalHeight;
        if (!width || !height || width > 6000 || height > 6000) {
            throw new Error('Ukuran overlay PNG tidak didukung untuk komposisi.');
        }

        const { slots, layout } = resolvePhotoSlots(selectedTemplate, width, height, currentSession.photo_count);
        const context = compositionCanvas.getContext('2d');
        compositionCanvas.width = width;
        compositionCanvas.height = height;

        for (let index = 0; index < currentSession.photo_count; index += 1) {
            const photo = await loadImage(editedImages.get(index + 1) || capturedImages.get(index + 1));
            drawCover(context, photo, slots[index]);
        }
        context.drawImage(overlay, 0, 0, width, height);

        compositionBlob = await new Promise((resolve) => compositionCanvas.toBlob(resolve, 'image/png'));
        if (!compositionBlob) {
            throw new Error('Browser gagal membuat file komposisi PNG.');
        }

        finalSection.classList.remove('hidden');
        finalStatus.textContent = 'Preview siap. Periksa hasil sebelum menyimpan.';
        saveButton.hidden = false;
        saveButton.disabled = false;
        downloadLink.hidden = true;
        return { width, height, layout };
    }

    async function previewComposition() {
        clearError();
        setBusy(true);
        try {
            const dimensions = await buildComposition();
            compositionCanvas.dataset.layout = dimensions.layout;
        } catch (error) {
            showError(error.message);
        } finally {
            setBusy(false);
        }
    }

    async function saveComposition() {
        if (!currentSession || !compositionBlob || isBusy) {
            return;
        }

        clearError();
        setBusy(true);
        try {
            const formData = new FormData();
            formData.append('composition', compositionBlob, 'photostrip.png');
            formData.append('metadata[width]', String(compositionCanvas.width));
            formData.append('metadata[height]', String(compositionCanvas.height));
            formData.append('metadata[layout]', compositionCanvas.dataset.layout || 'vertical-even-slots');
            formData.append('metadata[source]', 'html-canvas');
            const result = await requestJson(currentSession.complete_url, { method: 'POST', body: formData });

            currentSession.status = result.status;
            finalStatus.textContent = 'Photostrip tersimpan di database dan penyimpanan lokal.';
            saveButton.hidden = true;
            downloadLink.href = result.download_url;
            downloadLink.hidden = false;
            newSessionButton.hidden = false;
            captureButton.disabled = true;
            captureHint.textContent = 'Sesi selesai. Foto dan hasil akhir sudah tersimpan.';
            persistLocalMetadata('completed');
        } catch (error) {
            showError(error.message);
        } finally {
            setBusy(false);
        }
    }

    document.querySelectorAll('[data-select-template]').forEach((button) => {
        button.addEventListener('click', () => selectTemplate(button.dataset.templateId));
    });

    if (selectedTemplate) {
        selectTemplate(String(selectedTemplate.id));
    }

    startButton.addEventListener('click', beginSession);
    captureButton.addEventListener('click', capturePhoto);
    importButton.addEventListener('click', importOriginalPhoto);
    importPhotoInput.addEventListener('change', () => {
        importButton.disabled = isBusy || !currentSession || !importPhotoInput.files.length;
    });
    previewButton.addEventListener('click', previewComposition);
    saveButton.addEventListener('click', saveComposition);
    newSessionButton.addEventListener('click', () => window.location.reload());

    reconnectButton.addEventListener('click', async () => {
        clearError();
        try {
            await connectPreview(cameraDevice.value || previewDeviceId);
            captureButton.disabled = isBusy || !currentSession || currentSession.status === 'completed';
            if (currentSession) {
                captureHint.textContent = 'Preview aktif. Anda dapat mengambil snapshot preview atau mengimpor JPEG asli.';
            }
        } catch (error) {
            cameraStatus.textContent = 'Kamera belum terhubung. Periksa perangkat dan izin browser.';
            updateCameraRouteStatuses(camera.getStatus());
            showError(error.message);
        }
    });

    cameraDevice.addEventListener('change', () => {
        if (cameraDevice.value !== previewDeviceId) {
            reconnectButton.textContent = 'Ganti kamera';
        }
    });

    compositionCanvas.addEventListener('contextmenu', (event) => event.preventDefault());
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && camera.stream) {
            camera.stopLivePreview();
            cameraVideo.hidden = true;
            cameraPlaceholder.hidden = false;
            captureButton.disabled = true;
            cameraStatus.textContent = 'Preview dihentikan saat halaman tidak aktif. Hubungkan kamera kembali untuk melanjutkan.';
            updateCameraRouteStatuses(camera.getStatus());
        }
    });

    window.addEventListener('beforeunload', () => camera.stopLivePreview());
}
