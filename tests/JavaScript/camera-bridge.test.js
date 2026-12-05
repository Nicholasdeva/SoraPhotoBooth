import assert from 'node:assert/strict';
import test from 'node:test';
import { CameraBridge } from '../../resources/js/camera-bridge.js';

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
