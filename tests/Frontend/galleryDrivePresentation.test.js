import assert from 'node:assert/strict';
import test from 'node:test';
import { driveConnectionState, requiresFolderChangeConfirmation } from '../../resources/js/features/galleries/drivePresentation.js';

test('gallery connection status reflects the current Drive authorization and sync response', () => {
    const active = { integration_enabled: true, connected: true, status: 'active' };

    assert.equal(driveConnectionState(active, { reconnection_required: false }), 'connected');
    assert.equal(driveConnectionState(active, { reconnection_required: true }), 'reconnect');
    assert.equal(driveConnectionState({ ...active, connected: false, status: 'reauth_required' }), 'reconnect');
    assert.equal(driveConnectionState({ ...active, connected: false, status: 'revoked', last_error_code: 'oauth_invalid_grant' }), 'reconnect');
    assert.equal(driveConnectionState({ ...active, connected: false, status: 'revoked', last_error_code: 'disconnected_by_agency' }), 'disconnected');
    assert.equal(driveConnectionState({ ...active, connected: false, status: 'disconnected' }, { reconnection_required: true }), 'disconnected');
    assert.equal(driveConnectionState({ ...active, integration_enabled: false }), 'unavailable');
});

test('gallery folder picker requires confirmation when replacing the linked destination', () => {
    const linked = { external_folder_id: 'wedding-folder', folder_name: 'Wedding' };

    assert.equal(requiresFolderChangeConfirmation(null, 'wedding-folder'), false);
    assert.equal(requiresFolderChangeConfirmation(linked, 'wedding-folder'), false);
    assert.equal(requiresFolderChangeConfirmation(linked, 'another-folder'), true);
    assert.equal(requiresFolderChangeConfirmation(linked, null), true);
});
