import assert from 'node:assert/strict';
import test from 'node:test';
import { drawPhotoboothCover, setCameraPreviewMirror } from '../../resources/js/photo-mirror.js';

function contextRecorder() {
    const calls = [];
    return {
        calls,
        save: () => calls.push(['save']),
        beginPath: () => calls.push(['beginPath']),
        rect: (...args) => calls.push(['rect', ...args]),
        clip: () => calls.push(['clip']),
        translate: (...args) => calls.push(['translate', ...args]),
        scale: (...args) => calls.push(['scale', ...args]),
        drawImage: (...args) => calls.push(['drawImage', ...args]),
        restore: () => calls.push(['restore']),
    };
}

test('mirror ON flips only the photo pixels inside the slot once', () => {
    const context = contextRecorder();
    const photo = { width: 400, height: 300 };
    const originalPhoto = { ...photo };
    const slot = { x: 10, y: 20, width: 200, height: 300 };

    drawPhotoboothCover(context, photo, slot, true);

    assert.equal(context.calls.filter(([name]) => name === 'scale').length, 1);
    assert.deepEqual(context.calls.find(([name]) => name === 'scale'), ['scale', -1, 1]);
    assert.deepEqual(context.calls.find(([name]) => name === 'translate'), ['translate', 210, 0]);
    assert.deepEqual(context.calls.find(([name]) => name === 'rect'), ['rect', 10, 20, 200, 300]);
    assert.equal(context.calls.find(([name]) => name === 'drawImage')[1], photo);
    assert.deepEqual(photo, originalPhoto);
});

test('mirror OFF preserves normal photo drawing without a horizontal transform', () => {
    const context = contextRecorder();
    drawPhotoboothCover(context, { width: 400, height: 300 }, { x: 0, y: 0, width: 200, height: 300 }, false);

    assert.equal(context.calls.some(([name]) => name === 'scale' || name === 'translate'), false);
    assert.equal(context.calls.filter(([name]) => name === 'drawImage').length, 1);
});

test('mirror setting is applied independently to each captured photo', () => {
    const mirroredPhoto = contextRecorder();
    const normalPhoto = contextRecorder();
    const slot = { x: 0, y: 0, width: 200, height: 300 };

    drawPhotoboothCover(mirroredPhoto, { width: 400, height: 300 }, slot, true);
    drawPhotoboothCover(normalPhoto, { width: 400, height: 300 }, slot, false);

    assert.equal(mirroredPhoto.calls.filter(([name]) => name === 'scale').length, 1);
    assert.equal(normalPhoto.calls.filter(([name]) => name === 'scale').length, 0);
});

test('preview mirror toggle updates only the video preview class', () => {
    const classes = new Set();
    const video = {
        classList: {
            toggle(name, enabled) {
                if (enabled) classes.add(name);
                else classes.delete(name);
            },
        },
    };

    setCameraPreviewMirror(video, true);
    assert.equal(classes.has('camera-preview-mirrored'), true);

    setCameraPreviewMirror(video, false);
    assert.equal(classes.has('camera-preview-mirrored'), false);
});
