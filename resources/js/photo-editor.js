const DEFAULT_CONFIG = Object.freeze({
    version: 1,
    filter: 'original',
    brightness: 0,
    contrast: 0,
    saturation: 0,
    exposure: 0,
    temperature: 0,
    sharpness: 0,
    zoom: 1,
    offset_x: 0,
    offset_y: 0,
    rotation: 0,
    flip_horizontal: false,
});

const PRESETS = {
    original: { label: 'Original', brightness: 0, contrast: 0, saturation: 0, exposure: 0, temperature: 0 },
    natural: { label: 'Natural', brightness: 2, contrast: 3, saturation: 7, exposure: 0, temperature: 0 },
    warm: { label: 'Warm', brightness: 3, contrast: 3, saturation: 8, exposure: 2, temperature: 24 },
    cool: { label: 'Cool', brightness: 1, contrast: 4, saturation: 4, exposure: 0, temperature: -24 },
    vintage: { label: 'Vintage', brightness: 4, contrast: -12, saturation: -28, exposure: 3, temperature: 15 },
    bw: { label: 'Black & White', brightness: 1, contrast: 8, saturation: -100, exposure: 0, temperature: 0 },
    soft: { label: 'Soft', brightness: 4, contrast: -10, saturation: -8, exposure: 3, temperature: 3 },
    vivid: { label: 'Vivid', brightness: 1, contrast: 14, saturation: 32, exposure: 0, temperature: 0 },
};

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
const clone = (value) => JSON.parse(JSON.stringify(value));

export function getPhotoRenderSettings(config = {}) {
    const preset = PRESETS[config.filter] || PRESETS.original;
    const brightness = clamp(preset.brightness + (Number(config.brightness) || 0), -100, 100);
    const contrast = clamp(preset.contrast + (Number(config.contrast) || 0), -100, 100);
    const saturation = clamp(preset.saturation + (Number(config.saturation) || 0), -100, 100);
    const exposure = clamp(preset.exposure + (Number(config.exposure) || 0), -100, 100);

    return {
        brightness: Math.max(0, 1 + brightness / 100) * (2 ** (exposure / 50)),
        contrast: Math.max(0, 1 + contrast / 100),
        saturation: Math.max(0, 1 + saturation / 100),
        temperature: clamp(preset.temperature + (Number(config.temperature) || 0), -100, 100),
        sharpness: clamp(Number(config.sharpness) || 0, 0, 100),
    };
}

export function getOrientedDimensions(width, height, rotation = 0) {
    return rotation % 180 !== 0
        ? { width: height, height: width }
        : { width, height };
}

export function calculateCrop(width, height, zoom = 1, offsetX = 0, offsetY = 0) {
    const safeZoom = clamp(Number(zoom) || 1, 1, 3);
    const cropWidth = Math.max(1, Math.round(width / safeZoom));
    const cropHeight = Math.max(1, Math.round(height / safeZoom));

    return {
        x: Math.round((width - cropWidth) * (Number(offsetX) + 100) / 200),
        y: Math.round((height - cropHeight) * (Number(offsetY) + 100) / 200),
        width: cropWidth,
        height: cropHeight,
    };
}

export function adjustTemperaturePixels(imageData, temperature) {
    const data = imageData.data;
    const shift = temperature * 0.48;
    for (let index = 0; index < data.length; index += 4) {
        data[index] = clamp(data[index] + shift, 0, 255);
        data[index + 2] = clamp(data[index + 2] - shift, 0, 255);
    }
}

export function sharpenPixelData(imageData, amount) {
    const { width, height, data } = imageData;
    if (width < 3 || height < 3) return;
    const rowLength = width * 4;
    const strength = amount / 100 * 0.65;
    let previousRow = data.slice(0, rowLength);
    let currentRow = data.slice(rowLength, rowLength * 2);

    for (let y = 1; y < height - 1; y += 1) {
        const nextRow = data.slice((y + 1) * rowLength, (y + 2) * rowLength);
        const outputRow = new Uint8ClampedArray(currentRow);
        for (let x = 1; x < width - 1; x += 1) {
            const index = x * 4;
            for (let channel = 0; channel < 3; channel += 1) {
                outputRow[index + channel] = clamp(
                    currentRow[index + channel] * (1 + 4 * strength)
                        - strength * (
                            currentRow[index - 4 + channel]
                            + currentRow[index + 4 + channel]
                            + previousRow[index + channel]
                            + nextRow[index + channel]
                        ),
                    0,
                    255,
                );
            }
        }
        data.set(outputRow, y * rowLength);
        previousRow = currentRow;
        currentRow = nextRow;
    }
}

export class PhotoEditor {
    constructor(dialog, onApply) {
        this.dialog = dialog;
        this.onApply = onApply;
        this.canvas = dialog.querySelector('[data-photo-editor-canvas]');
        this.positionLabel = dialog.querySelector('[data-editor-photo-title]');
        this.processingLabel = dialog.querySelector('[data-editor-processing]');
        this.statusLabel = dialog.querySelector('[data-editor-status]');
        this.applyButton = dialog.querySelector('[data-photo-edit-apply]');
        this.config = clone(DEFAULT_CONFIG);
        this.position = null;
        this.image = null;
        this.history = [clone(DEFAULT_CONFIG)];
        this.historyIndex = 0;
        this.renderTimer = null;
        this.isBusy = false;

        dialog.querySelectorAll('[data-edit-control]').forEach((input) => {
            input.addEventListener('input', () => {
                const key = input.dataset.editControl;
                this.config[key] = input.type === 'checkbox' ? input.checked : Number(input.value);
                this.syncControls();
                this.schedulePreview();
            });
            input.addEventListener('change', () => this.commitHistory());
        });

        dialog.querySelectorAll('[data-edit-filter]').forEach((button) => {
            button.addEventListener('click', () => {
                this.config.filter = button.dataset.editFilter;
                this.commitHistory();
                this.syncControls();
                this.schedulePreview();
            });
        });

        dialog.querySelector('[data-photo-edit-reset]').addEventListener('click', () => {
            this.config = clone(DEFAULT_CONFIG);
            this.commitHistory();
            this.syncControls();
            this.schedulePreview();
        });
        dialog.querySelector('[data-photo-edit-undo]').addEventListener('click', () => this.undo());
        dialog.querySelector('[data-photo-edit-redo]').addEventListener('click', () => this.redo());
        dialog.querySelector('[data-photo-edit-rotate]').addEventListener('click', () => {
            this.config.rotation = (this.config.rotation + 90) % 360;
            this.commitHistory();
            this.syncControls();
            this.schedulePreview();
        });
        dialog.querySelector('[data-photo-edit-flip]').addEventListener('click', () => {
            this.config.flip_horizontal = !this.config.flip_horizontal;
            this.commitHistory();
            this.syncControls();
            this.schedulePreview();
        });
        dialog.querySelector('[data-photo-edit-zoom-in]').addEventListener('click', () => this.adjustZoom(0.1));
        dialog.querySelector('[data-photo-edit-zoom-out]').addEventListener('click', () => this.adjustZoom(-0.1));
        dialog.querySelector('[data-photo-edit-reset-position]').addEventListener('click', () => {
            this.config.zoom = DEFAULT_CONFIG.zoom;
            this.config.offset_x = DEFAULT_CONFIG.offset_x;
            this.config.offset_y = DEFAULT_CONFIG.offset_y;
            this.commitHistory();
            this.syncControls();
            this.schedulePreview();
        });
        dialog.querySelector('[data-photo-edit-cancel]').addEventListener('click', () => this.cancel());
        this.applyButton.addEventListener('click', () => this.apply());
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            this.cancel();
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) this.cancel();
        });
    }

    async open(position, source, config = DEFAULT_CONFIG) {
        this.position = position;
        this.config = { ...clone(DEFAULT_CONFIG), ...(config || {}) };
        this.history = [clone(this.config)];
        this.historyIndex = 0;
        this.positionLabel.textContent = `Edit foto ${position}`;
        this.statusLabel.textContent = '';
        this.syncControls();

        this.image = await this.loadImage(source);
        this.schedulePreview(0);
        this.dialog.showModal();
    }

    loadImage(source) {
        return new Promise((resolve, reject) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => reject(new Error('Foto original tidak dapat dimuat untuk diedit.'));
            image.src = source;
        });
    }

    adjustZoom(amount) {
        this.config.zoom = clamp(Math.round((this.config.zoom + amount) * 10) / 10, 1, 3);
        this.commitHistory();
        this.syncControls();
        this.schedulePreview();
    }

    commitHistory() {
        const current = JSON.stringify(this.config);
        if (current === JSON.stringify(this.history[this.historyIndex])) return;

        this.history = this.history.slice(0, this.historyIndex + 1);
        this.history.push(clone(this.config));
        if (this.history.length > 50) this.history.shift();
        this.historyIndex = this.history.length - 1;
        this.syncHistoryButtons();
    }

    undo() {
        this.commitHistory();
        if (this.historyIndex <= 0) return;
        this.historyIndex -= 1;
        this.config = clone(this.history[this.historyIndex]);
        this.syncControls();
        this.schedulePreview();
    }

    redo() {
        if (this.historyIndex >= this.history.length - 1) return;
        this.historyIndex += 1;
        this.config = clone(this.history[this.historyIndex]);
        this.syncControls();
        this.schedulePreview();
    }

    syncHistoryButtons() {
        this.dialog.querySelector('[data-photo-edit-undo]').disabled = this.historyIndex <= 0;
        this.dialog.querySelector('[data-photo-edit-redo]').disabled = this.historyIndex >= this.history.length - 1;
    }

    syncControls() {
        this.dialog.querySelectorAll('[data-edit-control]').forEach((input) => {
            const value = this.config[input.dataset.editControl];
            if (input.type === 'checkbox') input.checked = Boolean(value);
            else input.value = String(value);

            const output = this.dialog.querySelector(`[data-edit-value="${input.dataset.editControl}"]`);
            if (output) output.textContent = `${value}${input.dataset.suffix || ''}`;
        });
        this.dialog.querySelectorAll('[data-edit-filter]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.editFilter === this.config.filter));
        });
        this.dialog.querySelector('[data-photo-edit-flip]').setAttribute(
            'aria-pressed',
            String(this.config.flip_horizontal),
        );
        this.syncHistoryButtons();
    }

    schedulePreview(delay = 80) {
        window.clearTimeout(this.renderTimer);
        this.processingLabel.hidden = false;
        this.processingLabel.textContent = 'Memproses preview...';
        this.renderTimer = window.setTimeout(() => {
            try {
                this.renderTo(this.canvas, 1200);
                this.processingLabel.hidden = true;
            } catch (error) {
                this.processingLabel.textContent = error.message;
                this.processingLabel.hidden = false;
            }
        }, delay);
    }

    renderTo(target, maxSide = null) {
        if (!this.image) throw new Error('Foto original belum siap.');

        const orientedDimensions = getOrientedDimensions(
            this.image.naturalWidth,
            this.image.naturalHeight,
            this.config.rotation,
        );
        const unscaledWidth = orientedDimensions.width;
        const unscaledHeight = orientedDimensions.height;
        const scale = maxSide ? Math.min(1, maxSide / Math.max(unscaledWidth, unscaledHeight)) : 1;
        const baseWidth = Math.max(1, Math.round(unscaledWidth * scale));
        const baseHeight = Math.max(1, Math.round(unscaledHeight * scale));
        const crop = calculateCrop(
            baseWidth,
            baseHeight,
            this.config.zoom,
            this.config.offset_x,
            this.config.offset_y,
        );
        const fullFrame = crop.x === 0
            && crop.y === 0
            && crop.width === baseWidth
            && crop.height === baseHeight;
        const base = fullFrame ? target : document.createElement('canvas');
        base.width = baseWidth;
        base.height = baseHeight;
        const baseContext = base.getContext('2d', { willReadFrequently: true });
        const settings = getPhotoRenderSettings(this.config);
        baseContext.filter = [
            `brightness(${settings.brightness})`,
            `contrast(${settings.contrast})`,
            `saturate(${settings.saturation})`,
        ].join(' ');
        baseContext.save();
        baseContext.translate(baseWidth / 2, baseHeight / 2);
        baseContext.rotate(this.config.rotation * Math.PI / 180);
        baseContext.scale(this.config.flip_horizontal ? -1 : 1, 1);
        baseContext.drawImage(
            this.image,
            -this.image.naturalWidth * scale / 2,
            -this.image.naturalHeight * scale / 2,
            this.image.naturalWidth * scale,
            this.image.naturalHeight * scale,
        );
        baseContext.restore();
        baseContext.filter = 'none';

        const context = fullFrame ? baseContext : target.getContext('2d', { willReadFrequently: true });
        if (!fullFrame) {
            target.width = crop.width;
            target.height = crop.height;
            context.clearRect(0, 0, crop.width, crop.height);
            context.drawImage(base, crop.x, crop.y, crop.width, crop.height, 0, 0, crop.width, crop.height);
        }

        if (settings.temperature !== 0 || settings.sharpness > 0) {
            const imageData = context.getImageData(0, 0, crop.width, crop.height);
            if (settings.temperature !== 0) adjustTemperaturePixels(imageData, settings.temperature);
            if (settings.sharpness > 0) sharpenPixelData(imageData, settings.sharpness);
            context.putImageData(imageData, 0, 0);
        }

        return target;
    }

    isOriginal() {
        return JSON.stringify(this.config) === JSON.stringify(DEFAULT_CONFIG);
    }

    async apply() {
        if (this.isBusy) return;
        this.isBusy = true;
        this.applyButton.disabled = true;
        this.processingLabel.hidden = false;
        this.processingLabel.textContent = 'Menyimpan hasil edit...';

        try {
            const blob = this.isOriginal()
                ? null
                : await new Promise((resolve, reject) => {
                    this.renderTo(this.canvas, null);
                    this.canvas.toBlob((result) => {
                        if (result) resolve(result);
                        else reject(new Error('Browser gagal mengekspor foto edit.'));
                    }, 'image/png');
                });
            await this.onApply({
                position: this.position,
                blob,
                config: clone(this.config),
                isOriginal: blob === null,
            });
            this.dialog.close();
            this.statusLabel.textContent = '';
        } catch (error) {
            this.processingLabel.textContent = error.message;
            this.processingLabel.hidden = false;
        } finally {
            this.isBusy = false;
            this.applyButton.disabled = false;
        }
    }

    cancel() {
        window.clearTimeout(this.renderTimer);
        this.dialog.close();
        this.image = null;
        this.position = null;
    }
}
