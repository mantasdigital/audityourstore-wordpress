// Builds core/assets/funnel.js from apps/web/lib (readable, not minified). Same settings as the AuditYourStore
// build, so the output is byte-for-byte the file in the plugin:  npm install && npm run build:funnel
import { writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import esbuild from 'esbuild';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const BANNER = "/*!\n * AuditYourStore funnel: draws your store's conversion funnel (steps, drop-offs, typical numbers) from the numbers\n * the AuditYourStore service sends for your own site. Readable source and build:\n * https://github.com/mantasdigital/audityourstore-wordpress (apps/web/lib, npm run build:funnel).\n * No network calls, no cookies; it only stores \"prompt hidden\" in localStorage.\n * License: GPLv2 or later.\n */";
const r = await esbuild.build({
  entryPoints: [join(ROOT, 'apps/web/lib/report-funnel-widget.ts')], absWorkingDir: ROOT, bundle: true, write: false, format: 'iife', globalName: 'AudityFunnel',
  platform: 'browser', target: 'es2018', minify: false, legalComments: 'none', logLevel: 'error', charset: 'utf8', banner: { js: BANNER },
});
writeFileSync(join(ROOT, 'plugins/wordpress/core/assets/funnel.js'), r.outputFiles[0].text.replace(/\r/g, ''));
console.log('written plugins/wordpress/core/assets/funnel.js');
