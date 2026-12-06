import { cpSync, mkdirSync, existsSync } from 'node:fs'; import { resolve } from 'node:path';
const root = resolve(import.meta.dirname, '..');
if (!existsSync(resolve(root, 'site'))) { console.error('No site to back up'); process.exit(1); }
const dest = resolve(root, 'backups', new Date().toISOString().replace(/[:.]/g, '-'));
mkdirSync(dest, { recursive: true });
cpSync(resolve(root, 'site/wp-content/database'), resolve(dest, 'database'), { recursive: true });
cpSync(resolve(root, 'site/wp-content/uploads'), resolve(dest, 'uploads'), { recursive: true });
console.log('Backup written to', dest);
