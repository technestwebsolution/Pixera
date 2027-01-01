const positions = ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right', 'repeated-diagonal'];

export const WATERMARK_FONT_STYLES = [
    { value: 'sans', label: 'Modern Sans' },
    { value: 'serif', label: 'Classic Serif' },
    { value: 'bold', label: 'Bold Sans' },
    { value: 'script', label: 'Signature Script' },
    { value: 'mono', label: 'Minimal Mono' },
];

export function resolveWatermarkFont(fontStyle, heightPx) {
    switch (fontStyle) {
        case 'serif': return `${heightPx}px Georgia, "Times New Roman", serif`;
        case 'bold': return `700 ${heightPx}px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`;
        case 'script': return `italic ${heightPx}px "Brush Script MT", "Segoe Script", Georgia, cursive`;
        case 'mono': return `${heightPx}px "Courier New", ui-monospace, monospace`;
        case 'sans':
        default: return `${heightPx}px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`;
    }
}

export function watermarkMarks(width, height, markWidth, markHeight, position) {
    if (![width, height, markWidth, markHeight].every(value => Number.isFinite(value) && value > 0) || !positions.includes(position)) throw new TypeError('Invalid preview geometry.');
    const margin = Math.min(width, height) * 0.03;
    const w = Math.min(markWidth, width - margin * 2);
    const h = Math.min(markHeight, height - margin * 2);
    if (position === 'repeated-diagonal') {
        const marks = [];
        for (let row = 0; row < 6; row++) {
            for (let column = 0; column < 6; column++) marks.push({ x: (column + 0.5) * width / 6, y: (row + 0.5) * height / 6, width: w, height: h, rotation: -Math.PI / 6 });
        }
        return marks;
    }
    return [{
        x: position.endsWith('right') ? width - margin - w / 2 : position.endsWith('left') ? margin + w / 2 : width / 2,
        y: position.startsWith('top') ? margin + h / 2 : position.startsWith('bottom') ? height - margin - h / 2 : height / 2,
        width: w, height: h, rotation: 0,
    }];
}

// A preview is local-only; this never uploads or modifies the selected original.
export async function loadLocalPreview(file, { urls = URL, imageFactory = () => new Image() } = {}) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file?.type) || file.size > 20 * 1024 * 1024) throw new TypeError('Choose a JPEG, PNG or WebP preview up to 20 MB.');
    const url = urls.createObjectURL(file);
    try {
        return await new Promise((resolve, reject) => {
            const image = imageFactory();
            image.onload = () => {
                if (image.naturalWidth > 12000 || image.naturalHeight > 12000 || !image.naturalWidth || !image.naturalHeight) reject(new TypeError('Preview dimensions are unsupported.'));
                else resolve(image);
            };
            image.onerror = () => reject(new TypeError('The preview could not be decoded.'));
            image.src = url;
        });
    } finally { urls.revokeObjectURL(url); }
}

export function renderWatermarkPreview(canvas, image, preferences, logo = null) {
    if (!Number.isInteger(preferences.size_percent) || preferences.size_percent < 1 || preferences.size_percent > 100 ||
        !Number.isInteger(preferences.opacity_percent) || preferences.opacity_percent < 1 || preferences.opacity_percent > 100 ||
        !['text', 'logo'].includes(preferences.mode) || !['white', 'dark'].includes(preferences.color)) throw new TypeError('Invalid watermark preferences.');
    if (preferences.mode === 'text' && (typeof preferences.text !== 'string' || !preferences.text.trim() || [...preferences.text].length > 160)) throw new TypeError('Enter preview text.');
    if (preferences.mode === 'logo' && !logo) throw new TypeError('An authorized studio logo is required.');
    if (!image?.naturalWidth || !image?.naturalHeight) throw new TypeError('Load a local preview first.');
    const scale = Math.min(1, 1600 / image.naturalWidth, 1600 / image.naturalHeight);
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    const context = canvas.getContext('2d');
    if (!context) throw new TypeError('Canvas preview is unavailable.');
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    context.save();
    try {
        context.globalAlpha = preferences.opacity_percent / 100;
        context.fillStyle = preferences.color === 'white' ? '#FFFFFF' : '#171717';
        context.textAlign = 'center';
        context.textBaseline = 'middle';
        const width = canvas.width * preferences.size_percent / 100;
        const height = preferences.mode === 'logo' ? width * logo.naturalHeight / logo.naturalWidth : Math.max(8, width / Math.max(1, [...preferences.text].length) * 1.5);
        context.font = resolveWatermarkFont(preferences.font_style, height);
        const marks = watermarkMarks(canvas.width, canvas.height, width, height, preferences.position);
        for (const mark of marks) {
            context.save();
            context.translate(mark.x, mark.y);
            context.rotate(mark.rotation);
            if (preferences.mode === 'logo') context.drawImage(logo, -mark.width / 2, -mark.height / 2, mark.width, mark.height);
            else context.fillText(preferences.text, 0, 0, mark.width);
            context.restore();
        }
    } finally { context.restore(); }
}
