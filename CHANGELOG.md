# Changelog

All notable changes to Zamu are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [0.3.1] - 2026-12-14

### Changed

- The Composer package holds only what Zamu needs to run: `bin/`, `config/`,
  `public/`, `src/`, `composer.json`, the README, the changelog and the
  license. The website, its build tools, the tests and the CI files stay in
  the repository and are no longer installed in your app (#64, #65).

### Security

- The website's build tools use vite 6.4.6 and esbuild 0.25.12, which fix 9
  advisories in the development server. They only concern building the
  website from this repository, not apps that install Zamu, and they take
  patch updates only (#64, #65).

## [0.3.0] - 2026-12-14

### Fixed

- JavaScript errors reach the dashboard. Errors thrown while the page loads
  are no longer lost, errors are sent at once instead of waiting for the next
  batch, events still waiting are sent when you leave the page, and
  `error` and `unhandled_rejection` mark their trace as failed (#47, #49).

### Changed

- Every event says which app and page it comes from. Without an `appId`, the
  browser uses the page's host (`localhost:8000`) and PHP uses the
  `X-App-ID` header sent by `trace.js`, then the request's host, instead of
  no app at all. Every browser event carries its page URL, and the browser
  console says which app the page is recorded as (#48, #50).
- The dashboard, the trace page and the example pages have a new look, in the
  same colours, with a light and a dark theme. The demo app shows the trace
  building up live, on one line per kind of event (#57, #58, #59, #60).
- `database.retention_days` set to 0 or to something that is not a positive
  number now means the default, 30 days. It used to make the cleanup delete
  every trace (#61, #62).
- `vendor/bin/zamu` prints the database file from the project folder
  (`vendor/wepesi/zamu/data/traces.sqlite`), like the dashboard (#61, #62).

### Added

- The dashboard has an App column in its tables, and its Errors tab can be
  filtered by app and refreshes by itself (#47, #48, #49, #50).
- The dashboard's Database Maintenance card says how many days the cleanup
  keeps and where to change it, and how to delete every trace.
  `/api/health` gives the database file, the configuration file and the
  retention days (#61, #62).
- The documentation is Markdown in `docs/`, ordered from setup to recording,
  editable on GitHub, and published as pages of the website with a sidebar
  and search (#51, #53, #54, #55, #56).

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

[0.3.1]: https://github.com/bim-g/zamu/releases/tag/v0.3.1
[0.3.0]: https://github.com/bim-g/zamu/releases/tag/v0.3.0
[0.2.0]: https://github.com/bim-g/zamu/releases/tag/v0.2.0
[0.1.0]: https://github.com/bim-g/zamu/releases/tag/v0.1.0
