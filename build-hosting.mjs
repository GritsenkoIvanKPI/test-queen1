// Files for the hosting (ukraine.com.ua): node build-hosting.mjs
//
// Result in "Hosting upload/":
//   public_html/            everything that goes into the site's root folder on the hosting
//   queen-site.zip          the same as one archive (upload it and unpack it in the File Manager)
//
// It rebuilds every page first, then adds the server part from hosting/ (.htaccess, api/lead.php).
// api/config.php holds the Telegram keys: a filled-in copy from the previous build is kept,
// otherwise hosting/api/config.php (local only, never in git) or the empty template is used.
// The admin panel is not included: it needs Node.js (Vercel), which PHP hosting does not run.
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { createSite } from './lib/render.mjs';
import { loadData } from './lib/data.mjs';

const ROOT = path.dirname(fileURLToPath(import.meta.url));
const OUT_ROOT = path.join(ROOT, 'Hosting upload');
const OUT = path.join(OUT_ROOT, 'public_html');
const CFG = path.join(OUT, 'api', 'config.php');
const filled = (text) => /'(telegram_bot_token|resend_api_key|mail_from)'\s*=>\s*'[^']+'/.test(text || '');

// 1. Keep the keys from the previous build
const read = (f) => (fs.existsSync(f) ? fs.readFileSync(f, 'utf8') : null);
const config = [read(CFG), read(path.join(ROOT, 'hosting', 'api', 'config.php'))].find(filled)
  || read(path.join(ROOT, 'hosting', 'api', 'config.example.php'));

// 2. Fresh pages
execFileSync(process.execPath, ['build.mjs'], { cwd: ROOT, stdio: 'inherit' });

// 3. Copy the site: generated pages and folders, assets and root files
fs.rmSync(OUT, { recursive: true, force: true });
fs.mkdirSync(OUT, { recursive: true });
const top = new Set(createSite(loadData()).pages().map((p) => p.file.split('/')[0]));
for (const name of [...top, 'assets', 'robots.txt', 'favicon.ico', 'apple-touch-icon.png', 'site.webmanifest']) {
  fs.cpSync(path.join(ROOT, name), path.join(OUT, name), { recursive: true, filter: (src) => !/\.DS_Store$/.test(src) });
}

// Leave out photos and files that no page, style or script refers to (e.g. images replaced in the admin)
const texts = [], assets = [];
(function walk(dir) {
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) walk(p);
    else {
      const rel = path.relative(OUT, p).split(path.sep).join('/');
      if (rel.startsWith('assets/')) assets.push(rel);
      if (/\.(html|css|js|xml|webmanifest)$/.test(e.name)) texts.push(fs.readFileSync(p, 'utf8'));
    }
  }
})(OUT);
const used = texts.join('\n');
const unused = assets.filter((rel) => !used.includes('/' + rel));
for (const rel of unused) fs.rmSync(path.join(OUT, rel));
if (unused.length) console.log(`Left out ${unused.length} unused files.`);

// 4. Server part
fs.cpSync(path.join(ROOT, 'hosting', '.htaccess'), path.join(OUT, '.htaccess'));
fs.mkdirSync(path.join(OUT, 'api'), { recursive: true });
fs.cpSync(path.join(ROOT, 'hosting', 'api', 'lead.php'), path.join(OUT, 'api', 'lead.php'));
fs.writeFileSync(CFG, config);
fs.cpSync(path.join(ROOT, 'TELEGRAM_SETUP.md'), path.join(OUT_ROOT, 'TELEGRAM_SETUP.md'));

// 5. One archive for upload
const zip = path.join(OUT_ROOT, 'queen-site.zip');
fs.rmSync(zip, { force: true });
execFileSync('zip', ['-qr', '-X', zip, '.', '-x', '*.DS_Store'], { cwd: OUT });

const size = (f) => (fs.statSync(f).size / 1048576).toFixed(1) + ' MB';
console.log(`\nReady: "Hosting upload/public_html" and queen-site.zip (${size(zip)}).`);
console.log(filled(config) ? 'api/config.php: keys are filled in.' : 'api/config.php: empty — add the Telegram bot token and chat id (see TELEGRAM_SETUP.md).');
