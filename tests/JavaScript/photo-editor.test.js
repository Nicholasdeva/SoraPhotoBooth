import assert from 'node:assert/strict';
import test from 'node:test';
import {
    adjustTemperaturePixels,
    calculateCrop,
    getOrientedDimensions,
    getPhotoRenderSettings,
    sharpenPixelData,
} from '../../resources/js/photo-editor.js';

test('filter presets and manual adjustments combine without changing image dimensions', () => {
    const presets = ['original', 'natural', 'warm', 'cool', 'vintage', 'bw', 'soft', 'vivid'];
    for (const filter of presets) {
        assert.doesNotThrow(() => getPhotoRenderSettings({ filter }));
    }

    assert.deepEqual(getPhotoRenderSettings({ filter: 'original' }), {
        brightness: 1,
        contrast: 1,
        saturation: 1,
        temperature: 0,
        sharpness: 0,
    });
    assert.equal(getPhotoRenderSettings({ filter: 'bw' }).saturation, 0);

    const combined = getPhotoRenderSettings({
        filter: 'warm',
        brightness: 10,
        contrast: 5,
        saturation: -8,
        exposure: 5,
        temperature: 10,
        sharpness: 25,
    });
    assert.equal(combined.brightness, 1.13 * (2 ** 0.14));
    assert.equal(combined.contrast, 1.08);
    assert.equal(combined.saturation, 1);
    assert.equal(combined.temperature, 34);
    assert.equal(combined.sharpness, 25);
});

test('crop geometry applies zoom and horizontal and vertical positioning', () => {
    assert.deepEqual(calculateCrop(800, 600, 2, 100, -100), {
        x: 400,
        y: 0,
        width: 400,
        height: 300,
    });
    assert.deepEqual(calculateCrop(800, 600, 1, 0, 0), {
        x: 0,
        y: 0,
        width: 800,
        height: 600,
    });
});

test('rotation preserves dimensions except for quarter turns', () => {
    assert.deepEqual(getOrientedDimensions(800, 600, 0), { width: 800, height: 600 });
    assert.deepEqual(getOrientedDimensions(800, 600, 90), { width: 600, height: 800 });
    assert.deepEqual(getOrientedDimensions(800, 600, 180), { width: 800, height: 600 });
});

test('temperature and sharpness adjust pixels while preserving alpha and image edges', () => {
    const temperatureData = {
        data: new Uint8ClampedArray([100, 120, 140, 255]),
    };
    adjustTemperaturePixels(temperatureData, 50);
    assert.deepEqual([...temperatureData.data], [124, 120, 116, 255]);

    const pixels = new Uint8ClampedArray(3 * 3 * 4);
    for (let index = 0; index < pixels.length; index += 4) {
        pixels[index] = 100;
        pixels[index + 1] = 100;
        pixels[index + 2] = 100;
        pixels[index + 3] = 255;
    }
    pixels[16] = 120;
    pixels[17] = 120;
    pixels[18] = 120;
    const imageData = { width: 3, height: 3, data: pixels };
    const edgeBefore = [...pixels.slice(0, 4)];
    sharpenPixelData(imageData, 50);

    assert.notEqual(pixels[16], 120);
    assert.deepEqual([...pixels.slice(0, 4)], edgeBefore);
    for (let index = 3; index < pixels.length; index += 4) {
        assert.equal(pixels[index], 255);
    }
});
