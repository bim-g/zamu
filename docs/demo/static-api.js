// Serves the dashboard's and trace page's API requests from the answers
// recorded in api.js when the site was built, in place of Zamu's server.
(function () {
    'use strict';

    var answers = window.ZAMU_DEMO_API || {};
    var originalFetch = window.fetch;

    // Same key as docs/demo/build.php: the path, then the parameters sorted by name.
    function key(path, params) {
        var names = Object.keys(params).sort();
        if (!names.length) {
            return path;
        }
        return path + '?' + names.map(function (name) {
            return encodeURIComponent(name) + '=' + encodeURIComponent(params[name]);
        }).join('&');
    }

    function respond(status, body, type) {
        return Promise.resolve(new Response(body, {
            status: status,
            headers: { 'Content-Type': type || 'application/json' }
        }));
    }

    function answer(url, method) {
        var parsed = new URL(url, 'http://demo.invalid');
        var path = parsed.pathname;
        var params = {};
        parsed.searchParams.forEach(function (value, name) {
            params[name] = value;
        });

        if (method !== 'GET') {
            if (path === '/api/cleanup') {
                return respond(200, JSON.stringify({ success: true, message: 'This demo is read-only: nothing was deleted.' }));
            }
            return respond(200, JSON.stringify({ success: true }));
        }

        var appOnly = params.app_id ? { app_id: params.app_id } : {};
        var found = path === '/api/export'
            ? answers[key(path, { format: params.format || 'json' })]
            : answers[key(path, params)] || answers[key(path, appOnly)] || answers[path];
        if (!found) {
            return respond(404, JSON.stringify({ error: 'Not found in this demo' }));
        }
        var type = params.format === 'csv' ? 'text/csv' : 'application/json';
        return respond(found.status, found.body, type);
    }

    window.fetch = function (input, init) {
        var url = typeof input === 'string' ? input : (input && input.url) || String(input);
        if (url.indexOf('/api/') === 0) {
            var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
            return answer(url, method);
        }
        return originalFetch.apply(window, arguments);
    };

    // A note on the page, unless it is shown inside the site's home page.
    if (window.top === window) {
        document.addEventListener('DOMContentLoaded', function () {
            var note = document.createElement('div');
            note.setAttribute('role', 'note');
            note.style.cssText = 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:9999;'
                + 'max-width:calc(100% - 32px);padding:10px 16px;border-radius:8px;background:#1f2328;color:#fff;'
                + 'font:14px/1.4 system-ui,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,.25)';
            note.innerHTML = 'Demo: sample traces recorded when this site was built. '
                + '<a href="https://github.com/bim-g/zamu/blob/master/docs/setup.md" style="color:#9ecbff">Run Zamu</a> to see your own.';
            document.body.appendChild(note);
        });
    }
})();
