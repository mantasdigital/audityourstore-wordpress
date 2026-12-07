// Builds the two WordPress plugin zips from plugins/wordpress:
//   audityourstore.zip             = plugins/wordpress/audityourstore            + core -> includes/core
//   audityourstore-ab-testing.zip  = plugins/wordpress/audityourstore-ab-testing + core -> includes/core
// The A/B plugin's copy of the core gets its own text domain (WordPress.org: text domain = slug); nothing else changes.
// Pure node (no zip binary): stored + deflated entries, fixed dates, sorted names, so the same source gives the same zip.
// Usage: node scripts/build-wp-plugins.mjs [--out <dir>]   (default plugins/wordpress/dist; the deploy script runs it)
import { readFileSync, writeFileSync, readdirSync, statSync, mkdirSync, rmSync } from 'node:fs';
import { join, dirname, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { deflateRawSync } from 'node:zlib';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const SRC = join(ROOT, 'plugins/wordpress');
const outArg = process.argv.indexOf('--out');
const OUT = outArg > 0 ? process.argv[outArg + 1] : join(SRC, 'dist');

export const PLUGINS = [
  { slug: 'audityourstore', domain: 'audityourstore' },
  { slug: 'audityourstore-ab-testing', domain: 'audityourstore-ab-testing' },
];
const SKIP = /(^|\/)(\.|node_modules|dist|build)(\/|$)|\.(md|log|zip)$/;

const walk = (dir) => readdirSync(dir).flatMap((n) => {
  const p = join(dir, n);
  if (SKIP.test(relative(SRC, p).replace(/\\/g, '/'))) return [];
  return statSync(p).isDirectory() ? walk(p) : [p];
});

/** The files of one plugin: [path inside the zip, contents]. */
export function pluginFiles(slug, domain) {
  const files = [];
  for (const f of walk(join(SRC, slug))) files.push([`${slug}/${relative(join(SRC, slug), f).replace(/\\/g, '/')}`, readFileSync(f)]);
  for (const f of walk(join(SRC, 'core'))) {
    let buf = readFileSync(f);
    if (domain !== 'audityourstore' && f.endsWith('.php')) {
      // the text domain argument of every translation call, and only that
      buf = Buffer.from(buf.toString('utf8').replace(/'audityourstore'(\s*\))/g, `'${domain}'$1`), 'utf8');
    }
    files.push([`${slug}/includes/core/${relative(join(SRC, 'core'), f).replace(/\\/g, '/')}`, buf]);
  }
  return files.sort((a, b) => a[0].localeCompare(b[0]));
}

// ---- a small zip writer (PKZIP 2.0: deflate, CRC-32, no extra fields) ----
const CRC = new Int32Array(256).map((_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c; });
const crc32 = (buf) => { let c = -1; for (const b of buf) c = CRC[(c ^ b) & 0xff] ^ (c >>> 8); return (c ^ -1) >>> 0; };
const DOS_TIME = 0, DOS_DATE = ((2026 - 1980) << 9) | (12 << 5) | 2; // 2 Dec 2026 00:00, fixed

export function zip(entries) {
  const locals = [], centrals = [];
  let offset = 0;
  for (const [name, data] of entries) {
    const nameBuf = Buffer.from(name, 'utf8');
    const deflated = deflateRawSync(data, { level: 9 });
    const useDeflate = deflated.length < data.length;
    const body = useDeflate ? deflated : data;
    const crc = crc32(data);
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(20, 4); local.writeUInt16LE(0x0800, 6);
    local.writeUInt16LE(useDeflate ? 8 : 0, 8); local.writeUInt16LE(DOS_TIME, 10); local.writeUInt16LE(DOS_DATE, 12);
    local.writeUInt32LE(crc, 14); local.writeUInt32LE(body.length, 18); local.writeUInt32LE(data.length, 22);
    local.writeUInt16LE(nameBuf.length, 26); local.writeUInt16LE(0, 28);
    locals.push(local, nameBuf, body);
    const central = Buffer.alloc(46);
    central.writeUInt32LE(0x02014b50, 0); central.writeUInt16LE(0x031e, 4); central.writeUInt16LE(20, 6); central.writeUInt16LE(0x0800, 8);
    central.writeUInt16LE(useDeflate ? 8 : 0, 10); central.writeUInt16LE(DOS_TIME, 12); central.writeUInt16LE(DOS_DATE, 14);
    central.writeUInt32LE(crc, 16); central.writeUInt32LE(body.length, 20); central.writeUInt32LE(data.length, 24);
    central.writeUInt16LE(nameBuf.length, 28); central.writeUInt32LE((0o100644 << 16) >>> 0, 38); central.writeUInt32LE(offset, 42);
    centrals.push(central, nameBuf);
    offset += 30 + nameBuf.length + body.length;
  }
  const cd = Buffer.concat(centrals);
  const end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(entries.length, 8); end.writeUInt16LE(entries.length, 10);
  end.writeUInt32LE(cd.length, 12); end.writeUInt32LE(offset, 16);
  return Buffer.concat([...locals, cd, end]);
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  mkdirSync(OUT, { recursive: true });
  for (const p of PLUGINS) {
    const files = pluginFiles(p.slug, p.domain);
    const file = join(OUT, `${p.slug}.zip`);
    rmSync(file, { force: true });
    writeFileSync(file, zip(files));
    console.log(`built ${relative(ROOT, file)} (${files.length} files, ${statSync(file).size} bytes)`);
  }
}
