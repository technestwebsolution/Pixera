import test from 'node:test';
import assert from 'node:assert/strict';
import { encodeQrMatrix, renderQrSvg } from '../../resources/js/features/galleries/qrCode.js';

function assertFinderPattern(matrix, top, left) {
    for (let r = 0; r < 7; r += 1) {
        for (let c = 0; c < 7; c += 1) {
            const border = r === 0 || r === 6 || c === 0 || c === 6;
            const center = r >= 2 && r <= 4 && c >= 2 && c <= 4;
            assert.equal(matrix[top + r][left + c], border || center, `Finder mismatch at (${top + r}, ${left + c})`);
        }
    }
}

test('QR generator produces compliant ISO-18004 finder, timing, dark module, and SVG for gallery share URLs', () => {
    const shareUrl = 'http://127.0.0.1:8010/g/sh_syntheticref1234567890#c=px_g_synthetic00112233445566778899aabbcc';
    const result = encodeQrMatrix(shareUrl);

    assert.ok(result.version >= 5 && result.version <= 8);
    assert.equal(result.size, result.version * 4 + 17);
    assert.equal(result.matrix.length, result.size);

    // Three 7x7 finder patterns
    assertFinderPattern(result.matrix, 0, 0);
    assertFinderPattern(result.matrix, 0, result.size - 7);
    assertFinderPattern(result.matrix, result.size - 7, 0);

    // Timing patterns alternating along row/col 6
    for (let i = 8; i < result.size - 8; i += 1) {
        const expected = i % 2 === 0;
        assert.equal(result.matrix[6][i], expected);
        assert.equal(result.matrix[i][6], expected);
    }

    // Required dark module at (4*version + 9, 8)
    assert.equal(result.matrix[result.version * 4 + 9][8], true);

    const svg = renderQrSvg(shareUrl, { sizePx: 200, margin: 4 });
    const full = result.size + 8;
    assert.equal(svg.includes(`viewBox="0 0 ${full} ${full}"`), true);
    assert.equal(svg.includes('<path d="M'), true);
    assert.equal(svg.includes('</svg>'), true);
});

test('QR generator rejects payloads beyond supported capacity cleanly', () => {
    const oversized = 'x'.repeat(400);
    assert.throws(() => encodeQrMatrix(oversized), /QR payload exceeds/);
});
