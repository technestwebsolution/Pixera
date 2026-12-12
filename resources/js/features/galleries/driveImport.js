export function newDriveImport() {
    return {
        cursor: null,
        seen: [],
        pages: 0,
        complete: false,
        invalidCursor: false,
        counts: { imported: 0, existing: 0, updated: 0, unsupported: 0, failed: 0 },
    };
}

export async function continueDriveImport(state, fetchPage, { signal, maxPages = 25 } = {}) {
    for (let page = 0; page < maxPages && !state.complete && !state.invalidCursor; page++) {
        signal?.throwIfAborted();
        const cursor = state.cursor;
        const { data } = await fetchPage(cursor);
        signal?.throwIfAborted();
        if (!data || !Object.hasOwn(data, 'nextCursor')) throw new Error('Drive returned an incomplete import result.');
        for (const key of Object.keys(state.counts)) state.counts[key] += Number(data[key] ?? 0);
        state.pages++;
        state.seen.push(cursor);
        state.cursor = data.nextCursor || null;
        state.complete = state.cursor === null;
        if (!state.complete && state.seen.includes(state.cursor)) {
            state.invalidCursor = true;
            throw new Error('Drive repeated an import page. Start a new import to check the folder again.');
        }
    }
    return state.complete;
}
