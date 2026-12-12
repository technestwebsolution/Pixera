export function createLeadsApi(identity, agency) {
    return (path = '', method = 'GET', body, signal) =>
        identity.leadsRequest(path, method, body, agency, signal);
}
