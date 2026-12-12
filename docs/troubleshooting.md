# Troubleshooting

- [The dashboard shows no traces](#the-dashboard-shows-no-traces)
- [A JavaScript error is not in the Errors tab](#a-javascript-error-is-not-in-the-errors-tab)
- [A PHP error is not in the trace](#a-php-error-is-not-in-the-trace)
- [PHP's events are in a separate trace](#phps-events-are-in-a-separate-trace)
- [PHP records, but nothing appears](#php-records-but-nothing-appears)
- [Requests fail with a CORS error](#requests-fail-with-a-cors-error)
- ["Zamu SDK not initialized"](#zamu-sdk-not-initialized)

## The dashboard shows no traces

- Is `vendor/bin/zamu` still running, on the port the script tag uses?
- Does the browser console say "Zamu monitoring initialized"? If not, the script did not load: check its address in the Network tab.
- Events are sent in batches: wait five seconds, or call `Zamu.flush()` in the console.
- Is an "App" filter set in the dashboard?

## A JavaScript error is not in the Errors tab

- **Was it typed in the browser's DevTools console?** Browsers do not report errors from code run in the console to the page, so no script can record them. To test, make the page throw: add `<button onclick="notAFunction()">Break</button>` and click it, or run `setTimeout(() => { throw new Error('test') })` in the console (the timer runs as page code).
- Does the page load `trace.js` before its own scripts, in the `<head>`? Errors thrown before it runs are not seen.
- Is an "App" filter set in the dashboard? The Errors tab follows it.
- Errors from a script on another origin reach the page as "Script error." with no details, unless that script is loaded with `crossorigin` and served with CORS headers.

Errors are sent as soon as they happen, and the Errors tab refreshes every ten seconds while it is open.

## A PHP error is not in the trace

PHP records nothing by itself, errors included. Record uncaught exceptions and fatal errors with the handlers in [Record uncaught errors](setup.md#record-uncaught-errors), or, in a framework, from its error reporter ([Frameworks](guides.md#frameworks)). A handler set with `set_exception_handler()` does not run when a framework catches the exception first.

## PHP's events are in a separate trace

- Was the request made with `fetch()` or `XMLHttpRequest`? Links and classic forms start a new trace (see [How it works](setup.md#how-it-works)).
- Is the request's `X-Trace-ID` header there? Look at it in the browser's Network tab.
- Does PHP see it? A proxy in front of PHP can drop unknown headers; `$_SERVER['HTTP_X_TRACE_ID']` should hold it.
- Was `Zamu::init()` given a `traceId` of its own? That one wins over the header.

## PHP records, but nothing appears

Your app and `vendor/bin/zamu` use different database files. Compare the "Database" line printed by `vendor/bin/zamu` with the file your app uses, and set `ZAMU_DATABASE` for both (see [Where traces are stored](guides.md#where-traces-are-stored)). Recording never stops your app: write errors go to PHP's error log, so look there too.

## Requests fail with a CORS error

The request goes to another origin, which does not allow the `X-Trace-ID` header. For your own API, allow it (see [A frontend on another port](guides.md#a-frontend-on-another-port)). For a third-party service you cannot change, leave the script out of the pages that call it.

## "Zamu SDK not initialized"

A `Zamu::record...()` method was called before `Zamu::init()`. Start Zamu earlier, or check `Zamu::isInitialized()` first.
