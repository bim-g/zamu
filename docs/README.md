# Zamu documentation

Zamu follows what happens when someone uses your PHP app: the click in the browser, the request it sent, what PHP did with it and what went wrong, on one timeline, on your machine. To see the result first, open the [live demo](https://bim-g.github.io/zamu/demo/dashboard.html).

These pages are also on the website, with a sidebar and search: <https://bim-g.github.io/zamu/setup.html>.

Read in this order:

1. **[Set up](setup.md)**: install and start Zamu, add the browser script and its options, start Zamu in PHP with `Zamu::init()` and its options, and check that it works. It also says what each side records by itself: most things in the browser, nothing in PHP.
2. **[Recording](recording.md)**: what to record beyond that, in the browser and in PHP.
3. **[In a real app](guides.md)**: keeping it out of production, frameworks, a frontend on another port, background jobs, several apps, Hitilafu, where traces are stored.
4. **[Troubleshooting](troubleshooting.md)**: no traces, missing errors, PHP in a separate trace, CORS errors.
5. **[Reference](reference.md)**: the command line, the configuration, the browser SDK, the PHP SDK, the HTTP API and the stored data.

## Editing these pages

These pages are plain Markdown in the [`docs/`](https://github.com/bim-g/zamu/tree/master/docs) folder. To fix or improve one, open it on GitHub and use the pencil button, or follow "Edit this page on GitHub" at the bottom of its page on the website: GitHub opens a pull request for your change. When a change in the code changes what Zamu does, update the page in the same pull request.

The website at <https://bim-g.github.io/zamu/> is built from `docs/` and published by GitHub Actions on every push to `master`:

| Source | Becomes |
|---|---|
| `docs/*.md` (except this file) | the documentation pages, by [VitePress](https://vitepress.dev) (`docs/.vitepress/config.mjs`: sidebar, search) |
| `docs/public/` | the landing page and its files, copied as they are |
| `docs/demo/` | the live demo: the real dashboard with sample traces recorded by the library |

To work on it locally, `npm install`, then `npm run docs:dev` for the documentation with live reload, or `bash docs/build.sh` for the whole site.

## Contributing

```bash
git clone https://github.com/bim-g/zamu.git
cd zamu
composer install
composer test        # PHPUnit, PHP 8.1 or newer
composer test-js     # trace.js, Node.js 22 or newer
npm install          # VitePress, for the website
bash docs/build.sh   # the website, into _site/
```

Report problems and ideas in the [issue tracker](https://github.com/bim-g/zamu/issues).
