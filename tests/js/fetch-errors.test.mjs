import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadZamu } from './harness.mjs';

const respondWith = status => () => new Response('body', { status });

async function fetchEvents(recordedEvents) {
    return (await recordedEvents()).filter(e => e.type === 'fetch' || e.type === 'fetch_error');
}

test('a response with status 400 or higher is recorded as an error', async () => {
    for (const status of [400, 404, 500, 503]) {
        const { fetch, recordedEvents } = loadZamu({ fetchResponder: respondWith(status) });

        const response = await fetch('http://app.test/api/cart');

        // The page gets the response as it is.
        assert.equal(response.status, status);
        assert.equal(await response.text(), 'body');

        const [event] = await fetchEvents(recordedEvents);
        assert.equal(event.type, 'fetch_error', `status ${status}`);
        assert.equal(event.status, status);
        assert.equal(event.error_message, `HTTP ${status}`);
        assert.equal(event.name, 'GET http://app.test/api/cart');
    }
});

test('a successful response is recorded as a fetch', async () => {
    for (const status of [200, 201, 204, 301, 399]) {
        const { fetch, recordedEvents } = loadZamu({ fetchResponder: () => new Response(null, { status }) });

        await fetch('http://app.test/api/cart');

        const [event] = await fetchEvents(recordedEvents);
        assert.equal(event.type, 'fetch', `status ${status}`);
        assert.equal(event.error_message, undefined);
    }
});

test('a network error is recorded and the call still rejects', async () => {
    const { fetch, recordedEvents } = loadZamu({
        fetchResponder: () => { throw new TypeError('Failed to fetch'); },
    });

    await assert.rejects(fetch('http://app.test/api/cart'), { message: 'Failed to fetch' });

    const [event] = await fetchEvents(recordedEvents);
    assert.equal(event.type, 'fetch_error');
    assert.equal(event.error_message, 'Failed to fetch');
});

test('the page gets its response even if Zamu cannot record it', async () => {
    // A response whose headers cannot be read makes Zamu's recording fail.
    const odd = { status: 200, headers: { entries() { throw new Error('unreadable'); } } };
    const { fetch } = loadZamu({ fetchResponder: () => odd });

    assert.equal(await fetch('http://app.test/api/cart'), odd);
});
