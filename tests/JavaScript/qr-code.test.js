import assert from 'node:assert/strict';
import test from 'node:test';
import QRCode from 'qrcode';

test('session download URLs can be encoded locally as QR SVG', async () => {
    const url = `https://sora.home.arpa/shared/sessions/23/${'x'.repeat(64)}`;
    const svg = await QRCode.toString(url, {
        type: 'svg',
        errorCorrectionLevel: 'M',
    });

    assert.match(svg, /^<svg/);
    assert.match(svg, /viewBox=/);
});
