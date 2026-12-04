import { existsSync, readFileSync, statSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
export const PORT = Number(process.env.E2E_PORT ?? 9317);

/**
 * A run on another port keeps its own database, sessions and results, so two
 * runs (two checkouts of a task, CI beside a local run) never share a file.
 */
export const RUN_NAME = process.env.E2E_PORT ? `-${PORT}` : '';
export const RUN_DIR = path.join(ROOT, `tests/e2e/.run${RUN_NAME}`);
export const DB_FILE = path.join(RUN_DIR, 'e2e.sqlite');
export const STORAGE_DIR = path.join(RUN_DIR, 'storage');
export const GAINS_FILE = path.join(RUN_DIR, 'wom-gains.json');

export const WOM_PORT = PORT + 1;
export const PHP_PORT = PORT + 2;
export const ORIGIN = `http://127.0.0.1:${PORT}`;

/**
 * Node cannot start a .bat file directly, and Herd puts php on the path as
 * one. Read the real executable out of the shim, so the server can be
 * stopped by its own process id rather than through a shell that would leave
 * it running.
 */
function findPhp() {
    if (process.env.PHP_BIN) return process.env.PHP_BIN;
    if (process.platform !== 'win32') return 'php';

    for (const dir of (process.env.PATH ?? '').split(path.delimiter)) {
        if (existsSync(path.join(dir, 'php.exe'))) return path.join(dir, 'php.exe');

        const shim = path.join(dir, 'php.bat');

        if (existsSync(shim)) {
            const exe = readFileSync(shim, 'utf8').match(/"([^"]+php.exe)"/i)?.[1];

            if (exe && existsSync(exe)) return exe;
        }
    }

    throw new Error('php was not found on the path — set PHP_BIN to its full path.');
}

/**
 * lerd puts php on the path as a shell script that runs it inside its PHP-FPM
 * container. That container has a network of its own, so a server started
 * there is unreachable from here and the Wise Old Man stand-in is unreachable
 * from there, and it does not receive the caller's environment, so none of
 * phpEnv below would arrive. Under lerd the suite runs PHP in a container of
 * its own instead: lerd's image, the host's network, the variables passed by
 * name. serve.js starts and removes it.
 */
function usesLerd() {
    if (process.platform === 'win32' || process.env.PHP_BIN) return false;

    for (const dir of (process.env.PATH ?? '').split(path.delimiter)) {
        const file = path.join(dir, 'php');

        if (!existsSync(file)) continue;

        try {
            return statSync(file).size < 4096 && /\blerd\b/.test(readFileSync(file, 'utf8'));
        } catch {
            return false;
        }
    }

    return false;
}

/** lerd builds one image per PHP version and pins the version in .php-version. */
function lerdImage() {
    if (process.env.E2E_PHP_IMAGE) return process.env.E2E_PHP_IMAGE;

    const versionFile = path.join(ROOT, '.php-version');
    const version = existsSync(versionFile) ? readFileSync(versionFile, 'utf8').trim() : '';

    if (!/^\d+\.\d+$/.test(version)) {
        throw new Error('php is a lerd shim, but .php-version does not name a version — run `lerd isolate <version>` or set E2E_PHP_IMAGE.');
    }

    return `localhost/lerd-php${version.replace('.', '')}-fpm:local`;
}

export const PHP_CONTAINER = usesLerd() ? `osrs-e2e-${PORT}` : null;
export const PHP_IMAGE = PHP_CONTAINER ? lerdImage() : null;
export const PHP = PHP_CONTAINER ? null : findPhp();

/**
 * How many requests the app can answer at once. PHP's built-in server is one
 * process, and every event page holds a connection open for its live channel,
 * so with one the suite has to stub that channel (see fixtures.js). Where PHP
 * can fork it does (Linux, macOS); on Windows it cannot, so serve.js starts
 * that many servers side by side on the same database instead.
 *
 * The default is what the platform does natively. Set E2E_PHP_WORKERS=4 on
 * Windows to run stream.spec.js, which needs more than one.
 */
export const PHP_WORKERS = Number(process.env.E2E_PHP_WORKERS ?? (process.platform === 'win32' ? 1 : 4));

/**
 * The environment every PHP process of the suite runs in: the server, and the
 * artisan calls the tests make between requests.
 *
 * Real environment variables win over .env, which is the whole isolation: a
 * database file, a storage directory and a Wise Old Man of its own. The suite
 * never touches the development database, its sessions, or its persona
 * snapshot.
 */
const PHP_ENV = {
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: ORIGIN,
    LARAVEL_STORAGE_PATH: STORAGE_DIR,
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: DB_FILE,
    DB_URL: '',
    SESSION_DRIVER: 'file',
    SESSION_SECURE_COOKIE: 'false',
    SESSION_DOMAIN: '',
    CACHE_STORE: 'file',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'log',
    LOG_CHANNEL: 'single',
    LOG_LEVEL: 'debug',
    BROADCAST_CONNECTION: 'null',
    INERTIA_SSR_ENABLED: 'false',
    PULSE_ENABLED: 'false',
    TELESCOPE_ENABLED: 'false',
    NIGHTWATCH_ENABLED: 'false',
    BCRYPT_ROUNDS: '4',
    // Empty, not absent: .env may carry a development pair, and a real
    // (even empty) variable wins over it. No keys is the state a fresh clone
    // and a fresh deploy are in, and the notifications page must say so.
    VAPID_PUBLIC_KEY: '',
    VAPID_PRIVATE_KEY: '',
    WOM_BASE_URL: `http://127.0.0.1:${WOM_PORT}/v2`,
    WOM_THROTTLE: 'false',
    // Nothing else may reach the internet from a run. HTTPS goes to a port
    // nothing listens on, so a stray call fails at once and the app handles it
    // as it would an outage; loopback (the Wise Old Man stand-in) is exempt.
    HTTPS_PROXY: 'http://127.0.0.1:9',
    NO_PROXY: '127.0.0.1,localhost',
    // Loaded in lerd's image; off, it costs nothing.
    XDEBUG_MODE: 'off',
};

export const phpEnv = { ...process.env, ...PHP_ENV };

/**
 * The command that runs PHP with these arguments, as [file, args]. Natively
 * that is PHP itself, started with phpEnv. In the lerd container nothing of
 * the caller's environment arrives, so the suite's own variables, and any in
 * `extra`, are named on the command line.
 */
export function phpCommand(args, { cwd = ROOT, extra = {} } = {}) {
    if (!PHP_CONTAINER) return [PHP, args];

    const vars = Object.entries({ ...PHP_ENV, ...extra }).flatMap(([key, value]) => ['-e', `${key}=${value}`]);

    return ['podman', ['exec', '-w', cwd, ...vars, PHP_CONTAINER, 'php', ...args]];
}

export const AUTH_DIR = path.join(ROOT, `tests/e2e/.auth${RUN_NAME}`);
export const RESULTS_DIR = path.join(ROOT, `tests/e2e/.results${RUN_NAME}`);
export const REPORT_DIR = path.join(ROOT, `playwright-report${RUN_NAME}`);

export const authFile = (name) => path.join(AUTH_DIR, `${name}.json`);
