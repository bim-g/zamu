import { defineConfig } from 'vitepress';

// The documentation pages are the Markdown files in docs/, the same files
// GitHub shows: edit them there or here, never in the built site.
// The landing page (public/index.html) and the live demo (built into demo/
// by docs/demo/build.php) are plain files next to these pages.

const REPOSITORY = 'https://github.com/bim-g/zamu';

// Heading anchors as GitHub makes them, so a link such as
// setup.md#1-install-and-start works on GitHub and on the website alike.
function githubSlug(text) {
  return text
    .trim()
    .toLowerCase()
    .replace(/<[^>]*>/g, '')
    .replace(/[^\p{L}\p{N}_\- ]/gu, '')
    .replace(/ /g, '-');
}

export default defineConfig({
  base: process.env.DOCS_BASE || '/zamu/',
  title: 'Zamu',
  description: 'Local tracing for PHP apps: follow a browser action through its requests to what PHP did, in a dashboard on your machine.',
  lang: 'en',
  // docs/README.md is the contents page for GitHub; the demo folder holds build scripts.
  srcExclude: ['README.md', 'demo/**'],
  lastUpdated: true,
  head: [['link', { rel: 'icon', href: `${process.env.DOCS_BASE || '/zamu/'}favicon.svg`, type: 'image/svg+xml' }]],

  markdown: {
    anchor: { slugify: githubSlug },
  },

  themeConfig: {
    logo: '/favicon.svg',
    // The landing page is a plain page, not part of the documentation app.
    logoLink: { link: process.env.DOCS_BASE || '/zamu/', target: '_self' },

    nav: [
      { text: 'Set up', link: '/setup' },
      { text: 'Reference', link: '/reference' },
      { text: 'Live demo', link: `${process.env.DOCS_BASE || '/zamu/'}demo/dashboard.html`, target: '_self' },
      { text: 'Releases', link: `${REPOSITORY}/releases` },
    ],

    sidebar: [
      {
        text: 'Set up',
        items: [
          { text: 'How it works', link: '/setup#how-it-works' },
          { text: '1. Install and start', link: '/setup#1-install-and-start' },
          { text: '2. Set up the browser', link: '/setup#2-set-up-the-browser' },
          { text: '3. Set up PHP', link: '/setup#3-set-up-php' },
          { text: '4. Check that it works', link: '/setup#4-check-that-it-works' },
        ],
      },
      {
        text: 'Recording',
        items: [
          { text: 'In the browser', link: '/recording#in-the-browser' },
          { text: 'In PHP', link: '/recording#in-php' },
        ],
      },
      {
        text: 'In a real app',
        items: [
          { text: 'Keeping it out of production', link: '/guides#keeping-it-out-of-production' },
          { text: 'Frameworks', link: '/guides#frameworks' },
          { text: 'A frontend on another port', link: '/guides#a-frontend-on-another-port' },
          { text: 'Background jobs and scripts', link: '/guides#background-jobs-and-scripts' },
          { text: 'Several apps', link: '/guides#several-apps' },
          { text: 'With Hitilafu', link: '/guides#with-hitilafu' },
          { text: 'Where traces are stored', link: '/guides#where-traces-are-stored' },
          { text: 'Cleaning up and deleting traces', link: '/guides#cleaning-up-old-traces' },
        ],
      },
      { text: 'Troubleshooting', link: '/troubleshooting' },
      {
        text: 'Reference',
        items: [
          { text: 'Command line', link: '/reference#command-line' },
          { text: 'Configuration', link: '/reference#configuration' },
          { text: 'Browser SDK', link: '/reference#browser-sdk' },
          { text: 'PHP SDK', link: '/reference#php-sdk' },
          { text: 'HTTP API', link: '/reference#http-api' },
          { text: 'Stored data', link: '/reference#stored-data' },
        ],
      },
    ],

    outline: { level: [2, 3] },
    editLink: {
      pattern: `${REPOSITORY}/edit/master/docs/:path`,
      text: 'Edit this page on GitHub',
    },
    search: { provider: 'local' },
    socialLinks: [{ icon: 'github', link: REPOSITORY }],
    footer: {
      message: 'Released under the Apache License 2.0.',
    },
  },
});
