export function formatSearchingLabel(elapsedSeconds = 0) {
    const seconds = Math.max(0, Math.floor(Number(elapsedSeconds) || 0));
    if (seconds < 1) {
        return 'Searching event photographs…';
    }

    return `Searching event photographs (${seconds}s elapsed)…`;
}

export function resolveSearchFailureState(failure) {
    const code = failure?.code || '';

    if (code === 'recognition_busy') {
        return {
            clearIdempotencyKey: false,
            error: 'Face search capacity is temporarily busy. Retry shortly with the same selfie to reuse your request.',
        };
    }

    if (code === 'selfie_idempotency_conflict') {
        return {
            clearIdempotencyKey: true,
            error: 'Your selfie selection changed. Please resubmit your search.',
        };
    }

    if (code === 'search_reconciliation_required') {
        return {
            clearIdempotencyKey: false,
            error: 'Previous search outcome is pending verification. Wait a few seconds and retry with the same selfie.',
        };
    }

    return {
        clearIdempotencyKey: false,
        error: failure?.message || 'Unable to complete selfie search.',
    };
}

export const CANCELLED_SEARCH_NOTICE = 'Stopped waiting in this browser. If recognition already started on the server, retrying with the same selfie checks that search instead of billing a duplicate.';

/**
 * Coordinates single-owner async selfie search requests with monotonic epoch invalidation
 * so aborted requests cannot stop a newer search timer or clobber active searching state.
 */
export function createSearchSessionTracker({
    setIntervalFn = typeof setInterval === 'function' ? (...args) => setInterval(...args) : null,
    clearIntervalFn = typeof clearInterval === 'function' ? id => clearInterval(id) : null,
    controllerFactory = () => (typeof AbortController !== 'undefined' ? new AbortController() : null),
} = {}) {
    let searchEpoch = 0;
    let activeController = null;
    let timerId = null;

    function stopTimer() {
        if (timerId !== null && clearIntervalFn) {
            clearIntervalFn(timerId);
            timerId = null;
        }
    }

    function isCurrent(handle) {
        return Boolean(handle) && handle.searchEpoch === searchEpoch;
    }

    function begin(onTick) {
        searchEpoch += 1;
        stopTimer();
        if (activeController) {
            activeController.abort();
        }
        const controller = controllerFactory();
        activeController = controller;
        const handle = { searchEpoch, controller };
        let elapsed = 0;

        if (setIntervalFn) {
            timerId = setIntervalFn(() => {
                if (!isCurrent(handle)) {
                    stopTimer();
                    return;
                }
                elapsed += 1;
                if (onTick) {
                    onTick(elapsed);
                }
            }, 1000);
        }

        return handle;
    }

    function cancel() {
        searchEpoch += 1;
        stopTimer();
        if (activeController) {
            activeController.abort();
            activeController = null;
        }

        return CANCELLED_SEARCH_NOTICE;
    }

    function finish(handle, onFinish) {
        if (!isCurrent(handle)) {
            return false;
        }
        stopTimer();
        if (activeController === handle.controller) {
            activeController = null;
        }
        if (onFinish) {
            onFinish();
        }

        return true;
    }

    return {
        begin,
        cancel,
        finish,
        isCurrent,
        invalidateAll: cancel,
        currentEpoch: () => searchEpoch,
    };
}
