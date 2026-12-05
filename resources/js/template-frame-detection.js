const form = document.querySelector('[data-template-frame-editor]');

if (form) {
    const fileInput = form.querySelector('[data-png-input]');
    const preview = form.querySelector('[data-frame-preview]');
    const previewImage = form.querySelector('[data-frame-preview-image]');
    const overlay = form.querySelector('[data-frame-overlay]');
    const emptyState = form.querySelector('[data-frame-empty]');
    const status = form.querySelector('[data-frame-status]');
    const list = form.querySelector('[data-frame-list]');
    const addButton = form.querySelector('[data-frame-add]');
    const redetectButton = form.querySelector('[data-frame-redetect]');
    const confirmButton = form.querySelector('[data-frame-confirm]');
    const slotsInput = form.querySelector('[data-frame-slots-input]');
    const confirmedInput = form.querySelector('[data-frame-confirmed]');
    const submitButton = form.querySelector('button[type="submit"]');
    const token = form.querySelector('input[name="_token"]')?.value || '';

    let slots = parseSlots(slotsInput.value);
    let imageWidth = Number(overlay.viewBox.baseVal.width) || 400;
    let imageHeight = Number(overlay.viewBox.baseVal.height) || 1200;
    let hasImage = Boolean(previewImage.getAttribute('src')) && !previewImage.hidden;
    let selectedIndex = slots.length > 0 ? 0 : -1;
    let slotsTouched = false;
    let busy = false;
    let objectUrl = null;
    let pointerAction = null;

    function parseSlots(value) {
        try {
            const parsed = JSON.parse(value || '[]');
            return Array.isArray(parsed) ? parsed.filter(isValidSlot).map((slot) => ({ ...slot })) : [];
        } catch {
            return [];
        }
    }

    function isValidSlot(slot) {
        return slot && ['x', 'y', 'width', 'height'].every((key) => Number.isFinite(Number(slot[key])));
    }

    function clampSlot(slot) {
        const width = Math.min(1, Math.max(0.02, Number(slot.width)));
        const height = Math.min(1, Math.max(0.02, Number(slot.height)));
        const x = Math.min(1 - width, Math.max(0, Number(slot.x)));
        const y = Math.min(1 - height, Math.max(0, Number(slot.y)));

        return { x, y, width, height };
    }

    function setStatus(message, tone = 'neutral') {
        status.textContent = message;
        status.className = 'mt-3 rounded-xl px-3 py-2.5 text-xs leading-5';
        status.classList.add(
            tone === 'error' ? 'bg-rose-50' : tone === 'success' ? 'bg-emerald-50' : 'bg-slate-50',
            tone === 'error' ? 'text-rose-700' : tone === 'success' ? 'text-emerald-800' : 'text-slate-600',
        );
    }

    function saveSlots() {
        slotsInput.value = JSON.stringify(slots);
        confirmedInput.value = '0';
        render();
        updateButtons();
    }

    function render() {
        overlay.replaceChildren();
        overlay.setAttribute('viewBox', `0 0 ${imageWidth} ${imageHeight}`);
        overlay.hidden = !hasImage;
        previewImage.hidden = !hasImage;
        if (emptyState) {
            emptyState.classList.toggle('hidden', hasImage);
            emptyState.classList.toggle('flex', !hasImage);
        }

        slots.forEach((value, index) => {
            const slot = clampSlot(value);
            slots[index] = slot;
            const x = slot.x * imageWidth;
            const y = slot.y * imageHeight;
            const width = slot.width * imageWidth;
            const height = slot.height * imageHeight;
            const selected = index === selectedIndex;

            const rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
            rect.setAttribute('x', String(x));
            rect.setAttribute('y', String(y));
            rect.setAttribute('width', String(width));
            rect.setAttribute('height', String(height));
            rect.setAttribute('fill', selected ? 'rgba(245, 158, 11, 0.2)' : 'rgba(245, 158, 11, 0.1)');
            rect.setAttribute('stroke', selected ? '#f59e0b' : '#fbbf24');
            rect.setAttribute('stroke-width', '3');
            rect.setAttribute('vector-effect', 'non-scaling-stroke');
            rect.setAttribute('data-frame-rect', String(index));
            rect.setAttribute('data-frame-action', 'move');
            rect.setAttribute('tabindex', '0');
            rect.setAttribute('role', 'button');
            rect.setAttribute('aria-label', `Frame ${index + 1}; tarik untuk menggeser`);
            overlay.append(rect);

            const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
            label.setAttribute('x', String(x + 6));
            label.setAttribute('y', String(y + 23));
            label.setAttribute('fill', '#ffffff');
            label.setAttribute('stroke', '#17243f');
            label.setAttribute('stroke-width', '3');
            label.setAttribute('paint-order', 'stroke');
            label.setAttribute('font-size', String(Math.max(16, imageWidth * 0.045)));
            label.setAttribute('font-weight', '700');
            label.setAttribute('pointer-events', 'none');
            label.textContent = String(index + 1);
            overlay.append(label);

            const handle = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
            const handleSize = Math.max(14, Math.min(imageWidth, imageHeight) * 0.035);
            handle.setAttribute('x', String(x + width - handleSize / 2));
            handle.setAttribute('y', String(y + height - handleSize / 2));
            handle.setAttribute('width', String(handleSize));
            handle.setAttribute('height', String(handleSize));
            handle.setAttribute('rx', '3');
            handle.setAttribute('fill', '#f59e0b');
            handle.setAttribute('stroke', '#ffffff');
            handle.setAttribute('stroke-width', '2');
            handle.setAttribute('vector-effect', 'non-scaling-stroke');
            handle.setAttribute('data-frame-rect', String(index));
            handle.setAttribute('data-frame-action', 'resize');
            handle.setAttribute('aria-label', `Ubah ukuran frame ${index + 1}`);
            overlay.append(handle);
        });

        renderList();
        slotsInput.value = JSON.stringify(slots);
    }

    function renderList() {
        list.replaceChildren();

        slots.forEach((slot, index) => {
            const row = document.createElement('div');
            row.className = `flex flex-wrap items-center gap-2 rounded-xl border px-3 py-2 ${index === selectedIndex ? 'border-amber-300 bg-amber-50/60' : 'border-slate-200'}`;

            const select = document.createElement('button');
            select.type = 'button';
            select.className = 'mr-auto min-h-8 text-left text-xs font-semibold text-slate-800';
            select.textContent = `Frame ${index + 1} · X ${formatPercent(slot.x)}, Y ${formatPercent(slot.y)}, ${formatPercent(slot.width)} × ${formatPercent(slot.height)}`;
            select.addEventListener('click', () => {
                selectedIndex = index;
                render();
            });
            row.append(select);

            const up = createListButton('↑', `Pindahkan frame ${index + 1} ke atas`, () => reorder(index, index - 1));
            const down = createListButton('↓', `Pindahkan frame ${index + 1} ke bawah`, () => reorder(index, index + 1));
            const remove = createListButton('Hapus', `Hapus frame ${index + 1}`, () => {
                slots.splice(index, 1);
                selectedIndex = Math.min(index, slots.length - 1);
                slotsTouched = true;
                saveSlots();
                setStatus('Frame dihapus. Tambahkan atau koreksi frame, lalu konfirmasi konfigurasi sebelum menyimpan.');
            });
            up.disabled = index === 0;
            down.disabled = index === slots.length - 1;
            row.append(up, down, remove);
            list.append(row);
        });
    }

    function createListButton(label, accessibleName, callback) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'min-h-8 rounded-lg border border-slate-200 px-2.5 text-[11px] font-semibold text-slate-600 hover:bg-white disabled:opacity-40';
        button.textContent = label;
        button.setAttribute('aria-label', accessibleName);
        button.addEventListener('click', callback);
        return button;
    }

    function formatPercent(value) {
        return `${(Number(value) * 100).toFixed(1)}%`;
    }

    function updateButtons() {
        addButton.disabled = !hasImage || busy;
        redetectButton.disabled = !hasImage || busy;
        confirmButton.disabled = slots.length === 0 || busy;
        if (submitButton) {
            submitButton.disabled = busy || form.dataset.categoriesEmpty === 'true';
        }
    }

    function reorder(from, to) {
        if (to < 0 || to >= slots.length) {
            return;
        }

        const [slot] = slots.splice(from, 1);
        slots.splice(to, 0, slot);
        selectedIndex = to;
        slotsTouched = true;
        saveSlots();
        setStatus('Urutan frame diperbarui. Konfirmasi konfigurasi sebelum menyimpan.');
    }

    function updateImageDimensions(width, height) {
        imageWidth = width;
        imageHeight = height;
        preview.style.aspectRatio = `${width} / ${height}`;
        overlay.setAttribute('viewBox', `0 0 ${width} ${height}`);
        hasImage = true;
        render();
        updateButtons();
    }

    async function detectSelectedFile() {
        const png = fileInput.files?.[0];
        if (!png && !hasImage) {
            setStatus('Pilih file PNG terlebih dahulu untuk menjalankan deteksi ulang.', 'error');
            return;
        }

        busy = true;
        updateButtons();
        setStatus('Menganalisis transparansi PNG…');
        try {
            const body = new FormData();
            if (png) {
                body.append('png', png);
            }
            const response = await fetch(form.dataset.detectionUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body,
            });
            const result = await response.json();

            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0] || 'PNG tidak dapat dianalisis.';
                throw new Error(message);
            }

            updateImageDimensions(Number(result.width), Number(result.height));
            slots = Array.isArray(result.slots) ? result.slots.filter(isValidSlot).map(clampSlot) : [];
            selectedIndex = slots.length > 0 ? 0 : -1;
            slotsTouched = true;
            confirmedInput.value = '0';
            slotsInput.value = JSON.stringify(slots);
            render();

            const confidence = Math.round(Number(result.confidence || 0) * 100);
            const message = `${result.message} Keyakinan: ${confidence}%.`;
            setStatus(message, result.detected ? 'success' : 'neutral');
        } catch (error) {
            setStatus(error instanceof Error ? error.message : 'Analisis PNG gagal.', 'error');
        } finally {
            busy = false;
            updateButtons();
        }
    }

    fileInput?.addEventListener('change', () => {
        const png = fileInput.files?.[0];
        if (!png) {
            return;
        }

        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
        }
        objectUrl = URL.createObjectURL(png);
        previewImage.src = objectUrl;
        previewImage.hidden = false;
        slots = [];
        selectedIndex = -1;
        slotsTouched = true;
        confirmedInput.value = '0';
        slotsInput.value = '[]';
        setStatus('Memuat pratinjau PNG…');
        previewImage.onload = () => {
            updateImageDimensions(previewImage.naturalWidth, previewImage.naturalHeight);
            detectSelectedFile();
        };
        previewImage.onerror = () => setStatus('Pratinjau PNG tidak dapat dibuka oleh browser.', 'error');
    });

    addButton.addEventListener('click', () => {
        const portrait = imageHeight >= imageWidth;
        const width = portrait ? 0.78 : Math.min(0.18, 0.78);
        const height = portrait ? Math.min(0.15, 0.78) : 0.78;
        const offset = slots.length;
        const x = portrait ? 0.11 : Math.min(0.08 + offset * 0.15, 1 - width);
        const y = portrait ? Math.min(0.08 + offset * 0.15, 1 - height) : 0.11;
        slots.push({ x, y, width, height });
        selectedIndex = slots.length - 1;
        slotsTouched = true;
        saveSlots();
        setStatus('Frame manual ditambahkan. Geser atau ubah ukurannya, lalu konfirmasi konfigurasi.');
    });

    redetectButton.addEventListener('click', detectSelectedFile);

    confirmButton.addEventListener('click', () => {
        if (slots.length === 0) {
            return;
        }

        confirmedInput.value = '1';
        slotsInput.value = JSON.stringify(slots);
        setStatus(`${slots.length} frame dikonfirmasi dan akan disimpan bersama versi template ini.`, 'success');
    });

    overlay.addEventListener('pointerdown', (event) => {
        const target = event.target.closest('[data-frame-rect]');
        if (!target || busy) {
            return;
        }

        const index = Number(target.dataset.frameRect);
        const slot = slots[index];
        if (!slot) {
            return;
        }

        selectedIndex = index;
        const bounds = overlay.getBoundingClientRect();
        pointerAction = {
            index,
            action: target.dataset.frameAction,
            startX: (event.clientX - bounds.left) / bounds.width,
            startY: (event.clientY - bounds.top) / bounds.height,
            slot: { ...slot },
        };
        overlay.setPointerCapture(event.pointerId);
        event.preventDefault();
    });

    overlay.addEventListener('pointermove', (event) => {
        if (!pointerAction) {
            return;
        }

        const bounds = overlay.getBoundingClientRect();
        const x = (event.clientX - bounds.left) / bounds.width;
        const y = (event.clientY - bounds.top) / bounds.height;
        const deltaX = x - pointerAction.startX;
        const deltaY = y - pointerAction.startY;
        const initial = pointerAction.slot;

        if (pointerAction.action === 'resize') {
            const right = Math.min(1, initial.x + initial.width + deltaX);
            const bottom = Math.min(1, initial.y + initial.height + deltaY);
            slots[pointerAction.index] = {
                ...initial,
                width: Math.max(0.02, right - initial.x),
                height: Math.max(0.02, bottom - initial.y),
            };
        } else {
            slots[pointerAction.index] = {
                ...initial,
                x: Math.min(1 - initial.width, Math.max(0, initial.x + deltaX)),
                y: Math.min(1 - initial.height, Math.max(0, initial.y + deltaY)),
            };
        }

        slots[pointerAction.index] = clampSlot(slots[pointerAction.index]);
        slotsInput.value = JSON.stringify(slots);
        confirmedInput.value = '0';
        slotsTouched = true;
        render();
        overlay.setPointerCapture(event.pointerId);
    });

    overlay.addEventListener('pointerup', () => {
        if (!pointerAction) {
            return;
        }

        pointerAction = null;
        render();
        setStatus('Posisi atau ukuran frame diperbarui. Konfirmasi konfigurasi sebelum menyimpan.');
    });

    overlay.addEventListener('pointercancel', () => {
        pointerAction = null;
    });

    form.addEventListener('submit', (event) => {
        if ((fileInput.files?.length || slotsTouched) && slots.length === 0) {
            event.preventDefault();
            setStatus('Tambahkan minimal satu frame sebelum menyimpan konfigurasi.', 'error');
            addButton.focus();
            return;
        }

        if ((fileInput.files?.length || slotsTouched) && confirmedInput.value !== '1') {
            event.preventDefault();
            setStatus('Konfirmasi konfigurasi frame sebelum menyimpan template.', 'error');
            confirmButton.focus();
        }
    });

    slotsInput.value = JSON.stringify(slots);
    render();
    updateButtons();
}
