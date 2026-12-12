/**
 * Pure local ISO/IEC 18004 QR Code encoder (Byte mode, Error Correction Level M, Versions 1-12).
 * Zero external requests or third-party dependencies.
 */

const GF_EXP = new Uint8Array(512);
const GF_LOG = new Uint8Array(256);
(() => {
    let x = 1;
    for (let i = 0; i < 255; i += 1) {
        GF_EXP[i] = x;
        GF_EXP[i + 255] = x;
        GF_LOG[x] = i;
        x <<= 1;
        if (x & 0x100) {
            x ^= 0x11d;
        }
    }
})();

function gfMul(a, b) {
    if (a === 0 || b === 0) return 0;
    return GF_EXP[GF_LOG[a] + GF_LOG[b]];
}

function rsGeneratorPoly(ecLen) {
    let poly = [1];
    for (let i = 0; i < ecLen; i += 1) {
        const next = new Array(poly.length + 1).fill(0);
        const factor = GF_EXP[i];
        for (let j = 0; j < poly.length; j += 1) {
            next[j] ^= poly[j];
            next[j + 1] ^= gfMul(poly[j], factor);
        }
        poly = next;
    }
    return poly;
}

function rsComputeEc(dataBytes, ecLen) {
    const gen = rsGeneratorPoly(ecLen);
    const buf = new Uint8Array(dataBytes.length + ecLen);
    buf.set(dataBytes, 0);

    for (let i = 0; i < dataBytes.length; i += 1) {
        const lead = buf[i];
        if (lead === 0) continue;
        for (let j = 0; j < gen.length; j += 1) {
            buf[i + j] ^= gfMul(gen[j], lead);
        }
    }
    return Array.from(buf.slice(dataBytes.length));
}

// Version 1..12 ECC Level M specs from ISO/IEC 18004:
// [ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data, remainderBits]
const VERSION_SPECS_M = [
    null,
    [10, 1, 16, 0, 0, 0],   // V1  (cap 14 bytes)
    [16, 1, 28, 0, 0, 7],   // V2  (cap 26 bytes)
    [26, 1, 44, 0, 0, 7],   // V3  (cap 42 bytes)
    [18, 2, 32, 0, 0, 7],   // V4  (cap 62 bytes)
    [24, 2, 43, 0, 0, 7],   // V5  (cap 84 bytes)
    [16, 4, 27, 0, 0, 7],   // V6  (cap 106 bytes)
    [18, 4, 31, 0, 0, 0],   // V7  (cap 122 bytes)
    [22, 2, 38, 2, 39, 0],  // V8  (cap 152 bytes)
    [22, 3, 36, 2, 37, 0],  // V9  (cap 180 bytes)
    [26, 4, 43, 1, 44, 3],  // V10 (cap 213 bytes)
    [30, 1, 50, 4, 51, 3],  // V11 (cap 251 bytes)
    [22, 6, 36, 2, 37, 3],  // V12 (cap 287 bytes)
];

const ALIGNMENT_CENTERS = [
    null,
    [],
    [6, 18],
    [6, 22],
    [6, 26],
    [6, 30],
    [6, 34],
    [6, 22, 38],
    [6, 24, 42],
    [6, 26, 46],
    [6, 28, 50],
    [6, 30, 54],
    [6, 32, 58],
];

// Format bits for ECC M (bits = 00) + mask 0..7 XORed with 0x5412
const FORMAT_INFO_M = [
    0x5412, 0x5125, 0x5e7c, 0x5b4b,
    0x45f9, 0x40ce, 0x4f97, 0x4aa0,
];

// Version information bits (Versions 7..12)
const VERSION_INFO_BITS = {
    7: 0x07c94,
    8: 0x085bc,
    9: 0x09a99,
    10: 0x0a4d3,
    11: 0x0bbf6,
    12: 0x0c762,
};

function selectVersionForByteCount(byteLength) {
    for (let v = 1; v < VERSION_SPECS_M.length; v += 1) {
        const [, g1, d1, g2, d2] = VERSION_SPECS_M[v];
        const totalDataBytes = g1 * d1 + g2 * d2;
        const countBits = v <= 9 ? 8 : 16;
        const overheadBits = 4 + countBits;
        const maxPayloadBits = totalDataBytes * 8 - overheadBits;
        if (byteLength * 8 <= maxPayloadBits) {
            return v;
        }
    }
    throw new Error('QR payload exceeds supported URL length.');
}

function encodeCodewords(bytes, version) {
    const [ecLen, g1Blocks, g1Data, g2Blocks, g2Data] = VERSION_SPECS_M[version];
    const totalDataBytes = g1Blocks * g1Data + g2Blocks * g2Data;
    const countBits = version <= 9 ? 8 : 16;

    const bits = [];
    const pushBits = (val, len) => {
        for (let i = len - 1; i >= 0; i -= 1) {
            bits.push((val >> i) & 1);
        }
    };

    pushBits(0b0100, 4); // Byte mode
    pushBits(bytes.length, countBits);
    for (const b of bytes) {
        pushBits(b, 8);
    }

    const totalDataBits = totalDataBytes * 8;
    const terminatorLen = Math.min(4, totalDataBits - bits.length);
    pushBits(0, terminatorLen);

    while (bits.length % 8 !== 0) {
        bits.push(0);
    }

    const dataBytes = [];
    for (let i = 0; i < bits.length; i += 8) {
        let val = 0;
        for (let b = 0; b < 8; b += 1) {
            val = (val << 1) | bits[i + b];
        }
        dataBytes.push(val);
    }

    let padFlip = 0;
    while (dataBytes.length < totalDataBytes) {
        dataBytes.push(padFlip === 0 ? 0xec : 0x11);
        padFlip ^= 1;
    }

    // Split into blocks and compute RS error correction
    const dataBlocks = [];
    const ecBlocks = [];
    let offset = 0;
    for (let i = 0; i < g1Blocks; i += 1) {
        const blk = dataBytes.slice(offset, offset + g1Data);
        offset += g1Data;
        dataBlocks.push(blk);
        ecBlocks.push(rsComputeEc(blk, ecLen));
    }
    for (let i = 0; i < g2Blocks; i += 1) {
        const blk = dataBytes.slice(offset, offset + g2Data);
        offset += g2Data;
        dataBlocks.push(blk);
        ecBlocks.push(rsComputeEc(blk, ecLen));
    }

    // Interleave data then EC codewords
    const finalBytes = [];
    const maxDataLen = Math.max(g1Data, g2Data);
    for (let col = 0; col < maxDataLen; col += 1) {
        for (const blk of dataBlocks) {
            if (col < blk.length) finalBytes.push(blk[col]);
        }
    }
    for (let col = 0; col < ecLen; col += 1) {
        for (const ec of ecBlocks) {
            finalBytes.push(ec[col]);
        }
    }
    return finalBytes;
}

function createFunctionGrid(version) {
    const size = version * 4 + 17;
    const modules = Array.from({ length: size }, () => new Array(size).fill(false));
    const reserved = Array.from({ length: size }, () => new Array(size).fill(false));

    const setModule = (r, c, dark) => {
        if (r < 0 || c < 0 || r >= size || c >= size) return;
        modules[r][c] = dark;
        reserved[r][c] = true;
    };

    const drawFinder = (top, left) => {
        for (let r = -1; r <= 7; r += 1) {
            for (let c = -1; c <= 7; c += 1) {
                const rr = top + r;
                const cc = left + c;
                if (rr < 0 || cc < 0 || rr >= size || cc >= size) continue;
                const isSep = r === -1 || r === 7 || c === -1 || c === 7;
                const isOuter = r === 0 || r === 6 || c === 0 || c === 6;
                const isInner = r >= 2 && r <= 4 && c >= 2 && c <= 4;
                setModule(rr, cc, !isSep && (isOuter || isInner));
            }
        }
    };

    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    // Alignment patterns
    const centers = ALIGNMENT_CENTERS[version] || [];
    for (const cr of centers) {
        for (const cc of centers) {
            if (reserved[cr][cc]) continue;
            for (let dr = -2; dr <= 2; dr += 1) {
                for (let dc = -2; dc <= 2; dc += 1) {
                    const isDark = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
                    setModule(cr + dr, cc + dc, isDark);
                }
            }
        }
    }

    // Timing patterns
    for (let i = 8; i < size - 8; i += 1) {
        const dark = i % 2 === 0;
        if (!reserved[6][i]) setModule(6, i, dark);
        if (!reserved[i][6]) setModule(i, 6, dark);
    }

    // Dark module + format reservation
    setModule(version * 4 + 9, 8, true);
    for (let i = 0; i < 9; i += 1) {
        if (i !== 6) {
            reserved[8][i] = true;
            reserved[i][8] = true;
        }
    }
    for (let i = 0; i < 8; i += 1) {
        reserved[8][size - 1 - i] = true;
        reserved[size - 1 - i][8] = true;
    }

    // Version info (V7+)
    if (version >= 7) {
        const vBits = VERSION_INFO_BITS[version];
        for (let i = 0; i < 18; i += 1) {
            const bit = ((vBits >> i) & 1) === 1;
            const r = Math.floor(i / 3);
            const c = size - 11 + (i % 3);
            setModule(r, c, bit);
            setModule(c, r, bit);
        }
    }

    return { size, modules, reserved };
}

function placeDataBits(modules, reserved, codewords, remainderBits) {
    const size = modules.length;
    const totalBits = codewords.length * 8 + remainderBits;
    let bitIdx = 0;

    const nextBit = () => {
        if (bitIdx >= codewords.length * 8) {
            bitIdx += 1;
            return false;
        }
        const byte = codewords[bitIdx >> 3];
        const bit = ((byte >> (7 - (bitIdx & 7))) & 1) === 1;
        bitIdx += 1;
        return bit;
    };

    let dirUp = true;
    for (let col = size - 1; col >= 1; col -= 2) {
        if (col === 6) col -= 1;
        for (let step = 0; step < size; step += 1) {
            const row = dirUp ? size - 1 - step : step;
            for (const offset of [0, -1]) {
                const c = col + offset;
                if (!reserved[row][c] && bitIdx < totalBits) {
                    modules[row][c] = nextBit();
                }
            }
        }
        dirUp = !dirUp;
    }
}

function maskCondition(mask, r, c) {
    switch (mask) {
        case 0: return (r + c) % 2 === 0;
        case 1: return r % 2 === 0;
        case 2: return c % 3 === 0;
        case 3: return (r + c) % 3 === 0;
        case 4: return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
        case 5: return ((r * c) % 2 + (r * c) % 3) === 0;
        case 6: return (((r * c) % 2 + (r * c) % 3) % 2) === 0;
        case 7: return (((r + c) % 2 + (r * c) % 3) % 2) === 0;
        default: return false;
    }
}

function writeFormatInfo(modules, mask) {
    const size = modules.length;
    const fmt = FORMAT_INFO_M[mask];
    for (let i = 0; i < 15; i += 1) {
        const dark = ((fmt >> (14 - i)) & 1) === 1;
        if (i < 6) modules[8][i] = dark;
        else if (i === 6) modules[8][7] = dark;
        else if (i === 7) modules[8][8] = dark;
        else if (i === 8) modules[7][8] = dark;
        else modules[14 - i][8] = dark;

        if (i < 7) modules[size - 1 - i][8] = dark;
        else modules[8][size - 15 + i] = dark;
    }
}

function evaluatePenalty(modules) {
    const n = modules.length;
    let penalty = 0;

    // N1: 5+ consecutive same-color in row or col
    for (let r = 0; r < n; r += 1) {
        let run = 1;
        let runCol = 1;
        for (let c = 1; c < n; c += 1) {
            if (modules[r][c] === modules[r][c - 1]) run += 1;
            else {
                if (run >= 5) penalty += 3 + (run - 5);
                run = 1;
            }
            if (modules[c][r] === modules[c - 1][r]) runCol += 1;
            else {
                if (runCol >= 5) penalty += 3 + (runCol - 5);
                runCol = 1;
            }
        }
        if (run >= 5) penalty += 3 + (run - 5);
        if (runCol >= 5) penalty += 3 + (runCol - 5);
    }

    // N2: 2x2 blocks
    for (let r = 0; r < n - 1; r += 1) {
        for (let c = 0; c < n - 1; c += 1) {
            const v = modules[r][c];
            if (v === modules[r][c + 1] && v === modules[r + 1][c] && v === modules[r + 1][c + 1]) {
                penalty += 3;
            }
        }
    }

    // N3: finder-like 1:1:3:1:1 patterns
    const matchPattern = (arr, start) => {
        const a = [true, false, true, true, true, false, true, false, false, false, false];
        const b = [false, false, false, false, true, false, true, true, true, false, true];
        let ma = true;
        let mb = true;
        for (let k = 0; k < 11; k += 1) {
            if (arr[start + k] !== a[k]) ma = false;
            if (arr[start + k] !== b[k]) mb = false;
        }
        return ma || mb;
    };
    const colBuf = new Array(n);
    for (let i = 0; i < n; i += 1) {
        for (let r = 0; r < n; r += 1) colBuf[r] = modules[r][i];
        for (let s = 0; s <= n - 11; s += 1) {
            if (matchPattern(modules[i], s)) penalty += 40;
            if (matchPattern(colBuf, s)) penalty += 40;
        }
    }

    // N4: dark ratio
    let darkCount = 0;
    for (let r = 0; r < n; r += 1) {
        for (let c = 0; c < n; c += 1) {
            if (modules[r][c]) darkCount += 1;
        }
    }
    const percent = (darkCount * 100) / (n * n);
    const prev5 = Math.abs(Math.floor(percent / 5) * 5 - 50) / 5;
    const next5 = Math.abs(Math.ceil(percent / 5) * 5 - 50) / 5;
    penalty += Math.min(prev5, next5) * 10;

    return penalty;
}

export function encodeQrMatrix(text) {
    const bytes = new TextEncoder().encode(String(text || ''));
    const version = selectVersionForByteCount(bytes.length);
    const codewords = encodeCodewords(bytes, version);
    const remainderBits = VERSION_SPECS_M[version][5];
    const { size, modules: baseModules, reserved } = createFunctionGrid(version);
    placeDataBits(baseModules, reserved, codewords, remainderBits);

    let bestMask = 0;
    let bestScore = Infinity;
    let bestGrid = null;

    for (let mask = 0; mask < 8; mask += 1) {
        const candidate = baseModules.map((row, r) => row.map((val, c) => (
            reserved[r][c] ? val : (maskCondition(mask, r, c) ? !val : val)
        )));
        writeFormatInfo(candidate, mask);
        const score = evaluatePenalty(candidate);
        if (score < bestScore) {
            bestScore = score;
            bestMask = mask;
            bestGrid = candidate;
        }
    }

    return {
        version,
        size,
        mask: bestMask,
        matrix: bestGrid,
    };
}

export function renderQrSvg(text, { margin = 4, darkColor = '#0A0A0A', lightColor = '#FFFFFF', sizePx = 220 } = {}) {
    const { size, matrix } = encodeQrMatrix(text);
    const full = size + margin * 2;
    let d = '';
    for (let r = 0; r < size; r += 1) {
        for (let c = 0; c < size; c += 1) {
            if (matrix[r][c]) {
                d += `M${c + margin},${r + margin}h1v1h-1z`;
            }
        }
    }

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${full} ${full}" width="${sizePx}" height="${sizePx}" shape-rendering="crispEdges" role="img" aria-label="Gallery share QR code"><rect width="${full}" height="${full}" fill="${lightColor}"/><path d="${d}" fill="${darkColor}"/></svg>`;
}

export function renderQrPngDataUrl(text, { modulePx = 10, margin = 4, darkColor = '#0A0A0A', lightColor = '#FFFFFF' } = {}) {
    const { size, matrix } = encodeQrMatrix(text);
    const full = size + margin * 2;
    const canvas = document.createElement('canvas');
    canvas.width = full * modulePx;
    canvas.height = full * modulePx;
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return '';
    }
    ctx.fillStyle = lightColor;
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.fillStyle = darkColor;
    for (let r = 0; r < size; r += 1) {
        for (let c = 0; c < size; c += 1) {
            if (matrix[r][c]) {
                ctx.fillRect((c + margin) * modulePx, (r + margin) * modulePx, modulePx, modulePx);
            }
        }
    }
    return canvas.toDataURL('image/png');
}
