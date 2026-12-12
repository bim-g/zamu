// Loads public/trace.js in a sandbox with just enough of a browser for the
// SDK: a recording fetch, a fake XMLHttpRequest, and stub document, screen
// and navigator objects. Node provides Headers, Request, Response and URL.

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const source = readFileSync(fileURLToPath(new URL('../../public/trace.js', import.meta.url)), 'utf8');

export const COLLECT_URL = 'http://zamu.test/api/trace-collector';

/**
 * A fake XMLHttpRequest: records the request, and finishes when the test
 * calls respond(status), fail(), expire() or abort().
 */
class FakeXMLHttpRequest {
    constructor() {
        this.readyState = 0;
        this.status = 0;
        this.onreadystatechange = null;
        this.requestHeaders = {};
        this.listeners = {};
        FakeXMLHttpRequest.instances.push(this);
    }

    open(method, url) {
        this.method = method;
        this.url = url;
        this.readyState = 1;
    }

    setRequestHeader(name, value) {
        this.requestHeaders[name] = value;
    }

    send(body) {
        this.body = body;
    }

    addEventListener(type, listener) {
        (this.listeners[type] ||= []).push(listener);
    }

    dispatch(type) {
        for (const listener of this.listeners[type] || []) {
            listener.call(this, { type });
        }
    }

    respond(status) {
        this.status = status;
        this.readyState = 4;
        if (this.onreadystatechange) this.onreadystatechange();
        this.dispatch('load');
        this.dispatch('loadend');
    }

    /** A network error. */
    fail() {
        this.finishWithout('error');
    }

    /** The request took longer than xhr.timeout. */
    expire() {
        this.finishWithout('timeout');
    }

    abort() {
        this.finishWithout('abort');
    }

    finishWithout(type) {
        this.status = 0;
        this.readyState = 4;
        if (this.onreadystatechange) this.onreadystatechange();
        this.dispatch(type);
        this.dispatch('loadend');
    }
}

/**
 * Load a fresh copy of trace.js and initialise it.
 *
 * fetchResponder(request) returns the Response for a page request (default:
 * 200), or throws to simulate a network error.
 *
 * script: attributes of the <script> tag that loaded trace.js, such as
 * { 'data-auto-init': '' }. When given, trace.js initialises itself from
 * them, as in a page, instead of the test calling Zamu.init().
 *
 * Returns the Zamu object, the page's window.fetch, the requests that
 * reached the network (as Request objects), the events Zamu recorded, and
 * the FakeXMLHttpRequest class.
 */
export function loadZamu({ config = {}, fetchResponder, script = null } = {}) {
    const networkRequests = [];
    const sentEvents = [];
    const beacons = [];
    const collectorRequests = [];

    // addEventListener on window and document records the listeners, so a
    // test can dispatch 'error', 'pagehide' or 'visibilitychange'.
    const listeners = { window: {}, document: {} };
    const listen = target => (type, listener) => {
        (listeners[target][type] ||= []).push(listener);
    };

    const networkFetch = async (input, init) => {
        const request = new Request(input, init);
        if (request.url === COLLECT_URL) {
            collectorRequests.push({ keepalive: Boolean(init?.keepalive) });
            sentEvents.push(...JSON.parse(await request.text()));
            return new Response('{"success":true}', { status: 200 });
        }
        networkRequests.push(request);
        return fetchResponder ? fetchResponder(request) : new Response('ok', { status: 200 });
    };

    FakeXMLHttpRequest.instances = [];
    const noop = () => {};

    const sandbox = {
        console: { log: noop, warn: noop, error: noop, info: noop, debug: noop },
        // Zamu's batch timer must not keep the test process alive.
        setTimeout: (callback, ms, ...args) => {
            const timer = setTimeout(callback, ms, ...args);
            timer.unref?.();
            return timer;
        },
        clearTimeout, setInterval, clearInterval,
        Promise, Date, Math, JSON, Array, Object, Uint8Array, Error, TypeError, String, Number, Map, Set,
        URL, Headers, Request, Response,
        crypto: globalThis.crypto,
        performance: { now: () => performance.now() },
        navigator: {
            userAgent: 'ZamuTest', language: 'en', platform: 'test', cookieEnabled: true, onLine: true,
            // Records what is sent when the page is hidden or left.
            sendBeacon: (url, data) => {
                beacons.push({ url, data });
                return true;
            },
        },
        screen: { width: 1280, height: 800, colorDepth: 24 },
        location: { href: 'http://app.test/page', host: 'app.test' },
        document: {
            currentScript: script && {
                src: 'http://zamu.test/trace.js',
                hasAttribute: name => name in script,
                getAttribute: name => (name in script ? script[name] : null),
            },
            visibilityState: 'visible',
            addEventListener: listen('document'),
            querySelector: () => null,
        },
        addEventListener: listen('window'),
        Blob,
        innerWidth: 1280,
        innerHeight: 800,
        fetch: networkFetch,
        XMLHttpRequest: FakeXMLHttpRequest,
    };
    sandbox.window = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(source + '\n;globalThis.Zamu = Zamu;', sandbox, { filename: 'trace.js' });

    const Zamu = sandbox.Zamu;
    if (!script) Zamu.init({
        collectUrl: COLLECT_URL,
        enableAutoCapture: false,
        enableErrors: false,
        enablePerformance: false,
        enableLifecycleTracking: false,
        batchSize: 1000,
        ...config,
    });

    /** Send what is waiting, give the network a moment, return what arrived. */
    const sentSoFar = async () => {
        await new Promise(resolve => setTimeout(resolve, 10));
        return sentEvents;
    };

    return {
        Zamu,
        window: sandbox,
        document: sandbox.document,
        beacons,
        collectorRequests,
        sentSoFar,
        /** Call the listeners trace.js added for this event, like the browser would. */
        dispatch(target, type, event = {}) {
            for (const listener of listeners[target][type] || []) listener({ type, ...event });
        },
        fetch: (...args) => sandbox.fetch(...args),
        networkRequests,
        XMLHttpRequest: FakeXMLHttpRequest,
        /** Send what Zamu has batched and return every event it recorded. */
        async recordedEvents() {
            await Zamu.flush();
            return sentEvents;
        },
    };
}
