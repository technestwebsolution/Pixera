export const GALLERY_THEME_DEFAULTS = Object.freeze({
    font: 'inter',
    color_mode: 'light',
    photo_size: 'medium',
    padding: 'small',
    template: 'original',
});

export const GALLERY_THEME_FONTS = [
    { value: 'inter', label: 'Inter', css: 'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif' },
    { value: 'georgia', label: 'Georgia', css: 'Georgia, "Times New Roman", serif' },
    { value: 'playfair', label: 'Playfair Display', css: '"Playfair Display", "Palatino Linotype", Georgia, serif' },
    { value: 'merriweather', label: 'Merriweather', css: 'Merriweather, "Book Antiqua", Georgia, serif' },
    { value: 'mono', label: 'Space Mono', css: '"Space Mono", "Courier New", ui-monospace, monospace' },
];

export const GALLERY_COLOR_MODES = [
    { value: 'light', label: 'Light' },
    { value: 'dark', label: 'Dark' },
];

export const GALLERY_PHOTO_SIZES = [
    { value: 'large', label: 'Large' },
    { value: 'medium', label: 'Medium' },
    { value: 'small', label: 'Small' },
];

export const GALLERY_PADDINGS = [
    { value: 'large', label: 'Large' },
    { value: 'small', label: 'Small' },
];

export const GALLERY_TEMPLATES = [
    { value: 'original', label: 'Original' },
    { value: 'bordered', label: 'Bordered' },
    { value: 'left_aligned', label: 'Left Aligned' },
    { value: 'label', label: 'Label' },
    { value: 'central_card', label: 'Central Card' },
];

export function normalizeGalleryTheme(input) {
    const src = input && typeof input === 'object' ? input : {};
    return {
        font: GALLERY_THEME_FONTS.some(f => f.value === src.font) ? src.font : GALLERY_THEME_DEFAULTS.font,
        color_mode: GALLERY_COLOR_MODES.some(m => m.value === src.color_mode) ? src.color_mode : GALLERY_THEME_DEFAULTS.color_mode,
        photo_size: GALLERY_PHOTO_SIZES.some(s => s.value === src.photo_size) ? src.photo_size : GALLERY_THEME_DEFAULTS.photo_size,
        padding: GALLERY_PADDINGS.some(p => p.value === src.padding) ? src.padding : GALLERY_THEME_DEFAULTS.padding,
        template: GALLERY_TEMPLATES.some(t => t.value === src.template) ? src.template : GALLERY_THEME_DEFAULTS.template,
    };
}

export function resolveGalleryFontCss(fontKey) {
    return (GALLERY_THEME_FONTS.find(f => f.value === fontKey) || GALLERY_THEME_FONTS[0]).css;
}
