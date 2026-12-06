<script setup>
defineProps({ name: { type: String, default: 'grid' } });
const paths = {
    plus: 'M12 5v14M5 12h14',
    chevron: 'm8 10 4 4 4-4',
    panelClose: 'M9 3v18M3 3h18v18H3V3Zm11 6-3 3 3 3',
    panelOpen: 'M9 3v18M3 3h18v18H3V3Zm5 6 3 3-3 3',
    checklist: 'm3 6 2 2 3-4m3 2h10M3 14l2 2 3-4m3 2h10M11 21h10',
    document: 'M5 3h10l4 4v14H5V3Zm10 0v5h4M8 12h8M8 16h6',
    wallet: 'M3 6h17v15H3V6Zm0 0 14-3v3m-3 7h7v5h-7v-5Z',
    book: 'M3 4h7l2 2 2-2h7v16h-7l-2 2-2-2H3V4Zm9 2v16',
    image: 'M3 3h18v18H3V3Zm0 13 6-6 5 5 3-3 4 5M15 7h.01',
    handshake: 'm2 8 4-4 4 1 4-1 8 6-4 8-5 2-8-5-3-7Zm5-1 5 3 3-2m-8 5 6 4m-9-2 6 4',
    spark: 'm12 2 2.5 7.5L22 12l-7.5 2.5L12 22l-2.5-7.5L2 12l7.5-2.5L12 2Z',
    coins: 'M3 6c0-2 12-2 12 0s-12 2-12 0Zm0 0v8c0 2 12 2 12 0V6m-12 4c0 2 12 2 12 0m2 1c4 0 5 1 5 2v7c0 2-10 2-10 0v-4',
    shield: 'm12 2 8 4v6c0 6-8 10-8 10S4 18 4 12V6l8-4Zm-4 10 3 3 5-6',
    mail: 'M3 5h18v14H3V5Zm0 0 9 8 9-8',
    upload: 'M12 16V3m-5 5 5-5 5 5M4 15v6h16v-6',
    switch: 'M4 7h16m-4-4 4 4-4 4M20 17H4m4-4-4 4 4 4',
    logout: 'M10 3H3v18h7m4-14 5 5-5 5m-5-5h10',
    arrow: 'M5 12h14m-6-6 6 6-6 6',
    eye: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Zm10-3a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z',
    eyeOff: 'm3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a19 19 0 0 1-3 3.9M6.1 6.1A20 20 0 0 0 2 12s3.5 7 10 7a11 11 0 0 0 5.9-1.9M10 10a3 3 0 0 0 4 4',
    lock: 'M6 10h12v11H6V10Zm3 0V6a3 3 0 0 1 6 0v4m-3 5v2',
    camera: 'M4 6h4l2-3h4l2 3h4v14H4V6Zm8 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z',
    grid: 'M3 3h7v7H3V3Zm11 0h7v7h-7V3ZM3 14h7v7H3v-7Zm11 0h7v7h-7v-7Z',
    calendar: 'M4 5h16v16H4V5Zm3-3v6m10-6v6M4 10h16m-12 4h2m4 0h2m-8 3h2',
    people: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m18 0v-2a4 4 0 0 0-3-3.9M9 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8Zm8 1a4 4 0 0 1 0 7',
    folder: 'M3 7V4h7l2 3h9v14H3V7Z',
    chart: 'M4 3v18h17M9 17v-5m5 5V7m5 10V4',
    settings: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Zm0-6v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2',
    bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Zm-8 12a2 2 0 0 0 4 0',
    menu: 'M4 6h16M4 12h16M4 18h16',
    close: 'm6 6 12 12M6 18 18 6',
    check: 'm5 12 4 4L19 6',
    info: 'M12 8h.01M11 12h1v5m0-15a10 10 0 1 0 0 20 10 10 0 0 0 0-20Z',
};
</script>

<template>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="paths[name] || paths.grid" /></svg>
</template>
