'use strict';
/**
 * A fresh sample site for the browser sweeps: a new temporary database filled by seed_sample_data(), served by
 * `php -S` on a free port with FC_I18N_STRICT=1 (the same set-up as tools/check-pages.php). Each run gets its own
 * database, because the website forms take only 8 messages an hour from one address.
 *
 *   const site = await startSite();   // { base: 'http://127.0.0.1:PORT/', db, stop() }
 */
const fs = require('fs');
const os = require('os');
const net = require('net');
const path = require('path');
const { spawn, spawnSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..', '..');

function freePort() {
  return new Promise((resolve, reject) => {
    const srv = net.createServer();
    srv.unref();
    srv.on('error', reject);
    srv.listen(0, '127.0.0.1', () => { const { port } = srv.address(); srv.close(() => resolve(port)); });
  });
}

async function startSite() {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'fc-site-'));
  const db = path.join(dir, 'site.sqlite');
  // Several workers: a one-thread `php -S` stalls every request behind a connection the browser opened early and left idle (preconnect),
  // which showed up as random waitForURL timeouts. SQLite runs in WAL with a busy timeout, so parallel requests are safe.
  const env = { ...process.env, FC_DB_PATH: db, FC_I18N_STRICT: '1', PHP_CLI_SERVER_WORKERS: process.env.PHP_CLI_SERVER_WORKERS || '4' };
  // FC_DB_DRIVER=pgsql: a throwaway schema on the local PostgreSQL server instead of the SQLite file
  if (process.env.FC_DB_DRIVER === 'pgsql') env.FC_DB_SCHEMA = 'fc_scratch_' + require('crypto').randomBytes(6).toString('hex');
  const seed = spawnSync('php', ['-r', 'require "includes/functions.php"; require "tools/lib/sample_data.php"; seed_sample_data(db());'], { cwd: ROOT, env, encoding: 'utf8' });
  if (seed.status !== 0) throw new Error(`Seeding the sample site failed:\n${seed.stdout}${seed.stderr}`);
  const port = await freePort();
  const server = spawn('php', ['-d', 'display_errors=1', '-S', `127.0.0.1:${port}`, '-t', ROOT], { cwd: ROOT, env, stdio: 'ignore' });
  const stop = () => {
    try { server.kill(); } catch { /* already gone */ }
    if (env.FC_DB_SCHEMA) spawnSync('php', ['-r', `require "includes/db.php"; db_connect()->exec("DROP SCHEMA IF EXISTS ${env.FC_DB_SCHEMA} CASCADE");`], { cwd: ROOT, env, encoding: 'utf8' });
    fs.rmSync(dir, { recursive: true, force: true });
  };
  process.on('exit', stop);
  for (let i = 0; i < 100; i++) {
    const up = await new Promise(res => { const s = net.connect(port, '127.0.0.1', () => { s.end(); res(true); }); s.on('error', () => res(false)); });
    if (up) return { base: `http://127.0.0.1:${port}/`, db, stop };
    await new Promise(r => setTimeout(r, 100));
  }
  stop();
  throw new Error('php -S did not start');
}

/** The addresses tools/check-pages.php visits: { public: [...], admin: [...], portal: [...] } */
function pageList() {
  const r = spawnSync('php', ['tools/check-pages.php', '--list'], { cwd: ROOT, encoding: 'utf8', maxBuffer: 16 << 20 });
  if (r.status !== 0) throw new Error(`php tools/check-pages.php --list failed:\n${r.stdout}${r.stderr}`);
  return JSON.parse(r.stdout);
}

module.exports = { startSite, pageList, ROOT };
