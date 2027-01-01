import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createGalleryApi, GalleryApiError } from '../../resources/js/services/galleryApi.js';
import {
    buildWhatsAppShareUrl,
    forgetShareLink,
    forgetShareLinksForGrants,
    formatIndexingStatusLabel,
    formatShareModeLabel,
    getRememberedShareUrl,
    rememberShareLink,
} from '../../resources/js/features/galleries/utils.js';
import { permissionForWorkspacePath, workspacePath } from '../../resources/js/features/administration/administration.js';
import { visibleStudioNavigation } from '../../resources/js/components/layout/studioNavigation.js';
import { useIdentitySession } from '../../resources/js/composables/useIdentitySession.js';

test('gallery navigation and dynamic gallery detail routes follow studio capabilities', () => {
    const withView = visibleStudioNavigation(['dashboard.view', 'agency.settings.view']);
    const galleriesItem = withView.flatMap(group => group.items).find(item => item.label === 'Galleries');
    assert.equal(galleriesItem?.path, '/galleries');

    const dashboardOnly = visibleStudioNavigation(['dashboard.view']);
    const hiddenGalleries = dashboardOnly.flatMap(group => group.items).find(item => item.label === 'Galleries');
    assert.equal(hiddenGalleries?.path, undefined);

    const galleryUuid = '01958000-0000-7000-8000-000000000001';
    assert.equal(permissionForWorkspacePath(`/galleries/${galleryUuid}`), 'agency.settings.view');
    assert.equal(workspacePath(`/galleries/${galleryUuid}`, ['agency.settings.view']), `/galleries/${galleryUuid}`);
    assert.equal(workspacePath('/galleries/create', ['dashboard.view']), '/dashboard');
});

test('identity session preserves navigation to dynamic gallery detail routes when authorized', async () => {
    const galleryUuid = '01958000-0000-7000-8000-000000000001';
    const api = {
        me: async () => ({
            data: {
                user: { id: 1, name: 'Studio Owner' },
                context: { agency_id: 'ag-demo' },
                workspace: {
                    agency: { id: 'ag-demo', name: 'Demo Studio' },
                    roles: ['Owner'],
                    capabilities: ['dashboard.view', 'agency.settings.view', 'agency.settings.update'],
                },
            },
        }),
        dashboard: async () => ({}),
    };

    const session = useIdentitySession({ api, enabled: true, initialPath: '/galleries' });
    await session.restore();
    assert.equal(session.page.value, '/galleries');

    await session.navigate(`/galleries/${galleryUuid}`);
    assert.equal(session.page.value, `/galleries/${galleryUuid}`);
});

test('galleryApi binds server agency header, CSRF protection, and refuses disabled execution', async () => {
    const calls = [];
    const galleryApi = createGalleryApi({
        enabled: true,
        agencyId: () => 'ag-server-1',
        cookie: () => 'XSRF-TOKEN=synthetic-xsrf',
        fetchImpl: async (url, options = {}) => {
            calls.push({ url, options });
            if (url === '/sanctum/csrf-cookie') {
                return new Response(null, { status: 204 });
            }
            return new Response(JSON.stringify({ data: { id: 'gal-1', status: 'draft' } }), { status: 201 });
        },
    });

    await galleryApi.createGallery({ title: 'Demo Gallery' });
    assert.equal(calls.length, 2);
    assert.equal(calls[1].url, '/api/v1/galleries');
    assert.equal(calls[1].options.headers['X-Pixera-Agency'], 'ag-server-1');
    assert.equal(calls[1].options.headers['X-XSRF-TOKEN'], 'synthetic-xsrf');

    const disabledApi = createGalleryApi({ enabled: false });
    await assert.rejects(
        () => disabledApi.listGalleries(),
        err => err instanceof GalleryApiError && err.status === 503,
    );

    await galleryApi.listGalleries({ search: 'Winter Gala', status: 'published' });
    assert.equal(calls.at(-1).url, '/api/v1/galleries?search=Winter+Gala&status=published');

    await galleryApi.rotateShareLink('gal-1', { allowed_mode: 'both', download_allowed: true });
    assert.equal(calls.at(-1).url, '/api/v1/galleries/gal-1/share-link/rotate');
    assert.equal(calls.at(-1).options.method, 'POST');
});

test('gallery sharing and status helpers produce concise photographer labels', () => {
    assert.equal(formatIndexingStatusLabel('ready'), 'Ready for guest search');
    assert.equal(formatIndexingStatusLabel('indexing'), 'Processing photos');
    assert.equal(formatShareModeLabel('personalized'), 'Find My Photos only');

    const wa = buildWhatsAppShareUrl('Kapoor Gala', 'http://127.0.0.1:8010/g/sh_synthetic#c=px');
    assert.equal(wa.startsWith('https://wa.me/?text='), true);
    assert.equal(wa.includes('Kapoor'), true);
});

test('in-memory share link cache stores active URLs and clears revoked or expired entries', () => {
    rememberShareLink('grant-1', {
        share_url: 'https://studio.test/g/sh_one#c=secret1',
        share_path: '/g/sh_one',
    });
    rememberShareLink('grant-2', {
        share_url: 'https://studio.test/g/sh_two#c=secret2',
        share_path: '/g/sh_two',
    });

    assert.equal(getRememberedShareUrl('grant-1'), 'https://studio.test/g/sh_one#c=secret1');
    forgetShareLinksForGrants([
        { id: 'grant-1', status: 'active' },
        { id: 'grant-2', status: 'revoked' },
    ]);
    assert.equal(getRememberedShareUrl('grant-1'), 'https://studio.test/g/sh_one#c=secret1');
    assert.equal(getRememberedShareUrl('grant-2'), '');

    forgetShareLink('grant-1');
    assert.equal(getRememberedShareUrl('grant-1'), '');
});

test('gallery theme helpers expose 5 fonts, 5 templates, and normalize invalid inputs', async () => {
    const {
        GALLERY_THEME_DEFAULTS,
        GALLERY_THEME_FONTS,
        GALLERY_TEMPLATES,
        normalizeGalleryTheme,
    } = await import('../../resources/js/features/galleries/galleryTheme.js');

    assert.equal(GALLERY_THEME_FONTS.length, 5);
    assert.equal(GALLERY_TEMPLATES.length, 5);
    assert.deepEqual(normalizeGalleryTheme(null), GALLERY_THEME_DEFAULTS);
    assert.deepEqual(
        normalizeGalleryTheme({ font: 'playfair', color_mode: 'dark', photo_size: 'large', padding: 'large', template: 'central_card' }),
        { font: 'playfair', color_mode: 'dark', photo_size: 'large', padding: 'large', template: 'central_card' },
    );
    assert.deepEqual(normalizeGalleryTheme({ font: 'bogus', template: 'bogus' }), GALLERY_THEME_DEFAULTS);
});
