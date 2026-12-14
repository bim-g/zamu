/**
 * Zamu - Lightweight Monitoring & Tracing Solution
 * Frontend Instrumentation Library
 * 
 * Usage, with Zamu running on localhost:8765 (`vendor/bin/zamu`):
 *   <script src="http://localhost:8765/trace.js" data-auto-init></script>
 *
 * or, to pass options:
 *   <script src="http://localhost:8765/trace.js"></script>
 *   <script>
 *     Zamu.init({ appId: 'shop' });
 *   </script>
 *
 * Traces are sent to the Zamu server the script was loaded from, unless
 * collectUrl says otherwise.
 */

// Capture script reference before IIFE (null inside DOMContentLoaded or after execution)
const _zamuScript = document.currentScript;

/**
 * The collector on the Zamu server that served this script.
 */
function _zamuDefaultCollectUrl(script) {
    try {
        if (script && script.src) {
            return new URL('/api/trace-collector', script.src).href;
        }
    } catch (e) {
        // Fall through to a same-origin URL.
    }
    return '/api/trace-collector';
}

const Zamu = (() => {
    // Capture script reference early (null inside DOMContentLoaded)
    const _selfScript = _zamuScript;

    const DEFAULT_CONFIG = {
        collectUrl: _zamuDefaultCollectUrl(_selfScript),
        appId: null,
        environment: 'development',
        enableAutoCapture: true,
        enableErrors: true,
        enablePerformance: true,
        enableConsoleCapture: true,
        enableLifecycleTracking: true,
        enableWebVitals: true,
        enableSourceCapture: true,
        batchSize: 10,
        batchTimeout: 5000,
        sampleRate: 1.0, // 0-1, 1 = 100%
    };

    let config = { ...DEFAULT_CONFIG };
    let traceId = null;
    let traceBatch = [];
    let batchTimer = null;
    const performanceData = new Map();

    // Internal state tracking
    let eventLog = [];
    let totalEventsSent = 0;
    let lastFlushTime = null;
    let eventListeners = {};
    const webVitals = {};
    let sessionContext = null;
    let _isSendingTrace = false;
    let _originalFetch = null;

    /**
     * Generate unique trace ID
     */
    function generateTraceId() {
        const randomPart = Array.from(crypto.getRandomValues(new Uint8Array(8)))
            .map(b => b.toString(16).padStart(2, '0'))
            .join('');
        return `${randomPart}-${Date.now()}`;
    }

    /**
     * Get current trace ID or create new one
     */
    function getTraceId() {
        if (!traceId) {
            traceId = generateTraceId();
        }
        return traceId;
    }

    /**
     * Capture source location from call stack
     * Parses Error().stack to find the first frame outside trace.js
     */
    function captureSourceLocation() {
        if (!config.enableSourceCapture) return null;
        try {
            const stack = new Error().stack;
            const lines = stack.split('\n');
            for (let i = 0; i < lines.length; i++) {
                const line = lines[i];
                if (line.includes('trace.js')) continue;
                if (line.includes('captureSourceLocation')) continue;
                const match = line.match(/(?:at\s+)?(?:(.+?)\s+\()?(.+?):(\d+):(\d+)\)?/);
                if (match) {
                    return {
                        fn: match[1] ? match[1].trim() : null,
                        file: match[2],
                        line: parseInt(match[3]),
                        col: parseInt(match[4])
                    };
                }
            }
        } catch (e) { /* fallback */ }
        return null;
    }

    /**
     * Create trace event object
     */
    function createEvent(type, name, metadata = null) {
        return {
            trace_id: getTraceId(),
            source: 'frontend',
            type,
            name,
            timestamp: new Date().toISOString(),
            duration_ms: performance.now(),
            metadata: metadata || {},
            user_agent: navigator.userAgent,
            url: window.location.href,
        };
    }

    /**
     * Send traces to backend. leaving: the page is being hidden or left.
     */
    function sendTraces(traces, leaving = false) {
        if (traces.length === 0) return Promise.resolve();

        // Apply sample rate
        if (config.sampleRate < 1.0 && Math.random() > config.sampleRate) {
            return Promise.resolve();
        }

        const body = JSON.stringify(traces);

        // The page is being hidden or left: a plain fetch() would be cancelled
        // with the page. sendBeacon() survives it; it sends text/plain, which
        // the collector reads as JSON all the same (each event carries its
        // trace ID and app).
        if (leaving && typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
            try {
                if (navigator.sendBeacon(config.collectUrl, new Blob([body], { type: 'text/plain' }))) {
                    return Promise.resolve();
                }
            } catch (e) {
                // Fall back to fetch with keepalive.
            }
        }

        const fetchFn = _originalFetch || window.fetch;
        _isSendingTrace = true;

        return fetchFn.call(window, config.collectUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Trace-ID': getTraceId(),
                ...(config.appId ? { 'X-App-ID': config.appId } : {}),
            },
            body,
            keepalive: leaving,
        })
            .then(response => {
                _isSendingTrace = false;
                if (!response.ok) {
                    console.warn('Failed to send traces:', response.statusText);
                }
                return response.json();
            })
            .catch(error => {
                _isSendingTrace = false;
                console.warn('Error sending traces:', error);
            });
    }

    /**
     * Notify registered event listeners
     */
    function _notifyListeners(eventName, data) {
        if (eventListeners[eventName]) {
            eventListeners[eventName].forEach(fn => {
                try { fn(data); } catch (e) { /* silently ignore listener errors */ }
            });
        }
    }

    /**
     * The app's name when the page gives none: its host and port, such as
     * localhost:8000, so two apps sending to one Zamu stay apart.
     */
    function defaultAppId() {
        const location = window.location || {};
        if (location.host) return location.host;
        return location.protocol === 'file:' ? 'file' : 'unknown';
    }

    /**
     * Add the app and the page address to an event.
     */
    function enrichEvent(event) {
        if (config.appId) event.app_id = config.appId;
        if (!event.url && window.location?.href) event.url = window.location.href;
        return event;
    }

    /**
     * Add trace to batch and send when full or timeout
     */
    function addToBatch(event) {
        enrichEvent(event);
        // Log the event and notify listeners
        const logEntry = { ...event, _loggedAt: Date.now() };
        eventLog.push(logEntry);
        if (eventLog.length > 500) {
            eventLog = eventLog.slice(-500);
        }
        _notifyListeners('event', logEntry);

        traceBatch.push(event);

        if (traceBatch.length >= config.batchSize) {
            flushBatch();
        } else if (!batchTimer) {
            batchTimer = setTimeout(flushBatch, config.batchTimeout);
        }
    }

    /**
     * Send batched traces
     */
    function flushBatch(leaving = false) {
        if (batchTimer) {
            clearTimeout(batchTimer);
            batchTimer = null;
        }

        if (traceBatch.length > 0) {
            const batch = [...traceBatch];
            traceBatch = [];
            totalEventsSent += batch.length;
            lastFlushTime = new Date().toISOString();
            sendTraces(batch, leaving);
            _notifyListeners('flush', {
                batchSize: batch.length,
                totalSent: totalEventsSent,
                time: lastFlushTime
            });
        }
    }

    /**
     * Intercept fetch requests
     */
    function interceptFetch() {
        _originalFetch = window.fetch;

        window.fetch = function (input, init) {
            const startTime = performance.now();
            const isRequest = typeof Request !== 'undefined' && input instanceof Request;
            const url = isRequest ? input.url : String(input);
            const method = String((init && init.method) || (isRequest ? input.method : 'GET')).toUpperCase();

            // Add the trace headers on a copy: the caller's options and headers
            // stay as they are, and headers given as a Headers object, an array
            // of pairs or by a Request are all kept. As in fetch() itself,
            // headers in the options replace the Request's.
            let headers;
            try {
                headers = new Headers(init && init.headers !== undefined ? init.headers : (isRequest ? input.headers : undefined));
                headers.set('X-Trace-ID', getTraceId());
                if (config.appId) headers.set('X-App-ID', config.appId);
            } catch (e) {
                // Invalid headers: let fetch() itself reject the call, as it would without Zamu.
                return _originalFetch.call(window, input, init);
            }
            const tracedInit = Object.assign({}, init, { headers });

            return _originalFetch.call(window, input, tracedInit)
                .then(response => {
                    // Recording must never break the page's request.
                    try {
                        const duration = performance.now() - startTime;
                        const event = {
                            trace_id: getTraceId(),
                            source: 'frontend',
                            type: 'fetch',
                            name: method + ' ' + url,
                            status: response.status,
                            duration_ms: duration,
                            timestamp: new Date().toISOString(),
                            metadata: {
                                method,
                                url,
                                status: response.status,
                                headers: Object.fromEntries(
                                    Array.from(response.headers.entries())
                                        .slice(0, 5) // Limit headers
                                ),
                            },
                        };

                        // An HTTP error is a failed request, as for XHR.
                        if (response.status >= 400) {
                            event.type = 'fetch_error';
                            event.error_message = `HTTP ${response.status}`;
                        }

                        addToBatch(event);
                    } catch (e) {
                        // Zamu could not record it: the page still gets its response.
                    }
                    return response;
                }, error => {
                    const duration = performance.now() - startTime;
                    const event = {
                        trace_id: getTraceId(),
                        source: 'frontend',
                        type: 'fetch_error',
                        name: method + ' ' + url,
                        duration_ms: duration,
                        error_message: error.message,
                        error_stack: error.stack,
                        timestamp: new Date().toISOString(),
                        metadata: { method, url },
                    };
                    addToBatch(event);
                    throw error;
                });
        };
    }

    /**
     * Intercept XMLHttpRequest
     */
    function interceptXhr() {
        const originalOpen = XMLHttpRequest.prototype.open;
        const originalSend = XMLHttpRequest.prototype.send;

        XMLHttpRequest.prototype.open = function (method, url, ...args) {
            this._zamuMethod = method;
            this._zamuUrl = url;
            return originalOpen.apply(this, [method, url, ...args]);
        };

        // Record each request when it ends. Listeners are used rather than
        // onreadystatechange, which the page may set (or replace) at any time,
        // and "loadend" also fires after a network error, a timeout or an abort.
        function listen(xhr) {
            if (xhr._zamuListening) return;
            xhr._zamuListening = true;

            xhr.addEventListener('error', () => { xhr._zamuFailure = 'Network error'; });
            xhr.addEventListener('timeout', () => { xhr._zamuFailure = 'Timeout'; });
            xhr.addEventListener('abort', () => { xhr._zamuFailure = 'Aborted'; });
            xhr.addEventListener('loadend', () => {
                try {
                    const event = {
                        trace_id: getTraceId(),
                        source: 'frontend',
                        type: 'xhr',
                        name: xhr._zamuMethod + ' ' + xhr._zamuUrl,
                        status: xhr.status,
                        duration_ms: performance.now() - xhr._zamuStartTime,
                        timestamp: new Date().toISOString(),
                        metadata: {
                            method: xhr._zamuMethod,
                            url: xhr._zamuUrl,
                            status: xhr.status,
                        },
                    };

                    if (xhr._zamuFailure) {
                        event.type = 'xhr_error';
                        event.error_message = xhr._zamuFailure;
                    } else if (xhr.status >= 400) {
                        event.type = 'xhr_error';
                        event.error_message = `HTTP ${xhr.status}`;
                    }

                    addToBatch(event);
                } catch (e) {
                    // Zamu could not record it: the page's request is not affected.
                }
            });
        }

        XMLHttpRequest.prototype.send = function (...args) {
            listen(this);
            this._zamuFailure = null;
            this._zamuStartTime = performance.now();

            // Add trace ID header
            this.setRequestHeader('X-Trace-ID', getTraceId());
            if (config.appId) this.setRequestHeader('X-App-ID', config.appId);

            return originalSend.apply(this, args);
        };
    }

    /**
     * Capture button clicks
     */
    function captureClicks() {
        document.addEventListener('click', (event) => {
            const target = event.target.closest('button, [role="button"], a');
            if (target) {
                const event_obj = {
                    trace_id: getTraceId(),
                    source: 'frontend',
                    type: 'click',
                    name: target.textContent?.trim() || target.id || 'button',
                    timestamp: new Date().toISOString(),
                    duration_ms: performance.now(),
                    metadata: {
                        element: target.tagName,
                        id: target.id || null,
                        classes: target.className || null,
                        text: target.textContent?.substring(0, 100) || null,
                        handler: target.getAttribute('onclick')?.substring(0, 200) || null,
                        href: target.getAttribute('href') || null,
                    },
                };
                addToBatch(event_obj);
            }
        }, true);
    }

    /**
     * Capture form submissions
     */
    function captureFormSubmissions() {
        document.addEventListener('submit', (event) => {
            const form = event.target;
            const startTime = performance.now();

            const event_obj = {
                trace_id: getTraceId(),
                source: 'frontend',
                type: 'form_submit',
                name: form.name || form.id || 'form',
                timestamp: new Date().toISOString(),
                duration_ms: startTime,
                metadata: {
                    formId: form.id || null,
                    formName: form.name || null,
                    action: form.action || null,
                    method: form.method || 'GET',
                    fieldCount: form.elements.length,
                },
            };
            addToBatch(event_obj);
        }, true);
    }

    /**
     * Capture errors
     */
    function captureErrors() {
        window.addEventListener('error', (event) => {
            const error_event = {
                trace_id: getTraceId(),
                source: 'frontend',
                type: 'error',
                name: 'JavaScript Error',
                error_message: event.message,
                error_stack: event.error?.stack || 'No stack trace available',
                timestamp: new Date().toISOString(),
                duration_ms: performance.now(),
                metadata: {
                    filename: event.filename,
                    lineno: event.lineno,
                    colno: event.colno,
                },
            };
            // Send errors at once: the page may be about to break or be left.
            addToBatch(error_event);
            flushBatch();
        });

        window.addEventListener('unhandledrejection', (event) => {
            const error_event = {
                trace_id: getTraceId(),
                source: 'frontend',
                type: 'unhandled_rejection',
                name: 'Unhandled Promise Rejection',
                error_message: event.reason?.message || String(event.reason),
                error_stack: event.reason?.stack || 'No stack trace available',
                timestamp: new Date().toISOString(),
                duration_ms: performance.now(),
                metadata: {},
            };
            addToBatch(error_event);
            flushBatch();
        });
    }

    /**
     * Capture performance metrics
     */
    function capturePerformanceMetrics() {
        if (!window.PerformanceObserver) return;

        try {
            // Long tasks
            const longTaskObserver = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    const event_obj = {
                        trace_id: getTraceId(),
                        source: 'frontend',
                        type: 'performance_long_task',
                        name: 'Long Task',
                        duration_ms: entry.duration,
                        timestamp: new Date(entry.startTime + performance.timeOrigin).toISOString(),
                        metadata: {
                            duration: entry.duration,
                            startTime: entry.startTime,
                        },
                    };
                    addToBatch(event_obj);
                }
            });

            try {
                longTaskObserver.observe({ entryTypes: ['longtask'] });
            } catch (e) {
                // longtask not supported in all browsers
            }

            // Resource timing
            const resourceObserver = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    if (entry.name.includes('trace-collector')) continue; // Skip own calls

                    const event_obj = {
                        trace_id: getTraceId(),
                        source: 'frontend',
                        type: 'resource',
                        name: entry.name.split('/').pop() || entry.name,
                        duration_ms: entry.duration,
                        timestamp: new Date(entry.startTime + performance.timeOrigin).toISOString(),
                        metadata: {
                            type: entry.initiatorType,
                            duration: entry.duration,
                            size: entry.transferSize || 0,
                        },
                    };
                    addToBatch(event_obj);
                }
            });

            resourceObserver.observe({ entryTypes: ['resource'] });
        } catch (e) {
            console.warn('Performance monitoring error:', e);
        }
    }

    /**
     * Web Vitals rating helpers
     */
    function rateFCP(ms) { return ms <= 1800 ? 'good' : ms <= 3000 ? 'needs-improvement' : 'poor'; }
    function rateLCP(ms) { return ms <= 2500 ? 'good' : ms <= 4000 ? 'needs-improvement' : 'poor'; }
    function rateTTFB(ms) { return ms <= 800 ? 'good' : ms <= 1800 ? 'needs-improvement' : 'poor'; }
    function rateCLS(val) { return val <= 0.1 ? 'good' : val <= 0.25 ? 'needs-improvement' : 'poor'; }
    function rateINP(ms) { return ms <= 200 ? 'good' : ms <= 500 ? 'needs-improvement' : 'poor'; }

    /**
     * Capture Core Web Vitals
     */
    function captureWebVitals() {
        if (!window.PerformanceObserver) return;

        // FCP - First Contentful Paint
        try {
            const fcpObserver = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    if (entry.name === 'first-contentful-paint') {
                        webVitals.fcp = entry.startTime;
                        addToBatch({
                            trace_id: getTraceId(),
                            source: 'frontend',
                            type: 'web_vital',
                            name: 'FCP',
                            duration_ms: entry.startTime,
                            timestamp: new Date().toISOString(),
                            metadata: { metric: 'fcp', value: entry.startTime, rating: rateFCP(entry.startTime) }
                        });
                        fcpObserver.disconnect();
                    }
                }
            });
            fcpObserver.observe({ type: 'paint', buffered: true });
        } catch (e) { /* not supported */ }

        // LCP - Largest Contentful Paint
        try {
            let lcpValue = 0;
            const lcpObserver = new PerformanceObserver((list) => {
                const entries = list.getEntries();
                const last = entries[entries.length - 1];
                lcpValue = last.startTime;
                webVitals.lcp = lcpValue;
            });
            lcpObserver.observe({ type: 'largest-contentful-paint', buffered: true });
            // Report on visibility change or after timeout
            const reportLCP = () => {
                if (lcpValue > 0) {
                    addToBatch({
                        trace_id: getTraceId(),
                        source: 'frontend',
                        type: 'web_vital',
                        name: 'LCP',
                        duration_ms: lcpValue,
                        timestamp: new Date().toISOString(),
                        metadata: { metric: 'lcp', value: lcpValue, rating: rateLCP(lcpValue) }
                    });
                    lcpObserver.disconnect();
                }
            };
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') reportLCP();
            }, { once: true });
            setTimeout(reportLCP, 10000);
        } catch (e) { /* not supported */ }

        // CLS - Cumulative Layout Shift
        try {
            let clsValue = 0;
            const clsObserver = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    if (!entry.hadRecentInput) {
                        clsValue += entry.value;
                    }
                }
                webVitals.cls = clsValue;
            });
            clsObserver.observe({ type: 'layout-shift', buffered: true });
            const reportCLS = () => {
                addToBatch({
                    trace_id: getTraceId(),
                    source: 'frontend',
                    type: 'web_vital',
                    name: 'CLS',
                    duration_ms: 0,
                    timestamp: new Date().toISOString(),
                    metadata: { metric: 'cls', value: clsValue, rating: rateCLS(clsValue) }
                });
            };
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') reportCLS();
            }, { once: true });
            setTimeout(reportCLS, 10000);
        } catch (e) { /* not supported */ }

        // INP - Interaction to Next Paint
        try {
            let inpValue = 0;
            const inpObserver = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    if (entry.duration > inpValue) {
                        inpValue = entry.duration;
                        webVitals.inp = inpValue;
                    }
                }
            });
            inpObserver.observe({ type: 'event', buffered: true, durationThreshold: 16 });
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden' && inpValue > 0) {
                    addToBatch({
                        trace_id: getTraceId(),
                        source: 'frontend',
                        type: 'web_vital',
                        name: 'INP',
                        duration_ms: inpValue,
                        timestamp: new Date().toISOString(),
                        metadata: { metric: 'inp', value: inpValue, rating: rateINP(inpValue) }
                    });
                }
            }, { once: true });
        } catch (e) { /* not supported */ }

        // TTFB - Time to First Byte
        try {
            const navEntry = performance.getEntriesByType('navigation')[0];
            if (navEntry) {
                const ttfb = navEntry.responseStart - navEntry.requestStart;
                webVitals.ttfb = ttfb;
                addToBatch({
                    trace_id: getTraceId(),
                    source: 'frontend',
                    type: 'web_vital',
                    name: 'TTFB',
                    duration_ms: ttfb,
                    timestamp: new Date().toISOString(),
                    metadata: { metric: 'ttfb', value: ttfb, rating: rateTTFB(ttfb) }
                });
            }
        } catch (e) { /* not supported */ }
    }

    /**
     * Capture page lifecycle events
     */
    function capturePageLifecycle() {
        document.addEventListener('visibilitychange', () => {
            addToBatch({
                trace_id: getTraceId(),
                source: 'frontend',
                type: 'lifecycle',
                name: document.visibilityState === 'hidden' ? 'page_hidden' : 'page_visible',
                timestamp: new Date().toISOString(),
                duration_ms: performance.now(),
                metadata: { visibilityState: document.visibilityState }
            });
        });

        window.addEventListener('load', () => {
            const navEntry = performance.getEntriesByType('navigation')[0];
            if (navEntry) {
                addToBatch({
                    trace_id: getTraceId(),
                    source: 'frontend',
                    type: 'lifecycle',
                    name: 'page_load',
                    timestamp: new Date().toISOString(),
                    duration_ms: navEntry.loadEventEnd || performance.now(),
                    metadata: {
                        navigationType: navEntry.type,
                        domContentLoaded: navEntry.domContentLoadedEventEnd,
                        domComplete: navEntry.domComplete,
                        loadEvent: navEntry.loadEventEnd,
                        redirectCount: navEntry.redirectCount
                    }
                });
            }
        });
    }

    /**
     * Intercept console.error and console.warn
     */
    function interceptConsole() {
        const originalError = console.error;
        const originalWarn = console.warn;

        console.error = function (...args) {
            if (!_isSendingTrace) {
                const message = args.map(a => (typeof a === 'object' ? JSON.stringify(a) : String(a))).join(' ');
                const source = captureSourceLocation();
                addToBatch({
                    trace_id: getTraceId(),
                    source: 'frontend',
                    type: 'console_error',
                    name: 'console.error',
                    timestamp: new Date().toISOString(),
                    duration_ms: performance.now(),
                    metadata: { message: message.substring(0, 1000), _source: source }
                });
            }
            originalError.apply(console, args);
        };

        console.warn = function (...args) {
            if (!_isSendingTrace) {
                const message = args.map(a => (typeof a === 'object' ? JSON.stringify(a) : String(a))).join(' ');
                const source = captureSourceLocation();
                addToBatch({
                    trace_id: getTraceId(),
                    source: 'frontend',
                    type: 'console_warn',
                    name: 'console.warn',
                    timestamp: new Date().toISOString(),
                    duration_ms: performance.now(),
                    metadata: { message: message.substring(0, 1000), _source: source }
                });
            }
            originalWarn.apply(console, args);
        };
    }

    /**
     * Collect session/device context
     */
    function collectSessionContext() {
        const ctx = {
            screenWidth: screen.width,
            screenHeight: screen.height,
            viewportWidth: window.innerWidth,
            viewportHeight: window.innerHeight,
            devicePixelRatio: window.devicePixelRatio || 1,
            language: navigator.language,
            platform: navigator.platform || 'unknown',
            cookiesEnabled: navigator.cookieEnabled,
            online: navigator.onLine,
            colorDepth: screen.colorDepth,
        };

        if (navigator.connection) {
            ctx.connectionType = navigator.connection.effectiveType || 'unknown';
            ctx.connectionDownlink = navigator.connection.downlink;
            ctx.connectionRtt = navigator.connection.rtt;
            ctx.connectionSaveData = navigator.connection.saveData || false;
        }

        if (performance.memory) {
            ctx.jsHeapSizeLimit = performance.memory.jsHeapSizeLimit;
            ctx.totalJSHeapSize = performance.memory.totalJSHeapSize;
            ctx.usedJSHeapSize = performance.memory.usedJSHeapSize;
        }

        sessionContext = ctx;
        return ctx;
    }

    /**
     * Flush remaining traces before unload
     */
    function setupUnloadHandler() {
        // pagehide also fires when the page goes into the back/forward cache,
        // and hidden covers a closed tab on mobile, where pagehide may not fire.
        window.addEventListener('pagehide', () => flushBatch(true));
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') flushBatch(true);
        });
    }

    /**
     * Initialize Zamu
     */
    function init(userConfig = {}) {
        config = { ...DEFAULT_CONFIG, ...userConfig };
        const appNamed = Boolean(config.appId);
        if (!appNamed) config.appId = defaultAppId();

        // Must intercept fetch/xhr first so _originalFetch is set before sendTraces
        interceptFetch();
        interceptXhr();

        if (config.enableAutoCapture) {
            captureClicks();
            captureFormSubmissions();
        }

        if (config.enableErrors) {
            captureErrors();
            if (config.enableConsoleCapture) {
                interceptConsole();
            }
        }

        if (config.enablePerformance) {
            capturePerformanceMetrics();
            if (config.enableWebVitals) {
                captureWebVitals();
            }
        }

        if (config.enableLifecycleTracking) {
            capturePageLifecycle();
        }

        setupUnloadHandler();

        // Collect and send session context
        const ctx = collectSessionContext();
        addToBatch({
            trace_id: getTraceId(),
            source: 'frontend',
            type: 'session_context',
            name: 'session_start',
            timestamp: new Date().toISOString(),
            duration_ms: 0,
            metadata: ctx
        });

        let dashboard = null;
        try {
            dashboard = new URL('/dashboard.html', new URL(config.collectUrl, window.location?.href)).href;
        } catch (e) {
            // Leave it out.
        }
        console.log(
            'Zamu monitoring initialized: recording this page as app "' + config.appId + '"'
                + (appNamed ? '' : ' (its address; to name it, add data-app-id="your-app" to the script tag)'),
            {
                app: config.appId,
                traceId: getTraceId(),
                sendingTo: config.collectUrl,
                dashboard,
                environment: config.environment,
            }
        );
    }

    /**
     * Record custom event
     */
    function recordEvent(type, name, metadata = null) {
        const event_obj = createEvent(type, name, metadata);
        const source = captureSourceLocation();
        if (source) {
            event_obj.metadata = event_obj.metadata || {};
            event_obj.metadata._source = source;
        }
        addToBatch(event_obj);
    }

    /**
     * Record timing
     */
    function recordTiming(name, duration, metadata = null) {
        const source = captureSourceLocation();
        const meta = metadata || {};
        if (source) meta._source = source;
        const event_obj = {
            trace_id: getTraceId(),
            source: 'frontend',
            type: 'timing',
            name,
            duration_ms: duration,
            timestamp: new Date().toISOString(),
            metadata: meta,
        };
        addToBatch(event_obj);
    }

    /**
     * Record error
     */
    function recordError(message, stack = null, metadata = null) {
        const source = captureSourceLocation();
        const meta = metadata || {};
        if (source) meta._source = source;
        const event_obj = {
            trace_id: getTraceId(),
            source: 'frontend',
            type: 'error',
            name: 'Custom Error',
            error_message: message,
            error_stack: stack || new Error().stack,
            timestamp: new Date().toISOString(),
            duration_ms: performance.now(),
            metadata: meta,
        };
        addToBatch(event_obj);
    }

    /**
     * Set trace ID (useful when received from backend)
     */
    function setTraceId(id) {
        traceId = id;
    }

    /**
     * Flush all pending traces
     */
    function flush() {
        return new Promise((resolve) => {
            flushBatch();
            // Give some time for the request to complete
            setTimeout(resolve, 100);
        });
    }

    /**
     * Get current trace ID
     */
    function getTraceIdValue() {
        return getTraceId();
    }

    // Public API
    return {
        init,
        recordEvent,
        recordTiming,
        recordError,
        setTraceId,
        getTraceId: getTraceIdValue,
        flush,
        version: '0.3.1',

        // State inspection API
        getBatchSize: function () {
            return traceBatch.length;
        },
        getTotalEventsSent: function () {
            return totalEventsSent;
        },
        getLastFlushTime: function () {
            return lastFlushTime;
        },
        getEventLog: function (limit) {
            if (limit) return eventLog.slice(-limit);
            return [...eventLog];
        },
        getWebVitals: function () {
            return { ...webVitals };
        },
        getSessionContext: function () {
            return sessionContext ? { ...sessionContext } : null;
        },
        getBatchContents: function () {
            return [...traceBatch];
        },

        // Event listener API
        on: function (eventName, callback) {
            if (!eventListeners[eventName]) {
                eventListeners[eventName] = [];
            }
            eventListeners[eventName].push(callback);
        },
        off: function (eventName, callback) {
            if (eventListeners[eventName]) {
                eventListeners[eventName] = eventListeners[eventName].filter(fn => fn !== callback);
            }
        },

        // App ID API
        getAppId: function () { return config.appId; },
        setAppId: function (id) { config.appId = id; },
    };
})();

// Auto-initialize if data attribute is present: as soon as the script runs,
// so errors thrown by the page's own scripts while it loads are recorded.
// Without document.currentScript (rare), wait for the page to find the tag.
function _zamuAutoInit(script) {
    if (script?.hasAttribute('data-auto-init')) {
        const boolAttr = (name, def) => {
            const v = script.getAttribute(name);
            return v === null ? def : v !== 'false' && v !== '0';
        };
        const numAttr = (name, def) => {
            const v = script.getAttribute(name);
            return v === null ? def : (isNaN(+v) ? def : +v);
        };
        Zamu.init({
            collectUrl: script.getAttribute('data-collect-url') || _zamuDefaultCollectUrl(script),
            appId: script.getAttribute('data-app-id') || null,
            environment: script.getAttribute('data-environment') || 'development',
            sampleRate: numAttr('data-sample-rate', 1.0),
            batchSize: numAttr('data-batch-size', 10),
            batchTimeout: numAttr('data-batch-timeout', 5000),
            enableAutoCapture: boolAttr('data-enable-auto-capture', true),
            enableErrors: boolAttr('data-enable-errors', true),
            enablePerformance: boolAttr('data-enable-performance', true),
            enableConsoleCapture: boolAttr('data-enable-console-capture', true),
            enableLifecycleTracking: boolAttr('data-enable-lifecycle-tracking', true),
            enableWebVitals: boolAttr('data-enable-web-vitals', true),
            enableSourceCapture: boolAttr('data-enable-source-capture', true),
        });
    }
}

if (_zamuScript) {
    _zamuAutoInit(_zamuScript);
} else {
    document.addEventListener('DOMContentLoaded', () => {
        _zamuAutoInit(document.querySelector('script[src*="trace.js"]'));
    });
}
