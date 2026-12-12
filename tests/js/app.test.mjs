import { test } from 'node:test';
import assert from 'node:assert/strict';
import { loadZamu } from './harness.mjs';

test('without data-app-id, the app is the page host and port', async () => {
    const { Zamu, recordedEvents } = loadZamu();

    assert.equal(Zamu.getAppId(), 'app.test');
    for (const event of await recordedEvents()) {
        assert.equal(event.app_id, 'app.test', event.type);
    }
});

test('data-app-id names the app', async () => {
    const { Zamu } = loadZamu({ script: { 'data-auto-init': '', 'data-app-id': 'shop' } });

    assert.equal(Zamu.getAppId(), 'shop');
});

test('every event carries the page address', async () => {
    const { Zamu, fetch, recordedEvents } = loadZamu();
    Zamu.recordEvent('custom', 'added_to_cart');
    await fetch('http://app.test/api/cart');

    const events = await recordedEvents();
    assert.ok(events.length >= 3);
    for (const event of events) {
        assert.equal(event.url, 'http://app.test/page', event.type);
    }
});

test('requests tell PHP which app sent them', async () => {
    const { fetch, networkRequests } = loadZamu();

    await fetch('http://app.test/api/cart');

    assert.equal(networkRequests[0].headers.get('X-App-ID'), 'app.test');
});
