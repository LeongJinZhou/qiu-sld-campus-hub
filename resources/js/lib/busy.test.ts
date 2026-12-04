// Run: node --test resources/js/lib/busy.test.ts (Node 22.18+ runs TypeScript directly).
import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import { fetchWhenFree, isBusyAnswer, nextBusyStep } from './busy.ts';

const BUSY = 'Campus Hub is busy. Please try again.';
const realFetch = globalThis.fetch;
afterEach(() => {
    globalThis.fetch = realFetch;
});

type Answer = { status: number; body: string; redirectedTo?: string };
/** A fake fetch that gives the answers in order and records each call (url and method). */
function answers(...list: Answer[]): Array<{ url: string; method: string }> {
    const calls: Array<{ url: string; method: string }> = [];
    globalThis.fetch = (async (input: string, init?: RequestInit) => {
        const a = list[Math.min(calls.length, list.length - 1)] as Answer;
        calls.push({ url: String(input), method: init?.method ?? 'GET' });
        const response = new Response(a.body, { status: a.status });
        if (a.redirectedTo) {
            Object.defineProperty(response, 'redirected', { value: true });
            Object.defineProperty(response, 'url', { value: a.redirectedTo });
        }
        return response;
    }) as typeof fetch;
    return calls;
}

test('isBusyAnswer is only the gateway busy answer', () => {
    assert.equal(isBusyAnswer(503, BUSY), true);
    assert.equal(isBusyAnswer(503, 'Service Unavailable'), false); // Laravel maintenance or another 503
    assert.equal(isBusyAnswer(500, BUSY), false);
    assert.equal(isBusyAnswer(503, { message: BUSY }), false);
});

test('nextBusyStep: a busy answer to the request itself is sent again, any method', () => {
    const at = 'http://h/campus-hub/clubs/x/events';
    assert.equal(nextBusyStep({ method: 'post', requestedUrl: at, finalUrl: at, status: 503, body: BUSY }), 'repeat');
    assert.equal(nextBusyStep({ method: 'get', requestedUrl: at, finalUrl: `${at}#top`, status: 503, body: BUSY }), 'repeat');
});

test('nextBusyStep: busy after a redirect loads only the redirect target, never the save again', () => {
    assert.equal(nextBusyStep({ method: 'post', requestedUrl: 'http://h/events', finalUrl: 'http://h/events/new-one/proposal', status: 503, body: BUSY }), 'follow');
});

test('nextBusyStep: unknown end point never repeats a save; other answers are handed on', () => {
    assert.equal(nextBusyStep({ method: 'post', requestedUrl: 'http://h/a', finalUrl: '', status: 503, body: BUSY }), 'stop');
    assert.equal(nextBusyStep({ method: 'get', requestedUrl: 'http://h/a', finalUrl: '', status: 503, body: BUSY }), 'repeat');
    assert.equal(nextBusyStep({ method: 'post', requestedUrl: 'http://h/a', finalUrl: 'http://h/a', status: 422, body: '{}' }), 'stop');
    assert.equal(nextBusyStep({ method: 'post', requestedUrl: 'http://h/a', finalUrl: 'http://h/a', status: 503, body: 'Down for maintenance' }), 'stop');
});

test('fetchWhenFree sends again while busy, then gives the real answer', async () => {
    const calls = answers({ status: 503, body: BUSY }, { status: 503, body: BUSY }, { status: 200, body: '{"ok":true}' });
    const res = await fetchWhenFree('http://h/x', undefined, [0, 0, 0]);
    assert.equal(res.status, 200);
    assert.equal(await res.text(), '{"ok":true}');
    assert.equal(calls.length, 3);
});

test('fetchWhenFree gives up after the last wait and returns the busy answer', async () => {
    const calls = answers({ status: 503, body: BUSY });
    assert.equal((await fetchWhenFree('http://h/x', undefined, [0, 0])).status, 503);
    assert.equal(calls.length, 3);
});

test('fetchWhenFree never repeats other errors', async () => {
    let calls = answers({ status: 503, body: 'Down for maintenance' });
    assert.equal((await fetchWhenFree('http://h/x', undefined, [0, 0])).status, 503);
    assert.equal(calls.length, 1);
    calls = answers({ status: 422, body: '{"errors":{}}' });
    assert.equal((await fetchWhenFree('http://h/x', { method: 'POST' }, [0, 0])).status, 422);
    assert.equal(calls.length, 1);
});

test('fetchWhenFree: a save that redirected into a busy answer is not sent again; the target is loaded with GET', async () => {
    const calls = answers({ status: 503, body: BUSY, redirectedTo: 'http://h/done' }, { status: 200, body: 'page' });
    const res = await fetchWhenFree('http://h/save', { method: 'POST', body: 'x' }, [0, 0]);
    assert.equal(await res.text(), 'page');
    assert.deepEqual(calls, [
        { url: 'http://h/save', method: 'POST' },
        { url: 'http://h/done', method: 'GET' },
    ]);
});
