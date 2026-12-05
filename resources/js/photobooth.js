import { CameraBridge } from './camera-bridge';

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
    let compositionBlob = null;
    let isBusy = false;
    let previewDeviceId = '';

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
        captureButton.disabled = busy || !currentSession || currentSession.status === 'completed';
        startButton.disabled = busy || !selectedTemplate || Boolean(currentSession);
        saveButton.disabled = busy || !compositionBlob;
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

    async function connectPreview(deviceId = '') {
        if (!navigator.mediaDevices?.getUserMedia) {
            throw new Error('Browser ini tidak menyediakan akses kamera. Gunakan browser terbaru melalui HTTPS atau localhost.');
        }

        await camera.startLivePreview(cameraVideo, deviceId);
        previewDeviceId = deviceId;
        cameraVideo.hidden = false;
        cameraPlaceholder.hidden = true;
        cameraLabel.textContent = 'Preview aktif dari kamera browser';
        cameraStatus.textContent = 'Preview browser aktif. Remote shutter dan transfer file Sony tetap belum tersedia.';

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

        for (let position = 1; position <= count; position += 1) {
            const imageUrl = capturedImages.get(position);
            const button = document.createElement('button');
            button.type = 'button';
            button.disabled = !imageUrl || isBusy;
            button.className = 'relative aspect-[3/4] overflow-hidden rounded-lg border border-slate-200 bg-slate-100 disabled:cursor-default';
            button.setAttribute('aria-label', imageUrl ? `Retake foto ${position}` : `Foto ${position} belum diambil`);

            if (imageUrl) {
                const image = document.createElement('img');
                image.src = imageUrl;
                image.alt = `Foto ${position}`;
                image.className = 'h-full w-full object-cover';
                button.append(image);
                button.addEventListener('click', () => {
                    captureButton.dataset.retakePosition = String(position);
                    captureHint.textContent = `Retake foto ${position} dipilih.`;
                    captureButton.textContent = `Retake foto ${position}`;
                    captureButton.disabled = isBusy;
                });
            } else {
                const label = document.createElement('span');
                label.className = 'flex h-full items-center justify-center px-1 text-[10px] text-slate-400';
                label.textContent = `Foto ${position}`;
                button.append(label);
            }

            photosGrid.append(button);
        }

        const total = capturedImages.size;
        captureProgress.textContent = `${total} / ${count}`;
        photosSection.classList.remove('hidden');
        previewButton.hidden = total !== count;
        captureButton.disabled = isBusy || !currentSession;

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
        try {
            await connectPreview(cameraDevice.value || '');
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
            captureHint.textContent = 'Tekan tombol untuk memulai countdown dan mengambil foto berurutan.';
            persistLocalMetadata('capturing');
            renderCapturedPhotos();
            captureButton.disabled = false;
            cameraLabel.textContent = `Sesi #${currentSession.id} · ${currentSession.photo_count} foto`;
        } catch (error) {
            showError(error.message);
            if (!currentSession) {
                cameraStatus.textContent = 'Kamera belum terhubung. Periksa izin browser atau sambungkan perangkat kamera.';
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
            await requestJson(currentSession.photos_url, { method: 'POST', body: formData });

            const dataUrl = await new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = () => resolve(reader.result);
                reader.onerror = () => reject(new Error('Snapshot tersimpan, tetapi preview foto gagal dibaca browser.'));
                reader.readAsDataURL(imageBlob);
            });
            capturedImages.set(requestedPosition, dataUrl);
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
            const photo = await loadImage(capturedImages.get(index + 1));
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
    previewButton.addEventListener('click', previewComposition);
    saveButton.addEventListener('click', saveComposition);
    newSessionButton.addEventListener('click', () => window.location.reload());

    reconnectButton.addEventListener('click', async () => {
        clearError();
        try {
            await connectPreview(cameraDevice.value || previewDeviceId);
        } catch (error) {
            cameraStatus.textContent = 'Kamera belum terhubung. Periksa perangkat dan izin browser.';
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
            cameraStatus.textContent = 'Preview dihentikan saat halaman tidak aktif. Hubungkan kamera kembali untuk melanjutkan.';
        }
    });

    window.addEventListener('beforeunload', () => camera.stopLivePreview());
}
