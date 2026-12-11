export function driveConnectionState(status, sync) {
    if (!status?.integration_enabled) return 'unavailable';
    if (status.connected && !sync?.reconnection_required) return 'connected';
    if (status.connected || ['expired', 'reauth_required', 'reconnect_required'].includes(status.status)
        || ['oauth_invalid_grant', 'missing_refresh_token'].includes(status.last_error_code)
        || (status.account_email && !['disconnected', 'revoked'].includes(status.status))) {
        return 'reconnect';
    }
    return 'disconnected';
}

export function requiresFolderChangeConfirmation(linkedFolder, selectedFolderId) {
    return Boolean(linkedFolder) && (!selectedFolderId || selectedFolderId !== linkedFolder.external_folder_id);
}
