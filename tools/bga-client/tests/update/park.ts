import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const root = path.join(path.dirname(fileURLToPath(import.meta.url)), '../../../..');

/** A situation that can't be parked fails the run, as in `composer update-test`. */
export default function park(): void {
    execFileSync('php', ['-d', 'pcov.enabled=0', 'tools/update.php', '--park'], {
        cwd: root,
        stdio: 'inherit',
        env: { ...process.env, XDEBUG_MODE: 'off' },
    });
}
