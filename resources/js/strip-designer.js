const root = document.querySelector('[data-strip-designer]');

if (root) {
    const canvasElement = document.querySelector('[data-editor-canvas]');
    const canvasWrap = document.querySelector('[data-canvas-wrap]');
    const viewport = document.querySelector('[data-canvas-viewport]');
    const initialData = JSON.parse(document.querySelector('[data-initial-design]')?.textContent || '{}');
    const imageInput = document.querySelector('[data-image-input]');
    const backgroundInput = document.querySelector('[data-background-input]');
    const errorBox = document.querySelector('[data-designer-error]');
    const saveButton = document.querySelector('[data-save-design]');
    const saveSpinner = document.querySelector('[data-save-spinner]');
    const saveLabel = document.querySelector('[data-save-label]');
    const previewDialog = document.querySelector('[data-designer-preview]');
    const previewCanvas = document.querySelector('[data-preview-canvas]');
    const imageCache = new Map();
    const pendingFiles = new Map();
    const objectUrls = new Set();

    let design = normalizeDesign(initialData);
    let selectedId = null;
    let zoom = 0.38;
    let isSaving = false;
    let history = [clone(design)];
    let historyIndex = 0;
    let pointerAction = null;
    let errorTimeout = null;

    function clone(value) {
        return JSON.parse(JSON.stringify(value));
    }

    function randomId() {
        return typeof crypto.randomUUID === 'function'
            ? crypto.randomUUID()
            : Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    function normalizeDesign(value) {
        const canvas = value.canvas || {};

        return {
            name: value.name || '',
            description: value.description || '',
            category_id: value.category_id || '',
            canvas: {
                width: Number(canvas.width) || 600,
                height: Number(canvas.height) || 1800,
                resolution: Number(canvas.resolution) || 300,
                background_color: canvas.background_color || '#ffffff',
                background_image_asset_id: canvas.background_image_asset_id || null,
                background_image_token: canvas.background_image_token || null,
                background_image_url: canvas.background_image_url || null,
            },
            elements: (value.elements || []).map((element, index) => ({
                id: `element-${crypto.randomUUID()}`,
                element_type: element.element_type,
                name: element.name || '',
                layer_order: Number(element.layer_order ?? index),
                asset_id: element.asset_id || null,
                asset_token: element.asset_token || null,
                asset_url: element.asset_url || null,
                config: {
                    x: 0,
                    y: 0,
                    width: 180,
                    height: 180,
                    rotation: 0,
                    hidden: false,
                    locked: false,
                    fill_color: '#e8ecf3',
                    stroke_color: '#ffffff',
                    stroke_width: 4,
                    radius: 8,
                    text: '',
                    font_family: 'Arial',
                    font_size: 48,
                    align: 'center',
                    bold: false,
                    italic: false,
                    shape: 'rectangle',
                    ...(element.config || {}),
                },
            })),
        };
    }

    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
        window.clearTimeout(errorTimeout);
        errorTimeout = window.setTimeout(() => {
            errorBox.hidden = true;
        }, 7000);
    }

    function recordHistory(previous) {
        if (JSON.stringify(previous) === JSON.stringify(design)) {
            return;
        }

        history = history.slice(0, historyIndex + 1);
        history.push(clone(design));
        if (history.length > 60) {
            history.shift();
        }
        historyIndex = history.length - 1;
        updateHistoryButtons();
    }

    function updateHistoryButtons() {
        document.querySelector('[data-undo]').disabled = historyIndex <= 0;
        document.querySelector('[data-redo]').disabled = historyIndex >= history.length - 1;
    }

    function updateZoom() {
        const scale = Math.max(0.08, Math.min(2, zoom));
        zoom = scale;
        canvasElement.style.width = `${Math.round(design.canvas.width * zoom)}px`;
        canvasElement.style.height = `${Math.round(design.canvas.height * zoom)}px`;
        document.querySelector('[data-zoom-label]').textContent = `${Math.round(zoom * 100)}%`;
        document.querySelector('[data-canvas-dimensions]').textContent =
            `${design.canvas.width} × ${design.canvas.height} px · ${design.canvas.resolution} DPI`;
    }

    function fitCanvas() {
        const availableWidth = Math.max(160, viewport.clientWidth - 64);
        const availableHeight = Math.max(220, viewport.clientHeight - 64);
        zoom = Math.min(availableWidth / design.canvas.width, availableHeight / design.canvas.height, 1);
        updateZoom();
    }

    function backgroundSource() {
        if (design.canvas.background_image_token) {
            return pendingFiles.get(design.canvas.background_image_token)?.url || null;
        }

        return design.canvas.background_image_url;
    }

    function elementSource(element) {
        if (element.asset_token) {
            return pendingFiles.get(element.asset_token)?.url || null;
        }

        return element.asset_url;
    }

    function loadImage(source) {
        if (!source) {
            return Promise.resolve(null);
        }
        if (imageCache.has(source)) {
            return imageCache.get(source);
        }

        const promise = new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => {
                imageCache.delete(source);
                reject(new Error('Gambar aset tidak dapat dimuat. Periksa file lokal atau unggah ulang.'));
            };
            image.src = source;
        });
        imageCache.set(source, promise);

        return promise;
    }

    function roundedPath(context, x, y, width, height, radius) {
        const r = Math.max(0, Math.min(radius, width / 2, height / 2));
        context.beginPath();
        context.moveTo(x + r, y);
        context.lineTo(x + width - r, y);
        context.quadraticCurveTo(x + width, y, x + width, y + r);
        context.lineTo(x + width, y + height - r);
        context.quadraticCurveTo(x + width, y + height, x + width - r, y + height);
        context.lineTo(x + r, y + height);
        context.quadraticCurveTo(x, y + height, x, y + height - r);
        context.lineTo(x, y + r);
        context.quadraticCurveTo(x, y, x + r, y);
        context.closePath();
    }

    function drawImageCover(context, image, x, y, width, height) {
        const scale = Math.max(width / image.width, height / image.height);
        const drawWidth = image.width * scale;
        const drawHeight = image.height * scale;
        context.drawImage(
            image,
            x + (width - drawWidth) / 2,
            y + (height - drawHeight) / 2,
            drawWidth,
            drawHeight,
        );
    }

    function wrapText(context, text, maxWidth) {
        const lines = [];
        String(text).split('\n').forEach((paragraph) => {
            let line = '';
            paragraph.split(/\s+/).forEach((word) => {
                const next = line ? `${line} ${word}` : word;
                if (line && context.measureText(next).width > maxWidth) {
                    lines.push(line);
                    line = word;
                } else {
                    line = next;
                }
            });
            lines.push(line);
        });

        return lines;
    }

    async function drawElement(context, element, outputMode) {
        const config = element.config;
        const width = Number(config.width);
        const height = Number(config.height);
        const centerX = Number(config.x) + width / 2;
        const centerY = Number(config.y) + height / 2;
        const rotation = Number(config.rotation || 0) * Math.PI / 180;

        context.save();
        context.translate(centerX, centerY);
        context.rotate(rotation);
        context.translate(-width / 2, -height / 2);

        if (element.element_type === 'photo_slot') {
            const radius = Number(config.radius || 0);
            if (outputMode) {
                context.save();
                context.globalCompositeOperation = 'destination-out';
                roundedPath(context, 0, 0, width, height, radius);
                context.fill();
                context.restore();
            } else {
                context.fillStyle = config.fill_color || '#e8ecf3';
                roundedPath(context, 0, 0, width, height, radius);
                context.fill();
                context.save();
                roundedPath(context, 0, 0, width, height, radius);
                context.clip();
                context.fillStyle = 'rgba(255,255,255,.55)';
                context.font = `600 ${Math.max(12, Math.min(24, width / 10))}px Arial`;
                context.textAlign = 'center';
                context.textBaseline = 'middle';
                context.fillText('PHOTO SLOT', width / 2, height / 2, width - 12);
                context.restore();
            }

            if (Number(config.stroke_width) > 0) {
                context.lineWidth = Number(config.stroke_width);
                context.strokeStyle = config.stroke_color || '#ffffff';
                roundedPath(
                    context,
                    context.lineWidth / 2,
                    context.lineWidth / 2,
                    width - context.lineWidth,
                    height - context.lineWidth,
                    Math.max(0, radius - context.lineWidth / 2),
                );
                context.stroke();
            }
        } else if (element.element_type === 'text') {
            const style = config.italic ? 'italic ' : '';
            const weight = config.bold ? '700 ' : '400 ';
            const fontSize = Number(config.font_size || 48);
            context.fillStyle = config.fill_color || '#17243f';
            context.font = `${style}${weight}${fontSize}px "${config.font_family || 'Arial'}"`;
            context.textAlign = config.align || 'left';
            context.textBaseline = 'top';
            const anchorX = config.align === 'left' ? 0 : config.align === 'right' ? width : width / 2;
            const lines = wrapText(context, config.text || '', width);
            lines.forEach((line, index) => {
                context.fillText(line, anchorX, index * fontSize * 1.2, width);
            });
        } else if (element.element_type === 'shape') {
            context.fillStyle = config.fill_color || '#dbe3ee';
            context.strokeStyle = config.stroke_color || '#17243f';
            context.lineWidth = Number(config.stroke_width || 0);
            if (config.shape === 'ellipse') {
                context.beginPath();
                context.ellipse(width / 2, height / 2, width / 2, height / 2, 0, 0, Math.PI * 2);
                context.fill();
                if (context.lineWidth) context.stroke();
            } else if (config.shape === 'line') {
                context.beginPath();
                context.moveTo(0, height / 2);
                context.lineTo(width, height / 2);
                context.strokeStyle = config.stroke_color || config.fill_color || '#17243f';
                context.lineWidth = Math.max(1, Number(config.stroke_width || 3));
                context.stroke();
            } else {
                roundedPath(context, 0, 0, width, height, Number(config.radius || 0));
                context.fill();
                if (context.lineWidth) context.stroke();
            }
        } else if (element.element_type === 'frame') {
            context.lineWidth = Number(config.stroke_width || 4);
            context.strokeStyle = config.stroke_color || '#ffffff';
            roundedPath(
                context,
                context.lineWidth / 2,
                context.lineWidth / 2,
                width - context.lineWidth,
                height - context.lineWidth,
                Number(config.radius || 0),
            );
            context.stroke();
        } else if (element.element_type === 'image') {
            const image = await loadImage(elementSource(element));
            if (image) {
                drawImageCover(context, image, 0, 0, width, height);
            }
        }

        context.restore();
    }

    async function drawScene(target, outputMode = false) {
        const width = design.canvas.width;
        const height = design.canvas.height;
        if (target.width !== width || target.height !== height) {
            target.width = width;
            target.height = height;
        }
        const context = target.getContext('2d');
        context.clearRect(0, 0, width, height);
        context.fillStyle = design.canvas.background_color;
        context.fillRect(0, 0, width, height);

        const bgSource = backgroundSource();
        if (bgSource) {
            const image = await loadImage(bgSource);
            if (image) drawImageCover(context, image, 0, 0, width, height);
        }

        const elements = [...design.elements]
            .filter((element) => !element.config.hidden)
            .sort((a, b) => a.layer_order - b.layer_order);
        for (const element of elements) {
            await drawElement(context, element, outputMode);
        }

        if (!outputMode && selectedId) {
            const selected = design.elements.find((element) => element.id === selectedId);
            if (selected) drawSelection(context, selected);
        }
    }

    function drawSelection(context, element) {
        const config = element.config;
        const width = Number(config.width);
        const height = Number(config.height);
        const centerX = Number(config.x) + width / 2;
        const centerY = Number(config.y) + height / 2;
        const rotation = Number(config.rotation || 0) * Math.PI / 180;
        const handle = (x, y) => {
            const localX = x - width / 2;
            const localY = y - height / 2;
            return {
                x: centerX + localX * Math.cos(rotation) - localY * Math.sin(rotation),
                y: centerY + localX * Math.sin(rotation) + localY * Math.cos(rotation),
            };
        };
        const topLeft = handle(0, 0);
        const topRight = handle(width, 0);
        const bottomRight = handle(width, height);
        const bottomLeft = handle(0, height);
        const rotateHandle = handle(width / 2, -24);

        context.save();
        context.strokeStyle = '#4f46e5';
        context.fillStyle = '#ffffff';
        context.lineWidth = Math.max(2, design.canvas.width / 400);
        context.setLineDash([8, 5]);
        context.beginPath();
        context.moveTo(topLeft.x, topLeft.y);
        context.lineTo(topRight.x, topRight.y);
        context.lineTo(bottomRight.x, bottomRight.y);
        context.lineTo(bottomLeft.x, bottomLeft.y);
        context.closePath();
        context.stroke();
        context.setLineDash([]);
        [topLeft, topRight, bottomRight, bottomLeft].forEach((point) => {
            context.beginPath();
            context.rect(point.x - 6, point.y - 6, 12, 12);
            context.fill();
            context.stroke();
        });
        context.beginPath();
        context.moveTo(topRight.x, topRight.y);
        context.lineTo(rotateHandle.x, rotateHandle.y);
        context.stroke();
        context.beginPath();
        context.arc(rotateHandle.x, rotateHandle.y, 6, 0, Math.PI * 2);
        context.fill();
        context.stroke();
        context.restore();
    }

    function renderCanvas() {
        updateZoom();
        const widthInput = document.querySelector('[data-canvas-width]');
        const heightInput = document.querySelector('[data-canvas-height]');
        const resolutionInput = document.querySelector('[data-canvas-resolution]');
        const backgroundColorInput = document.querySelector('[data-background-color]');
        widthInput.value = design.canvas.width;
        heightInput.value = design.canvas.height;
        resolutionInput.value = design.canvas.resolution;
        backgroundColorInput.value = design.canvas.background_color;
        document.querySelector('[data-background-color-value]').textContent = design.canvas.background_color;
        const backgroundLabel = document.querySelector('[data-background-label]');
        backgroundLabel.textContent = backgroundSource()
            ? (design.canvas.background_image_token ? pendingFiles.get(design.canvas.background_image_token)?.file.name : 'Background tersimpan')
            : 'Gambar PNG, JPEG, atau WebP · maks. 10 MB';
        drawScene(canvasElement).catch((error) => showError(error.message));
        renderLayers();
        renderProperties();
    }

    function selectedElement() {
        return design.elements.find((element) => element.id === selectedId) || null;
    }

    function updateProperty(name, value) {
        const element = selectedElement();
        if (!element || element.config.locked) return;
        const previous = clone(design);
        const numeric = ['x', 'y', 'width', 'height', 'rotation', 'font_size', 'stroke_width', 'radius'].includes(name);
        element.config[name] = numeric ? Number(value) : value;
        recordHistory(previous);
        renderCanvas();
    }

    function renderProperties() {
        const element = selectedElement();
        const properties = document.querySelector('[data-properties]');
        const empty = document.querySelector('[data-no-selection]');
        const duplicate = document.querySelector('[data-duplicate-element]');
        properties.hidden = !element;
        empty.hidden = Boolean(element);
        duplicate.disabled = !element;
        document.querySelector('[data-text-properties]').hidden = element?.element_type !== 'text';
        document.querySelector('[data-shape-properties]').hidden = element?.element_type !== 'shape';
        document.querySelector('[data-frame-properties]').hidden =
            !['frame', 'photo_slot'].includes(element?.element_type);

        if (!element) return;
        properties.querySelectorAll('[data-property]').forEach((input) => {
            const value = element.config[input.dataset.property];
            if (input.type === 'checkbox') {
                input.checked = Boolean(value);
            } else if (value !== undefined && document.activeElement !== input) {
                input.value = value;
            }
            input.disabled = Boolean(element.config.locked);
        });
        duplicate.disabled = false;
        document.querySelector('[data-selection-hint]').textContent =
            `${element.name || element.element_type.replace('_', ' ')}${element.config.locked ? ' · terkunci' : ''}`;
    }

    function elementTitle(element) {
        if (element.name) return element.name;
        if (element.element_type === 'text') return element.config.text.slice(0, 22) || 'Teks';
        return {
            photo_slot: 'Photo slot',
            frame: 'Frame',
            shape: 'Shape',
            image: 'Gambar / logo',
        }[element.element_type] || 'Elemen';
    }

    function layerButton(label, title, action, disabled = false) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-[10px] text-slate-500 hover:bg-white hover:text-indigo-700 disabled:opacity-30';
        button.textContent = label;
        button.title = title;
        button.setAttribute('aria-label', title);
        button.disabled = disabled;
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            action();
        });
        return button;
    }

    function moveElementLayer(element, direction) {
        const previous = clone(design);
        const ordered = [...design.elements].sort((a, b) => a.layer_order - b.layer_order);
        const index = ordered.findIndex((item) => item.id === element.id);
        const nextIndex = index + direction;
        if (nextIndex < 0 || nextIndex >= ordered.length) return;
        [ordered[index].layer_order, ordered[nextIndex].layer_order] =
            [ordered[nextIndex].layer_order, ordered[index].layer_order];
        recordHistory(previous);
        renderCanvas();
    }

    function removeElement(id) {
        const previous = clone(design);
        design.elements = design.elements.filter((element) => element.id !== id);
        if (selectedId === id) selectedId = null;
        recordHistory(previous);
        renderCanvas();
    }

    function renderLayers() {
        const list = document.querySelector('[data-layer-list]');
        list.replaceChildren();
        const layers = [...design.elements].sort((a, b) => b.layer_order - a.layer_order);
        document.querySelector('[data-layer-count]').textContent = String(layers.length);
        document.querySelector('[data-empty-layers]').hidden = layers.length > 0;

        layers.forEach((element, index) => {
            const row = document.createElement('div');
            row.className = 'strip-designer-layer cursor-pointer';
            row.setAttribute('aria-current', String(element.id === selectedId));
            row.addEventListener('click', () => {
                selectedId = element.id;
                renderCanvas();
            });

            const label = document.createElement('span');
            label.className = 'min-w-0 flex-1 truncate text-[10px] font-medium';
            label.textContent = elementTitle(element);
            row.append(label);
            row.append(layerButton(element.config.hidden ? '◌' : '●', element.config.hidden ? 'Tampilkan layer' : 'Sembunyikan layer', () => {
                const previous = clone(design);
                element.config.hidden = !element.config.hidden;
                recordHistory(previous);
                renderCanvas();
            }));
            row.append(layerButton(element.config.locked ? '🔒' : '◇', element.config.locked ? 'Buka kunci layer' : 'Kunci layer', () => {
                const previous = clone(design);
                element.config.locked = !element.config.locked;
                recordHistory(previous);
                renderCanvas();
            }));
            row.append(layerButton('↑', 'Naikkan layer', () => moveElementLayer(element, 1), index === 0));
            row.append(layerButton('↓', 'Turunkan layer', () => moveElementLayer(element, -1), index === layers.length - 1));
            row.append(layerButton('×', 'Hapus layer', () => removeElement(element.id)));
            list.append(row);
        });
    }

    function defaultConfig(type, x, y) {
        const width = design.canvas.width;
        const height = design.canvas.height;
        const base = {
            x: Math.max(0, Math.round(x)),
            y: Math.max(0, Math.round(y)),
            width: Math.round(width * 0.72),
            height: Math.round(height * 0.14),
            rotation: 0,
            hidden: false,
            locked: false,
            fill_color: '#e8ecf3',
            stroke_color: '#ffffff',
            stroke_width: 8,
            radius: 18,
            text: '',
            font_family: 'Arial',
            font_size: 54,
            align: 'center',
            bold: false,
            italic: false,
            shape: 'rectangle',
        };

        if (type === 'text') {
            return {
                ...base,
                width: Math.round(width * 0.8),
                height: Math.round(height * 0.08),
                fill_color: '#17243f',
                stroke_width: 0,
                text: 'Sora Photobooth',
                font_size: 42,
                bold: true,
            };
        }
        if (type === 'shape') {
            return {
                ...base,
                width: Math.round(width * 0.3),
                height: Math.round(width * 0.3),
                fill_color: '#e8d5ad',
                stroke_color: '#c4a56b',
                stroke_width: 4,
                shape: 'ellipse',
            };
        }
        if (type === 'frame') {
            return {
                ...base,
                x: Math.round(width * 0.06),
                y: Math.round(height * 0.05),
                width: Math.round(width * 0.88),
                height: Math.round(height * 0.9),
                fill_color: '#ffffff',
                stroke_color: '#d8c29a',
                stroke_width: 10,
                radius: 16,
            };
        }
        if (type === 'image') {
            return {
                ...base,
                width: Math.round(width * 0.38),
                height: Math.round(width * 0.38),
                stroke_width: 0,
                radius: 0,
            };
        }

        return {
            ...base,
            x: Math.round(width * 0.12),
            y: Math.round(height * 0.08),
            width: Math.round(width * 0.76),
            height: Math.round(height * 0.18),
            fill_color: '#e8ecf3',
            stroke_color: '#ffffff',
        };
    }

    function addElement(type, point = null, asset = null) {
        const previous = clone(design);
        const width = design.canvas.width;
        const height = design.canvas.height;
        const config = defaultConfig(
            type,
            point?.x ?? Math.round(width * 0.12),
            point?.y ?? Math.round(height * 0.12 + design.elements.length * 22),
        );
        config.x = Math.min(config.x, Math.max(0, width - config.width));
        config.y = Math.min(config.y, Math.max(0, height - config.height));
        const layerOrder = design.elements.reduce((highest, item) => Math.max(highest, item.layer_order), -1) + 1;
        const element = {
            id: `element-${randomId()}`,
            element_type: type,
            name: type === 'photo_slot' ? 'Photo slot' : '',
            layer_order: layerOrder,
            asset_id: asset?.asset_id || null,
            asset_token: asset?.token || null,
            asset_url: asset?.url || null,
            config,
        };
        design.elements.push(element);
        selectedId = element.id;
        recordHistory(previous);
        renderCanvas();
    }

    function generatePhotoSlots() {
        const count = Number(document.querySelector('[data-slot-count]').value);
        const gap = Number(document.querySelector('[data-slot-gap]').value);
        if (!Number.isInteger(count) || count < 1 || count > 12 || !Number.isFinite(gap) || gap < 0 || gap > 300) {
            showError('Jumlah slot harus 1–12 dan jarak 0–300 piksel.');
            return;
        }

        const previous = clone(design);
        const canvasWidth = design.canvas.width;
        const canvasHeight = design.canvas.height;
        const margin = Math.round(canvasWidth * 0.08);
        const availableHeight = canvasHeight - margin * 2 - gap * (count - 1);
        const slotHeight = Math.floor(availableHeight / count);
        if (slotHeight < 20) {
            showError('Slot terlalu rapat untuk ukuran canvas ini.');
            return;
        }

        design.elements = design.elements.filter((element) => element.element_type !== 'photo_slot');
        for (let index = 0; index < count; index += 1) {
            const config = defaultConfig('photo_slot', margin, margin + index * (slotHeight + gap));
            config.width = canvasWidth - margin * 2;
            config.height = slotHeight;
            config.stroke_width = 8;
            config.radius = 16;
            design.elements.push({
                id: `element-${randomId()}`,
                element_type: 'photo_slot',
                name: `Photo ${index + 1}`,
                layer_order: design.elements.reduce((highest, item) => Math.max(highest, item.layer_order), -1) + 1,
                asset_id: null,
                asset_token: null,
                asset_url: null,
                config,
            });
        }
        selectedId = design.elements.find((element) => element.name === 'Photo 1')?.id || null;
        recordHistory(previous);
        renderCanvas();
    }

    function registerFile(file) {
        const allowed = ['image/png', 'image/jpeg', 'image/webp'];
        if (!allowed.includes(file.type) || file.size > 10 * 1024 * 1024) {
            showError('Pilih PNG, JPEG, atau WebP dengan ukuran maksimal 10 MB.');
            return null;
        }
        const token = randomId().replace(/-/g, '');
        const url = URL.createObjectURL(file);
        objectUrls.add(url);
        pendingFiles.set(token, { file, url });
        return { token, url };
    }

    function setCanvasValue(name, value) {
        const previous = clone(design);
        const numeric = ['width', 'height', 'resolution'].includes(name);
        const oldDimension = design.canvas[name];
        design.canvas[name] = numeric ? Number(value) : value;
        if (['width', 'height'].includes(name)) {
            design.canvas[name] = Math.max(100, Math.min(6000, design.canvas[name]));
            document.querySelector(`[data-canvas-${name}]`).value = design.canvas[name];
            scaleElements(name === 'width' ? design.canvas[name] / oldDimension : 1, name === 'height' ? design.canvas[name] / oldDimension : 1);
        }
        recordHistory(previous);
        fitCanvas();
        renderCanvas();
    }

    function scaleElements(horizontalRatio, verticalRatio) {
        design.elements.forEach((element) => {
            element.config.x = Math.round(element.config.x * horizontalRatio);
            element.config.width = Math.max(20, Math.round(element.config.width * horizontalRatio));
            element.config.y = Math.round(element.config.y * verticalRatio);
            element.config.height = Math.max(20, Math.round(element.config.height * verticalRatio));
        });
    }

    function elementPoint(event) {
        const rect = canvasElement.getBoundingClientRect();
        return {
            x: (event.clientX - rect.left) * canvasElement.width / rect.width,
            y: (event.clientY - rect.top) * canvasElement.height / rect.height,
        };
    }

    function toLocal(element, point) {
        const config = element.config;
        const centerX = config.x + config.width / 2;
        const centerY = config.y + config.height / 2;
        const angle = -config.rotation * Math.PI / 180;
        const dx = point.x - centerX;
        const dy = point.y - centerY;
        return {
            x: dx * Math.cos(angle) - dy * Math.sin(angle) + config.width / 2,
            y: dx * Math.sin(angle) + dy * Math.cos(angle) + config.height / 2,
        };
    }

    function pointOnElement(element, point) {
        const local = toLocal(element, point);
        return local.x >= 0 && local.y >= 0 && local.x <= element.config.width && local.y <= element.config.height;
    }

    function rotatedPoint(element, localX, localY) {
        const config = element.config;
        const centerX = config.x + config.width / 2;
        const centerY = config.y + config.height / 2;
        const x = localX - config.width / 2;
        const y = localY - config.height / 2;
        const angle = config.rotation * Math.PI / 180;
        return {
            x: centerX + x * Math.cos(angle) - y * Math.sin(angle),
            y: centerY + x * Math.sin(angle) + y * Math.cos(angle),
        };
    }

    function near(point, target, distance) {
        return Math.hypot(point.x - target.x, point.y - target.y) <= distance;
    }

    function hitElement(point) {
        return [...design.elements]
            .filter((element) => !element.config.hidden)
            .sort((a, b) => b.layer_order - a.layer_order)
            .find((element) => pointOnElement(element, point));
    }

    function canvasPointerDown(event) {
        if (event.button !== 0) return;
        event.preventDefault();
        const point = elementPoint(event);
        let element = selectedElement();
        let mode = null;

        if (element && !element.config.locked) {
            const rotateHandle = rotatedPoint(element, element.config.width / 2, -24);
            const resizeHandle = rotatedPoint(element, element.config.width, element.config.height);
            if (near(point, rotateHandle, 16)) {
                mode = 'rotate';
            } else if (near(point, resizeHandle, 16)) {
                mode = 'resize';
            }
        }

        if (!mode) {
            element = hitElement(point);
            selectedId = element?.id || null;
            if (element && !element.config.locked) mode = 'move';
            renderCanvas();
        }

        if (!element || !mode) return;
        pointerAction = {
            mode,
            elementId: element.id,
            startDesign: clone(design),
            startPoint: point,
            startRotation: Number(element.config.rotation || 0),
            center: {
                x: element.config.x + element.config.width / 2,
                y: element.config.y + element.config.height / 2,
            },
        };
        canvasElement.setPointerCapture(event.pointerId);
    }

    function canvasPointerMove(event) {
        if (!pointerAction) return;
        const element = design.elements.find((item) => item.id === pointerAction.elementId);
        if (!element) return;
        const point = elementPoint(event);
        const config = element.config;

        if (pointerAction.mode === 'move') {
            config.x = Math.max(0, Math.min(design.canvas.width - config.width, Math.round(
                pointerAction.startDesign.elements.find((item) => item.id === element.id).config.x
                    + point.x - pointerAction.startPoint.x,
            )));
            config.y = Math.max(0, Math.min(design.canvas.height - config.height, Math.round(
                pointerAction.startDesign.elements.find((item) => item.id === element.id).config.y
                    + point.y - pointerAction.startPoint.y,
            )));
        } else if (pointerAction.mode === 'resize') {
            const original = pointerAction.startDesign.elements.find((item) => item.id === element.id).config;
            const local = toLocal({ config: original }, point);
            config.width = Math.max(20, Math.min(design.canvas.width - config.x, Math.round(local.x)));
            config.height = Math.max(20, Math.min(design.canvas.height - config.y, Math.round(local.y)));
        } else if (pointerAction.mode === 'rotate') {
            const angle = Math.atan2(point.y - pointerAction.center.y, point.x - pointerAction.center.x) * 180 / Math.PI;
            config.rotation = Math.round(pointerAction.startRotation + angle + 90);
            if (config.rotation > 360) config.rotation -= 360;
            if (config.rotation < -360) config.rotation += 360;
        }

        drawScene(canvasElement).catch((error) => showError(error.message));
    }

    function canvasPointerUp() {
        if (!pointerAction) return;
        recordHistory(pointerAction.startDesign);
        pointerAction = null;
        renderCanvas();
    }

    function savePayload() {
        return {
            name: document.querySelector('[data-template-name]').value.trim(),
            description: document.querySelector('[data-template-description]').value.trim(),
            category_id: document.querySelector('[data-category-id]').value,
            canvas: {
                width: design.canvas.width,
                height: design.canvas.height,
                resolution: design.canvas.resolution,
                background_color: design.canvas.background_color,
                background_image_asset_id: design.canvas.background_image_asset_id,
                background_image_token: design.canvas.background_image_token,
            },
            elements: design.elements.map((element) => ({
                element_type: element.element_type,
                name: element.name,
                layer_order: element.layer_order,
                asset_id: element.asset_id,
                asset_token: element.asset_token,
                config: element.config,
            })),
        };
    }

    async function makeOverlay() {
        const output = document.createElement('canvas');
        await drawScene(output, true);

        return new Promise((resolve, reject) => {
            output.toBlob((blob) => {
                if (blob) resolve(blob);
                else reject(new Error('Browser gagal membuat overlay PNG.'));
            }, 'image/png');
        });
    }

    async function saveDesign() {
        if (isSaving) return;
        errorBox.hidden = true;
        const payload = savePayload();
        if (!payload.name || !payload.category_id) {
            showError('Nama template dan kategori aktif harus diisi sebelum menyimpan.');
            return;
        }

        isSaving = true;
        saveButton.disabled = true;
        saveSpinner.hidden = false;
        saveLabel.textContent = 'Menyimpan...';

        try {
            const overlay = await makeOverlay();
            const form = new FormData();
            form.append('design', JSON.stringify(payload));
            form.append('overlay', overlay, 'strip-overlay.png');
            const usedTokens = new Set([
                payload.canvas.background_image_token,
                ...payload.elements.map((element) => element.asset_token),
            ].filter(Boolean));
            usedTokens.forEach((token) => {
                const pending = pendingFiles.get(token);
                if (pending) form.append(`assets[${token}]`, pending.file, pending.file.name);
            });

            const response = await fetch(root.dataset.saveUrl, {
                method: root.dataset.saveMethod,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': root.dataset.csrfToken,
                },
                body: form,
            });
            const result = await response.json().catch(() => ({}));
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Respons server tidak dikenali. Sesi mungkin berakhir; muat ulang halaman dan coba lagi.');
            }
            if (!response.ok) {
                const messages = Object.values(result.errors || {}).flat();
                throw new Error(messages[0] || result.message || `Desain gagal disimpan (${response.status}).`);
            }
            if (!Number.isInteger(result.version) || typeof result.edit_url !== 'string') {
                throw new Error('Server tidak mengembalikan konfirmasi penyimpanan yang valid.');
            }

            saveLabel.textContent = `Tersimpan · v${result.version}`;
            if (root.dataset.isNew === 'true') {
                window.location.assign(result.edit_url);
            } else {
                window.setTimeout(() => window.location.reload(), 500);
            }
        } catch (error) {
            showError(error.message);
            saveLabel.textContent = 'Simpan';
        } finally {
            isSaving = false;
            saveButton.disabled = false;
            saveSpinner.hidden = true;
        }
    }

    async function previewDesign() {
        try {
            await drawScene(previewCanvas, true);
            previewDialog.showModal();
        } catch (error) {
            showError(error.message);
        }
    }

    function addUploadedImage(file) {
        const registered = registerFile(file);
        if (!registered) return;
        addElement('image', null, { ...registered, asset_id: null });
        const element = selectedElement();
        element.asset_token = registered.token;
        element.name = file.name;
        renderCanvas();
    }

    document.querySelectorAll('[data-add-element]').forEach((button) => {
        button.addEventListener('click', () => addElement(button.dataset.addElement));
        button.addEventListener('dragstart', (event) => {
            event.dataTransfer.setData('application/x-sora-element', button.dataset.addElement);
            event.dataTransfer.effectAllowed = 'copy';
        });
    });

    document.querySelector('[data-upload-image]').addEventListener('click', () => imageInput.click());
    imageInput.addEventListener('change', () => {
        const file = imageInput.files?.[0];
        if (file) addUploadedImage(file);
        imageInput.value = '';
    });

    document.querySelector('[data-background-upload]').addEventListener('click', () => backgroundInput.click());
    backgroundInput.addEventListener('change', () => {
        const file = backgroundInput.files?.[0];
        if (!file) return;
        const registered = registerFile(file);
        if (!registered) return;
        const previous = clone(design);
        design.canvas.background_image_asset_id = null;
        design.canvas.background_image_token = registered.token;
        design.canvas.background_image_url = registered.url;
        document.querySelector('[data-background-label]').textContent = file.name;
        recordHistory(previous);
        renderCanvas();
        backgroundInput.value = '';
    });

    document.querySelector('[data-background-clear]').addEventListener('click', () => {
        const previous = clone(design);
        design.canvas.background_image_asset_id = null;
        design.canvas.background_image_token = null;
        design.canvas.background_image_url = null;
        document.querySelector('[data-background-label]').textContent = 'Gambar PNG, JPEG, atau WebP · maks. 10 MB';
        recordHistory(previous);
        renderCanvas();
    });

    document.querySelector('[data-generate-slots]').addEventListener('click', generatePhotoSlots);

    ['width', 'height'].forEach((dimension) => {
        document.querySelector(`[data-canvas-${dimension}]`).addEventListener('change', (event) => {
            const value = Number(event.currentTarget.value);
            if (!Number.isInteger(value) || value < 100 || value > 6000) {
                showError('Ukuran canvas harus 100–6000 piksel.');
                event.currentTarget.value = design.canvas[dimension];
                return;
            }
            setCanvasValue(dimension, value);
        });
    });

    document.querySelector('[data-canvas-resolution]').addEventListener('change', (event) => {
        setCanvasValue('resolution', event.currentTarget.value);
    });
    document.querySelector('[data-background-color]').addEventListener('input', (event) => {
        design.canvas.background_color = event.currentTarget.value;
        document.querySelector('[data-background-color-value]').textContent = event.currentTarget.value;
        renderCanvas();
    });
    document.querySelector('[data-background-color]').addEventListener('change', () => recordHistory(history[historyIndex]));

    document.querySelectorAll('[data-orientation]').forEach((button) => {
        button.addEventListener('click', () => {
            const previous = clone(design);
            const oldWidth = design.canvas.width;
            const oldHeight = design.canvas.height;
            if (button.dataset.orientation === 'portrait' && design.canvas.width > design.canvas.height) {
                [design.canvas.width, design.canvas.height] = [design.canvas.height, design.canvas.width];
            }
            if (button.dataset.orientation === 'landscape' && design.canvas.height > design.canvas.width) {
                [design.canvas.width, design.canvas.height] = [design.canvas.height, design.canvas.width];
            }
            scaleElements(design.canvas.width / oldWidth, design.canvas.height / oldHeight);
            document.querySelector('[data-canvas-width]').value = design.canvas.width;
            document.querySelector('[data-canvas-height]').value = design.canvas.height;
            recordHistory(previous);
            fitCanvas();
            renderCanvas();
        });
    });

    document.querySelectorAll('[data-property]').forEach((input) => {
        const update = () => updateProperty(input.dataset.property, input.type === 'checkbox' ? input.checked : input.value);
        input.addEventListener('input', update);
        input.addEventListener('change', update);
    });

    document.querySelector('[data-delete-element]').addEventListener('click', () => {
        if (selectedId) removeElement(selectedId);
    });
    document.querySelector('[data-duplicate-element]').addEventListener('click', () => {
        const element = selectedElement();
        if (!element) return;
        const previous = clone(design);
        const duplicate = clone(element);
        duplicate.id = `element-${randomId()}`;
        duplicate.name = duplicate.name ? `${duplicate.name} copy` : '';
        duplicate.layer_order = design.elements.reduce((highest, item) => Math.max(highest, item.layer_order), -1) + 1;
        duplicate.config.x = Math.min(design.canvas.width - duplicate.config.width, duplicate.config.x + 24);
        duplicate.config.y = Math.min(design.canvas.height - duplicate.config.height, duplicate.config.y + 24);
        design.elements.push(duplicate);
        selectedId = duplicate.id;
        recordHistory(previous);
        renderCanvas();
    });
    document.querySelectorAll('[data-layer-move]').forEach((button) => {
        button.addEventListener('click', () => {
            const element = selectedElement();
            if (element) moveElementLayer(element, button.dataset.layerMove === 'up' ? 1 : -1);
        });
    });

    document.querySelector('[data-zoom-in]').addEventListener('click', () => {
        zoom = Math.min(2, zoom + 0.1);
        updateZoom();
    });
    document.querySelector('[data-zoom-out]').addEventListener('click', () => {
        zoom = Math.max(0.08, zoom - 0.1);
        updateZoom();
    });
    document.querySelector('[data-fit-canvas]').addEventListener('click', fitCanvas);
    document.querySelector('[data-undo]').addEventListener('click', () => {
        if (historyIndex <= 0) return;
        historyIndex -= 1;
        design = clone(history[historyIndex]);
        renderCanvas();
        updateHistoryButtons();
    });
    document.querySelector('[data-redo]').addEventListener('click', () => {
        if (historyIndex >= history.length - 1) return;
        historyIndex += 1;
        design = clone(history[historyIndex]);
        renderCanvas();
        updateHistoryButtons();
    });
    document.querySelector('[data-save-design]').addEventListener('click', saveDesign);
    document.querySelector('[data-preview-design]').addEventListener('click', previewDesign);
    document.querySelector('[data-preview-close]').addEventListener('click', () => previewDialog.close());
    previewDialog.addEventListener('click', (event) => {
        if (event.target === previewDialog) previewDialog.close();
    });

    canvasElement.addEventListener('pointerdown', canvasPointerDown);
    canvasElement.addEventListener('pointermove', canvasPointerMove);
    canvasElement.addEventListener('pointerup', canvasPointerUp);
    canvasElement.addEventListener('pointercancel', canvasPointerUp);
    canvasElement.addEventListener('dragover', (event) => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
    });
    canvasElement.addEventListener('drop', (event) => {
        event.preventDefault();
        const type = event.dataTransfer.getData('application/x-sora-element');
        const allowed = ['photo_slot', 'text', 'shape', 'frame'];
        if (!allowed.includes(type)) return;
        const point = elementPoint(event);
        addElement(type, point);
    });

    document.querySelector('[data-template-name]').addEventListener('input', (event) => {
        design.name = event.currentTarget.value;
    });
    document.querySelector('[data-template-description]').addEventListener('input', (event) => {
        design.description = event.currentTarget.value;
    });
    document.querySelector('[data-category-id]').addEventListener('change', (event) => {
        design.category_id = event.currentTarget.value;
    });

    document.addEventListener('keydown', (event) => {
        const target = event.target;
        const editingText = target instanceof HTMLInputElement
            || target instanceof HTMLTextAreaElement
            || target instanceof HTMLSelectElement;
        if (editingText) return;

        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') {
            event.preventDefault();
            document.querySelector(event.shiftKey ? '[data-redo]' : '[data-undo]').click();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'y') {
            event.preventDefault();
            document.querySelector('[data-redo]').click();
        } else if ((event.key === 'Delete' || event.key === 'Backspace') && selectedId) {
            removeElement(selectedId);
        } else if (event.key === 'Escape') {
            selectedId = null;
            renderCanvas();
        }
    });

    window.addEventListener('resize', fitCanvas);
    window.addEventListener('beforeunload', () => {
        objectUrls.forEach((url) => URL.revokeObjectURL(url));
    });

    document.querySelector('[data-template-name]').value = design.name;
    document.querySelector('[data-template-description]').value = design.description;
    document.querySelector('[data-category-id]').value = design.category_id;
    document.querySelector('[data-canvas-width]').value = design.canvas.width;
    document.querySelector('[data-canvas-height]').value = design.canvas.height;
    document.querySelector('[data-canvas-resolution]').value = design.canvas.resolution;
    document.querySelector('[data-background-color]').value = design.canvas.background_color;
    document.querySelector('[data-background-color-value]').textContent = design.canvas.background_color;
    if (design.canvas.background_image_url) {
        document.querySelector('[data-background-label]').textContent = 'Background tersimpan';
    }

    fitCanvas();
    renderCanvas();
    updateHistoryButtons();
}
