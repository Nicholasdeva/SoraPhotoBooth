export class CameraBridge {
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

    async triggerRemoteShutter() {
        throw new Error('Remote shutter Sony belum diimplementasikan pada Camera Bridge.');
    }

    async transferCameraFile() {
        throw new Error('Transfer file Sony belum diimplementasikan pada Camera Bridge.');
    }

    stopLivePreview() {
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;

        if (this.video) {
            this.video.srcObject = null;
        }
    }
}
