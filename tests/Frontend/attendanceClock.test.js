import assert from 'node:assert/strict';
import { test } from 'node:test';
import { useAttendanceClock } from '../../resources/js/features/workforce/useAttendanceClock.js';

test('HTTP attendance uses a secure request ID without randomUUID and preserves it across failed retries', async () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'crypto');
    let randomCalls = 0;
    Object.defineProperty(globalThis, 'crypto', { configurable: true, value: { getRandomValues(bytes) { randomCalls++; return bytes.fill(6); } } });
    try {
        const calls = [];
        const data = { value: { open_session: null } };
        let fail = true;
        let confirmations = 0;
        const clock = useAttendanceClock({ data,
            request: async (...args) => { calls.push(args); if (fail) throw new Error('Synthetic interrupted response'); },
            save: async (operation, success) => { try { await operation(); success(); } catch {} },
            confirmed: () => { confirmations++; },
        });
        await clock();
        fail = false;
        await clock();
        assert.equal(calls[0][0], 'attendance/in');
        assert.equal(calls[0][2].session, calls[1][2].session);
        assert.match(calls[0][2].session, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
        assert.equal(randomCalls, 1);
        assert.equal(confirmations, 1);
        data.value.open_session = calls[0][2].session;
        await clock();
        assert.equal(calls[2][0], 'attendance/out');
        assert.equal(calls[2][2].session, data.value.open_session);
        assert.equal(randomCalls, 1);
    } finally {
        if (original) Object.defineProperty(globalThis, 'crypto', original);
        else delete globalThis.crypto;
    }
});
