/**
 * The Plesk host runs Campus Hub through a gateway (aihubdev `campus-cgi.cjs`) that runs only a few PHP requests at
 * once. When all are taken it answers straight away with 503 "Campus Hub is busy. Please try again." BEFORE PHP
 * starts, so nothing was read or saved: sending the same request again is safe. These helpers wait a moment and send
 * again (about 20 seconds in all), so people see a short wait instead of the white "busy" box.
 * public/sw.js repeats the same waits for full page loads.
 */
export const BUSY_TEXT = 'Campus Hub is busy';
export const BUSY_WAITS_MS = [400, 700, 1000, 1500, 2000, 3000, 3000, 4000, 4000];

export function isBusyAnswer(status: number, body: unknown): boolean {
    return status === 503 && typeof body === 'string' && body.startsWith(BUSY_TEXT);
}

// A little randomness so the waiting requests do not all come back at the same moment.
const pause = (ms: number): Promise<void> => new Promise((resolve) => setTimeout(resolve, ms + Math.random() * 300));

/** fetch() that sends again while the host is busy. Gives the last answer (still "busy" only after ~20 s). */
export async function fetchWhenFree(input: RequestInfo | URL, init?: RequestInit, waits: number[] = BUSY_WAITS_MS): Promise<Response> {
    for (let attempt = 0; ; attempt++) {
        const response = await fetch(input, init);
        const wait = waits[attempt];
        if (wait === undefined || response.status !== 503 || !isBusyAnswer(503, await response.clone().text())) return response;
        await pause(wait);
        if (init?.signal?.aborted) return response;
    }
}

/**
 * Runs send() again while it fails with a busy answer. For Inertia's HTTP client, which rejects every 4xx/5xx answer
 * with an error that carries the response ({ status, data }). Any other failure is passed on at once.
 */
export async function requestWhenFree<T>(send: () => Promise<T>, waits: number[] = BUSY_WAITS_MS): Promise<T> {
    for (let attempt = 0; ; attempt++) {
        try {
            return await send();
        } catch (error) {
            const response = (error as { response?: { status: number; data: unknown } } | null)?.response;
            const wait = waits[attempt];
            if (wait === undefined || !response || !isBusyAnswer(response.status, response.data)) throw error;
            await pause(wait);
        }
    }
}
