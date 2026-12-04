/**
 * The Plesk host runs Campus Hub through a gateway (aihubdev `campus-cgi.cjs`) that runs only a few PHP requests at
 * once. When all are taken it answers straight away with 503 "Campus Hub is busy. Please try again." BEFORE PHP
 * starts, so that request was not read or saved. These helpers wait a moment and try again (about 20 seconds in all),
 * so people see a short wait instead of the white "busy" box.
 *
 * One trap: a save (POST/PUT/PATCH/DELETE) that worked answers with a redirect, and the browser follows it on its own.
 * If THAT page load gets the busy answer, the save is done: sending the save again would do it twice (two events, two
 * emails). So after a redirect only the page it pointed to is loaded again (GET), never the save.
 * public/sw.js repeats the same waits for full page loads (GET only).
 */
export const BUSY_TEXT = 'Campus Hub is busy';
export const BUSY_WAITS_MS = [400, 700, 1000, 1500, 2000, 3000, 3000, 4000, 4000];

export function isBusyAnswer(status: number, body: unknown): boolean {
    return status === 503 && typeof body === 'string' && body.startsWith(BUSY_TEXT);
}

export type BusyStep = 'stop' | 'repeat' | 'follow';

/**
 * What to do with an answer. `repeat`: send the same request again (it never reached PHP). `follow`: load the
 * redirect target with GET (the request itself was done). `stop`: hand the answer on as it is.
 */
export function nextBusyStep(answer: { method: string; requestedUrl: string; finalUrl: string; status: number; body: unknown }): BusyStep {
    if (!isBusyAnswer(answer.status, answer.body)) return 'stop';
    const strip = (u: string): string => u.split('#')[0] ?? u;
    const read = answer.method.toUpperCase() === 'GET' || answer.method.toUpperCase() === 'HEAD';
    if (!answer.finalUrl) return read ? 'repeat' : 'stop'; // the browser did not say where it ended up: never guess with a save
    return strip(answer.finalUrl) === strip(answer.requestedUrl) ? 'repeat' : 'follow';
}

// A little randomness so the waiting requests do not all come back at the same moment.
export const pause = (ms: number): Promise<void> => new Promise((resolve) => setTimeout(resolve, ms + Math.random() * 300));

/** fetch() that tries again while the host is busy. Gives the last answer (still "busy" only after ~20 s). */
export async function fetchWhenFree(input: string, init: RequestInit = {}, waits: number[] = BUSY_WAITS_MS): Promise<Response> {
    let target = input;
    let options = init;
    for (let attempt = 0; ; attempt++) {
        const response = await fetch(target, options);
        const wait = waits[attempt];
        if (wait === undefined || response.status !== 503) return response;
        const requestedUrl = new URL(target, globalThis.location?.href ?? 'http://localhost/').href;
        const step = nextBusyStep({ method: options.method ?? 'GET', requestedUrl, finalUrl: response.redirected ? response.url : requestedUrl, status: 503, body: await response.clone().text() });
        if (step === 'stop') return response;
        if (step === 'follow') {
            target = response.url;
            options = { credentials: options.credentials, headers: options.headers, signal: options.signal, method: 'GET' };
        }
        await pause(wait);
        if (options.signal?.aborted) return response;
    }
}
