import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadZamu, COLLECT_URL } from './harness.mjs';

const pageError = {
    message: 'Uncaught ReferenceError: buy is not defined',
    error: { stack: 'ReferenceError: buy is not defined\n    at http://app.test/page:5:53' },
    filename: 'http://app.test/page',
    lineno: 5,
    colno: 53,
};

test('a JavaScript error is sent at once, without waiting for the batch', async () => {
    const { dispatch, sentSoFar } = loadZamu({ config: { enableErrors: true, enableConsoleCapture: false } });

    dispatch('window', 'error', pageError);

    const errors = (await sentSoFar()).filter(e => e.type === 'error');
    assert.equal(errors.length, 1);
    assert.equal(errors[0].error_message, pageError.message);
    assert.equal(errors[0].metadata.lineno, 5);
});

test('an unhandled rejection is sent at once', async () => {
    const { dispatch, sentSoFar } = loadZamu({ config: { enableErrors: true, enableConsoleCapture: false } });

    dispatch('window', 'unhandledrejection', { reason: new Error('payment failed') });

    const [event] = (await sentSoFar()).filter(e => e.type === 'unhandled_rejection');
    assert.equal(event.error_message, 'payment failed');
});

test('leaving the page sends the waiting events with sendBeacon', async () => {
    const { Zamu, dispatch, beacons, sentSoFar } = loadZamu();
    Zamu.recordEvent('custom', 'added_to_cart');

    dispatch('window', 'pagehide');

    assert.equal(beacons.length, 1);
    assert.equal(beacons[0].url, COLLECT_URL);
    const sent = JSON.parse(await beacons[0].data.text());
    assert.deepEqual(sent.map(e => e.name), ['session_start', 'added_to_cart']);
    // Sent once: not also by fetch.
    assert.equal((await sentSoFar()).length, 0);
});

test('hiding the page sends the waiting events too', async () => {
    const { Zamu, dispatch, document, beacons } = loadZamu();
    Zamu.recordEvent('custom', 'added_to_cart');

    document.visibilityState = 'hidden';
    dispatch('document', 'visibilitychange');

    assert.equal(beacons.length, 1);
});

test('without sendBeacon, leaving the page uses fetch with keepalive', async () => {
    const { Zamu, window, dispatch, collectorRequests, sentSoFar } = loadZamu();
    window.navigator.sendBeacon = undefined;
    Zamu.recordEvent('custom', 'added_to_cart');

    dispatch('window', 'pagehide');

    assert.deepEqual((await sentSoFar()).map(e => e.name), ['session_start', 'added_to_cart']);
    assert.deepEqual(collectorRequests, [{ keepalive: true }]);
});

test('data-auto-init starts recording as soon as the script runs', async () => {
    // Before the page's own scripts run, so their errors are recorded.
    const { Zamu, dispatch, sentSoFar } = loadZamu({
        script: { 'data-auto-init': '', 'data-app-id': 'shop', 'data-enable-console-capture': 'false' },
    });

    assert.equal(Zamu.getAppId(), 'shop');

    dispatch('window', 'error', pageError);
    const [event] = (await sentSoFar()).filter(e => e.type === 'error');
    assert.equal(event.error_message, pageError.message);
    assert.equal(event.app_id, 'shop');
});
