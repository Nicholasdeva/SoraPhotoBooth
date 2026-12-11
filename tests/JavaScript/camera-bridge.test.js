import assert from 'node:assert/strict';
import test from 'node:test';
import { BrowserPreviewAdapter, CameraBridge } from '../../resources/js/camera-bridge.js';

test('camera bridge reports browser preview separately from unsupported Sony controls', () => {
    const bridge = new CameraBridge();
    const status = bridge.getStatus();

    assert.equal(status.hdmiPreview.status, 'disconnected');
    assert.equal(status.sonyConnection.status, 'unsupported');
    assert.equal(status.remoteShutter.status, 'unsupported');
    assert.equal(status.originalTransfer.status, 'ready');
    assert.match(status.originalTransfer.detail, /manual/);
});

test('camera bridge never reports unimplemented Sony capture or transfer as successful', async () => {
    const bridge = new CameraBridge();

    await assert.rejects(bridge.triggerRemoteShutter(), /belum diimplementasikan/);
    await assert.rejects(bridge.transferCameraFile(), /belum diimplementasikan/);
    await assert.rejects(bridge.capturePreviewFrame(), /belum siap/);
});

test('capture snapshot remains unmirrored because mirror is applied only to preview and composition', async () => {
    const calls = [];
    const previousDocument = globalThis.document;
    globalThis.document = {
        createElement(name) {
            assert.equal(name, 'canvas');
            return {
                width: 0,
                height: 0,
                getContext() {
                    return {
                        drawImage(...args) {
                            calls.push(['drawImage', ...args]);
                        },
                    };
                },
                toBlob(callback) {
                    callback({ type: 'image/jpeg' });
                },
            };
        },
    };

    try {
        const adapter = new BrowserPreviewAdapter();
        adapter.video = { videoWidth: 640, videoHeight: 480 };
        await adapter.capturePreviewFrame();

        assert.equal(calls.filter(([name]) => name === 'drawImage').length, 1);
        assert.equal(calls.some(([name]) => name === 'scale' || name === 'translate'), false);
    } finally {
        globalThis.document = previousDocument;
    }
});
