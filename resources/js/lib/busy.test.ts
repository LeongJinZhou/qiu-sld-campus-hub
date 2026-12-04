// Run: node --test resources/js/lib/busy.test.ts (Node 22.18+ runs TypeScript directly).
import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import { fetchWhenFree, isBusyAnswer, requestWhenFree } from './busy.ts';

const BUSY = 'Campus Hub is busy. Please try again.';
const realFetch = globalThis.fetch;
afterEach(() => {
    globalThis.fetch = realFetch;
});

/** A fake fetch that gives the answers in order and counts the calls. */
function answers(...list: Array<[number, string]>): { calls: () => number } {
    let calls = 0;
    globalThis.fetch = (async () => {
        const [status, body] = list[Math.min(calls, list.length - 1)] as [number, string];
        calls++;
        return new Response(body, { status });
    }) as typeof fetch;
    return { calls: () => calls };
}

test('isBusyAnswer is only the gateway busy answer', () => {
    assert.equal(isBusyAnswer(503, BUSY), true);
    assert.equal(isBusyAnswer(503, 'Service Unavailable'), false); // Laravel maintenance or another 503
    assert.equal(isBusyAnswer(500, BUSY), false);
    assert.equal(isBusyAnswer(503, { message: BUSY }), false);
});

test('fetchWhenFree sends again while busy, then gives the real answer', async () => {
    const fake = answers([503, BUSY], [503, BUSY], [200, '{"ok":true}']);
    const res = await fetchWhenFree('/x', undefined, [0, 0, 0]);
    assert.equal(res.status, 200);
    assert.equal(await res.text(), '{"ok":true}');
    assert.equal(fake.calls(), 3);
});

test('fetchWhenFree gives up after the last wait and returns the busy answer', async () => {
    const fake = answers([503, BUSY]);
    const res = await fetchWhenFree('/x', undefined, [0, 0]);
    assert.equal(res.status, 503);
    assert.equal(fake.calls(), 3);
});

test('fetchWhenFree never repeats other errors', async () => {
    const fake = answers([503, 'Down for maintenance'], [200, 'no']);
    assert.equal((await fetchWhenFree('/x', undefined, [0, 0])).status, 503);
    answers([422, '{"errors":{}}']);
    assert.equal((await fetchWhenFree('/x', undefined, [0, 0])).status, 422);
    assert.equal(fake.calls(), 1);
});

test('requestWhenFree repeats a busy rejection and passes other failures on', async () => {
    let calls = 0;
    const value = await requestWhenFree(async () => {
        calls++;
        if (calls < 3) throw Object.assign(new Error('503'), { response: { status: 503, data: BUSY } });
        return 'page';
    }, [0, 0, 0]);
    assert.equal(value, 'page');
    assert.equal(calls, 3);

    calls = 0;
    const invalid = Object.assign(new Error('422'), { response: { status: 422, data: '{}' } });
    await assert.rejects(
        requestWhenFree(async () => {
            calls++;
            throw invalid;
        }, [0, 0]),
        (e) => e === invalid,
    );
    assert.equal(calls, 1);

    await assert.rejects(requestWhenFree(async () => Promise.reject(new Error('network')), [0]), /network/);
});
