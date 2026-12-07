# AuditYourStore for WordPress

Source code of the two WordPress plugins of [AuditYourStore](https://ai.audityourstore.com):

* **AuditYourStore** (`plugins/wordpress/audityourstore`): a free audit of your site, the points to fix, previews and A/B tests.
* **AuditYourStore A/B Testing** (`plugins/wordpress/audityourstore-ab-testing`): the A/B tests only.

Both plugins share one core (`plugins/wordpress/core`). The build copies it into each plugin as `includes/core`.

License: GPLv2 or later (see LICENSE).

## Build the zips

```
node scripts/build-wp-plugins.mjs
```

Writes `plugins/wordpress/dist/audityourstore.zip` and `plugins/wordpress/dist/audityourstore-ab-testing.zip`. Node 18 or later; no other tools.

## The one built file: core/assets/funnel.js

Every PHP, CSS and JS file in the plugins is written by hand and shipped as it is, except `core/assets/funnel.js` (the
"Where your visitors leak out" funnel on Home). It is built, not minified, from the TypeScript in `apps/web/lib` (the same folder names as in our own repository, so the
build gives the same file):

```
npm install
npm run build:funnel
```

The result is the same file, byte for byte. `apps/web/lib/report-funnel-plugin.ts` only describes the shape of the
numbers the AuditYourStore service sends; the build removes it.

## Where the work happens

This repository is a published copy of the plugin code. We develop it in our own repository and copy every release
here, so each version on WordPress.org has its source here.
