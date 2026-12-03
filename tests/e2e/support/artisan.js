import { execFile, execFileSync } from 'node:child_process';
import { promisify } from 'node:util';
import { ROOT, phpCommand, phpEnv } from './env.js';

/** Runs an artisan command against the suite's own database and returns stdout. */
export function artisan(...args) {
    const [file, argv] = phpCommand(['artisan', ...args]);

    return execFileSync(file, argv, { cwd: ROOT, env: phpEnv, encoding: 'utf8' });
}

const run = promisify(execFile);

/** The same, without waiting: an artisan boot costs seconds, so callers with several run them together. */
export async function artisanAsync(...args) {
    const [file, argv] = phpCommand(['artisan', ...args]);
    const { stdout } = await run(file, argv, { cwd: ROOT, env: phpEnv });

    return stdout;
}
