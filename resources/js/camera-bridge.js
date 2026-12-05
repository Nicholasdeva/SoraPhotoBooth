export class BrowserPreviewAdapter {
    constructor() {
        this.stream = null;
        this.video = null;
    }

    async startLivePreview(video, deviceId = '') {
        this.stopLivePreview();
        this.video = video;

        const videoConstraints = deviceId
            ? { deviceId: { exact: deviceId } }
            : { facingMode: 'user' };

        this.stream = await navigator.mediaDevices.getUserMedia({
            video: videoConstraints,
            audio: false,
        });
        video.srcObject = this.stream;
        await video.play();

        return this.stream;
    }

    async listPreviewDevices() {
        if (!navigator.mediaDevices?.enumerateDevices) {
            return [];
        }

        return (await navigator.mediaDevices.enumerateDevices())
            .filter((device) => device.kind === 'videoinput');
    }

    async capturePreviewFrame() {
        if (!this.video?.videoWidth || !this.video?.videoHeight) {
            throw new Error('Preview kamera belum siap untuk mengambil foto.');
        }

        const scale = Math.min(1, 1920 / this.video.videoWidth);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(this.video.videoWidth * scale);
        canvas.height = Math.round(this.video.videoHeight * scale);
        canvas.getContext('2d').drawImage(this.video, 0, 0, canvas.width, canvas.height);

        return new Promise((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (!blob) {
                    reject(new Error('Browser gagal menghasilkan snapshot kamera.'));
                    return;
                }

                resolve(blob);
            }, 'image/jpeg', 0.92);
        });
    }

    getStatus() {
        return this.stream
            ? { status: 'preview_ready', detail: 'Preview browser aktif.' }
            : { status: 'disconnected', detail: 'Belum ada preview browser.' };
    }

    stopLivePreview() {
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;

        if (this.video) {
            this.video.srcObject = null;
        }
    }
}

export class SonyShutterAdapter {
    getStatus() {
        return {
            status: 'unsupported',
            detail: 'Perintah shutter otomatis Sony belum terhubung ke Sora.',
        };
    }

    async triggerRemoteShutter() {
        throw new Error('Remote shutter Sony belum diimplementasikan pada Camera Bridge.');
    }
}

export class OriginalTransferAdapter {
    getStatus() {
        return {
            status: 'ready',
            detail: 'Impor JPEG manual tersedia; transfer otomatis belum tersedia.',
        };
    }

    async transferCameraFile() {
        throw new Error('Transfer file Sony belum diimplementasikan pada Camera Bridge.');
    }
}

export class CameraStatusAdapter {
    constructor(preview, shutter, transfer) {
        this.preview = preview;
        this.shutter = shutter;
        this.transfer = transfer;
    }

    getStatus() {
        return {
            hdmiPreview: this.preview.getStatus(),
            sonyConnection: {
                status: 'unsupported',
                detail: 'Sora belum memeriksa koneksi USB Sony melalui Camera Bridge.',
            },
            remoteShutter: this.shutter.getStatus(),
            originalTransfer: this.transfer.getStatus(),
        };
    }
}

export class CameraBridge {
    constructor() {
        this.preview = new BrowserPreviewAdapter();
        this.shutter = new SonyShutterAdapter();
        this.transfer = new OriginalTransferAdapter();
        this.status = new CameraStatusAdapter(this.preview, this.shutter, this.transfer);
    }

    get stream() {
        return this.preview.stream;
    }

    startLivePreview(video, deviceId = '') {
        return this.preview.startLivePreview(video, deviceId);
    }

    listPreviewDevices() {
        return this.preview.listPreviewDevices();
    }

    capturePreviewFrame() {
        return this.preview.capturePreviewFrame();
    }

    getStatus() {
        return this.status.getStatus();
    }

    triggerRemoteShutter() {
        return this.shutter.triggerRemoteShutter();
    }

    transferCameraFile() {
        return this.transfer.transferCameraFile();
    }

    stopLivePreview() {
        this.preview.stopLivePreview();
    }
}
