import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadZamu } from './harness.mjs';

test('a plain fetch() carries the trace ID and the app ID', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu({ config: { appId: 'shop' } });

    await fetch('http://app.test/api/cart');

    assert.equal(networkRequests[0].headers.get('X-Trace-ID'), Zamu.getTraceId());
    assert.equal(networkRequests[0].headers.get('X-App-ID'), 'shop');
});

test('headers given as a plain object are kept', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu();

    await fetch('http://app.test/api/cart', { headers: { Accept: 'application/json' } });

    assert.equal(networkRequests[0].headers.get('Accept'), 'application/json');
    assert.equal(networkRequests[0].headers.get('X-Trace-ID'), Zamu.getTraceId());
});

test('headers given as a Headers object get the trace ID', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu();

    await fetch('http://app.test/api/cart', { headers: new Headers({ Accept: 'application/json' }) });

    assert.equal(networkRequests[0].headers.get('Accept'), 'application/json');
    assert.equal(networkRequests[0].headers.get('X-Trace-ID'), Zamu.getTraceId());
});

test('headers given as an array of pairs get the trace ID', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu();

    await fetch('http://app.test/api/cart', { headers: [['Accept', 'application/json']] });

    assert.equal(networkRequests[0].headers.get('Accept'), 'application/json');
    assert.equal(networkRequests[0].headers.get('X-Trace-ID'), Zamu.getTraceId());
});

test('a Request keeps its own headers, method and body', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu();

    const request = new Request('http://app.test/api/orders', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: 'Bearer abc' },
        body: '{"item":1}',
    });
    await fetch(request);

    const sent = networkRequests[0];
    assert.equal(sent.method, 'POST');
    assert.equal(sent.headers.get('Authorization'), 'Bearer abc');
    assert.equal(sent.headers.get('Content-Type'), 'application/json');
    assert.equal(sent.headers.get('X-Trace-ID'), Zamu.getTraceId());
    assert.equal(await sent.text(), '{"item":1}');
});

test('a Request with options: the options win, as in fetch() itself', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu();

    const request = new Request('http://app.test/api/orders', { headers: { 'X-From': 'request' } });
    await fetch(request, { method: 'PUT', headers: { 'X-From': 'options' }, body: 'x' });

    assert.equal(networkRequests[0].method, 'PUT');
    assert.equal(networkRequests[0].headers.get('X-From'), 'options');
    assert.equal(networkRequests[0].headers.get('X-Trace-ID'), Zamu.getTraceId());
});

test("the caller's options and headers are not modified", async () => {
    const { fetch, networkRequests } = loadZamu({ config: { appId: 'shop' } });

    const headers = { Accept: 'application/json' };
    const options = { method: 'POST', headers, body: 'x' };
    await fetch('http://app.test/api/a', options);

    assert.deepEqual(options, { method: 'POST', headers: { Accept: 'application/json' }, body: 'x' });
    assert.equal(options.headers, headers);

    const headersObject = new Headers({ Accept: 'text/plain' });
    await fetch('http://app.test/api/b', { headers: headersObject });
    assert.deepEqual([...headersObject.keys()], ['accept']);

    assert.equal(networkRequests.length, 2);
});

test('a URL object works as the first argument', async () => {
    const { Zamu, fetch, networkRequests } = loadZamu();

    await fetch(new URL('http://app.test/api/cart'));

    assert.equal(networkRequests[0].url, 'http://app.test/api/cart');
    assert.equal(networkRequests[0].headers.get('X-Trace-ID'), Zamu.getTraceId());
});

test('the request is recorded with its method and URL', async () => {
    const { fetch, recordedEvents } = loadZamu();

    await fetch(new Request('http://app.test/api/orders', { method: 'DELETE' }));
    await fetch(new URL('http://app.test/api/cart'));

    const names = (await recordedEvents()).filter(e => e.type === 'fetch').map(e => e.name);
    assert.deepEqual(names, ['DELETE http://app.test/api/orders', 'GET http://app.test/api/cart']);
});

test('invalid headers are rejected by fetch() itself, as without Zamu', async () => {
    const { fetch } = loadZamu();

    await assert.rejects(fetch('http://app.test/api/cart', { headers: { 'Bad Name': 'x' } }), TypeError);
});
