// Starts the store on WordPress Playground. First run installs everything; later runs reuse ./site.
import { readFileSync, writeFileSync, existsSync, mkdirSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { resolve } from 'node:path';

const root = resolve(import.meta.dirname, '..');
const env = {};
const envFile = resolve(root, '.env');
if (!existsSync(envFile)) { console.error('Missing .env - run: cp .env.example .env'); process.exit(1); }
for (const line of readFileSync(envFile, 'utf8').split(/\r?\n/)) {
  const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);
  if (m) env[m[1]] = m[2];
}
const port = env.PORT || '8080';

// Config handed to setup/setup.php (gitignored; contains the admin password).
writeFileSync(resolve(root, 'setup/config.json'), JSON.stringify({
  admin_user: env.WP_ADMIN_USER, admin_password: env.WP_ADMIN_PASSWORD, admin_email: env.WP_ADMIN_EMAIL,
  store_name: env.STORE_NAME, author_name: env.AUTHOR_NAME,
  fee_addis: Number(env.SHIP_FEE_ADDIS || 100), fee_other: Number(env.SHIP_FEE_OTHER || 300),
}, null, 2));

mkdirSync(resolve(root, 'site'), { recursive: true });
const args = [
  'server',
  '--port', port,
  '--site-url', `http://localhost:${port}`,
  '--blueprint', resolve(root, 'blueprint.json'),
  '--mount-dir-before-install', resolve(root, 'site'), '/wordpress',
  // wp-content is bind-mounted above; place generated page-cache files in a
  // writable Playground path instead of the read-only mounted theme tree.
  '--mount-dir', resolve(root, 'site/wp-content/cache/bs'), '/wordpress/wp-content/cache/bs',
  '--mount-dir', resolve(root, 'setup'), '/setup',
  '--mount-dir', resolve(root, 'wp-content/themes/bookstore-child'), '/wordpress/wp-content/themes/bookstore-child',
  '--define-bool', 'WP_CACHE', 'true',
  '--wordpress-install-mode', existsSync(resolve(root, 'site/wp-config.php')) ? 'install-from-existing-files-if-needed' : 'download-and-install',
];
const cli = resolve(root, 'node_modules/@wp-playground/cli/wp-playground.js');
const child = spawn(process.execPath, [cli, ...args], { stdio: 'inherit', cwd: root });
child.on('exit', (c) => process.exit(c ?? 0));
