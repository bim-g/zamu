import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadZamu } from './harness.mjs';

async function xhrEvents(recordedEvents) {
    return (await recordedEvents()).filter(e => e.type === 'xhr' || e.type === 'xhr_error');
}

function openAndSend(window, method = 'GET', url = 'http://app.test/api/cart') {
    const xhr = new window.XMLHttpRequest();
    xhr.open(method, url);
    xhr.send();
    return xhr;
}

test('an XHR carries the trace ID and the app ID', async () => {
    const { Zamu, window } = loadZamu({ config: { appId: 'shop' } });

    const xhr = openAndSend(window);

    assert.equal(xhr.requestHeaders['X-Trace-ID'], Zamu.getTraceId());
    assert.equal(xhr.requestHeaders['X-App-ID'], 'shop');
});

test('a successful XHR is recorded', async () => {
    const { window, recordedEvents } = loadZamu();

    openAndSend(window, 'POST', 'http://app.test/api/orders').respond(201);

    const [event] = await xhrEvents(recordedEvents);
    assert.equal(event.type, 'xhr');
    assert.equal(event.status, 201);
    assert.equal(event.name, 'POST http://app.test/api/orders');
});

test('an XHR is recorded when the page sets onreadystatechange after send()', async () => {
    const { window, recordedEvents } = loadZamu();
    let pageHandlerCalls = 0;

    const xhr = openAndSend(window);
    xhr.onreadystatechange = () => { pageHandlerCalls++; };
    xhr.respond(200);

    assert.equal(pageHandlerCalls, 1);
    assert.equal((await xhrEvents(recordedEvents)).length, 1);
});

test("the page's onreadystatechange set before send() still runs, once", async () => {
    const { window, recordedEvents } = loadZamu();
    let pageHandlerCalls = 0;

    const xhr = new window.XMLHttpRequest();
    xhr.onreadystatechange = () => { pageHandlerCalls++; };
    xhr.open('GET', 'http://app.test/api/cart');
    xhr.send();
    xhr.respond(200);

    assert.equal(pageHandlerCalls, 1);
    assert.equal((await xhrEvents(recordedEvents)).length, 1);
});

test('an HTTP error is recorded as xhr_error', async () => {
    const { window, recordedEvents } = loadZamu();

    openAndSend(window).respond(500);

    const [event] = await xhrEvents(recordedEvents);
    assert.equal(event.type, 'xhr_error');
    assert.equal(event.error_message, 'HTTP 500');
});

test('a network error, a timeout and an abort are recorded as xhr_error', async () => {
    const { window, recordedEvents } = loadZamu();

    openAndSend(window, 'GET', 'http://app.test/api/a').fail();
    openAndSend(window, 'GET', 'http://app.test/api/b').expire();
    openAndSend(window, 'GET', 'http://app.test/api/c').abort();

    const events = await xhrEvents(recordedEvents);
    assert.deepEqual(events.map(e => [e.type, e.error_message, e.status]), [
        ['xhr_error', 'Network error', 0],
        ['xhr_error', 'Timeout', 0],
        ['xhr_error', 'Aborted', 0],
    ]);
});

test('a reused XHR is recorded once per request', async () => {
    const { window, recordedEvents } = loadZamu();

    const xhr = new window.XMLHttpRequest();
    xhr.open('GET', 'http://app.test/api/first');
    xhr.send();
    xhr.respond(200);
    xhr.open('GET', 'http://app.test/api/second');
    xhr.send();
    xhr.respond(404);

    const events = await xhrEvents(recordedEvents);
    assert.deepEqual(events.map(e => [e.type, e.name]), [
        ['xhr', 'GET http://app.test/api/first'],
        ['xhr_error', 'GET http://app.test/api/second'],
    ]);
});
