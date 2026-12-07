import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createGalleryApi, GalleryApiError } from '../../resources/js/services/galleryApi.js';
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
});
