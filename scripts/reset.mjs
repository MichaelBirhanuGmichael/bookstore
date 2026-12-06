import { rmSync } from 'node:fs'; import { resolve } from 'node:path';
rmSync(resolve(import.meta.dirname, '../site'), { recursive: true, force: true });
console.log('Site wiped. Run: npm run setup');
