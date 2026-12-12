import { createRequestKey } from '../../services/requestKey.js';

export function useAttendanceClock({ data, request, save, confirmed }) {
    let pendingId;
    return function clock() {
        const open = data.value.open_session;
        const session = open || (pendingId ??= createRequestKey());
        return save(() => request('attendance/' + (open ? 'out' : 'in'), 'POST', { session }), () => {
            pendingId = null;
            confirmed();
        });
    };
}
