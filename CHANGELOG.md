# Changelog

All notable changes to Zamu are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.2.0] - 2026-12-12

### Changed

- The default port is 8765 instead of 8000, which the traced app often uses
  (`php -S`, `php artisan serve`, `symfony serve`). If you used the default,
  change the `trace.js` address in your pages to `http://localhost:8765`, or
  start Zamu with `--port=8000` (#39, #40).
- `/` opens the dashboard. The page that was there is now `examples.html`,
  linked from the dashboard, and no longer records itself into your trace
  database (#41, #42).

### Added

- When there are no traces yet, the dashboard shows the `trace.js` line to add
  to your app (#41, #42).
- The project name is shown in the dashboard header, the tab titles, the start
  message and `/api/health`. It is the folder that holds `vendor/`, or
  `ZAMU_PROJECT`, or `project` in `config.json` (#43, #44).

### Fixed

- `vendor/bin/zamu` stops with an error that names a free port when its port
  is already in use. On Windows a second Zamu (for another project) used to
  start on the same port, and the first one received its events (#39, #40).

## [0.1.0] - 2026-12-12

First public release.

### Added

- Composer package `wepesi/zamu` (PHP 8.0 or later), with the `bin/zamu`
  command to start the dashboard on your machine (#1, #10).
- `Wepesi\Zamu\Config` finds the trace database in one place: the data path
  you pass, then the `ZAMU_DATABASE` environment variable, then
  `database.path` in `config.json`, then `data/traces.sqlite`. Relative paths
  start from the package root (#2, #16).
- `Zamu::recordException()` records an exception you caught yourself on the
  current trace (#27, #28).
- PHPUnit tests, JavaScript tests for the browser SDK (`composer test-js`),
  and CI on PHP 8.0 to 8.4 and Node 24 (#8, #15, #23).
- Documentation site at https://bim-g.github.io/zamu/ with a live demo of the
  dashboard (#31, #32).
- Apache-2.0 license (#29, #30) and a logo (#33, #34).

### Fixed

- The dashboard API and `Zamu::init()` used two different databases (#2, #16).
- Several PHP actions or errors on one trace overwrote each other; each is now
  kept as its own event (#3, #17).
- Errors that are not `Exception`, such as `TypeError`, were not caught or
  recorded (#4, #19).
- A batch with a bad item, or a body that is not JSON, made the server fail;
  it now answers 400 (#18, #20).
- Query parameters are checked and capped, and PHP errors are no longer
  printed in API answers (#21, #22).
- `fetch()` lost the `X-Trace-ID` header when the page passed its own
  headers (#5, #23).
- A `fetch()` answer with status 400 or above was not recorded as an
  error (#6, #24).
- An XHR was not recorded when the page set `onreadystatechange` after
  `send()` (#7, #25).
- Links from the index page to the documentation gave 404 (#13, #14).

### Changed

- One README and one reference replace the seven older documents (#9, #26).
- Emoji removed from the dashboard and docs (#11, #12).

[0.2.0]: https://github.com/bim-g/zamu/releases/tag/v0.2.0
[0.1.0]: https://github.com/bim-g/zamu/releases/tag/v0.1.0
