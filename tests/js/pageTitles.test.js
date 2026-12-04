import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, it } from 'vitest';

const root = join(__dirname, '../../resources/js');

function vueFiles(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);
        if (entry.isDirectory()) return vueFiles(path);
        return entry.name.endsWith('.vue') ? [path] : [];
    });
}

const files = vueFiles(root).map((path) => ({ name: relative(root, path), source: readFileSync(path, 'utf8') }));

/**
 * A `<Head>` that is not imported compiles to resolveComponent('Head'), which
 * nothing registers: the page ships no <title> at all, and because SSR did
 * answer, app.blade.php's fallback title is skipped too. The browser tab then
 * shows the bare URL.
 */
describe('page titles', () => {
    const usesHead = files.filter(({ source }) => /<Head[\s>/]/.test(source));

    it.each(usesHead.map(({ name, source }) => [name, source]))('%s imports the Head it renders', (name, source) => {
        const imported = /import\s*\{[^}]*\bHead\b[^}]*\}\s*from\s*'@inertiajs\/vue3'/.test(source);
        const fromSeo = /\{[^}]*\bHead\b[^}]*\}\s*=\s*useSeoData\(/.test(source);

        expect(imported || fromSeo).toBe(true);
    });

    it.each(files.filter(({ name }) => name.startsWith('Pages/')).map(({ name, source }) => [name, source]))(
        '%s sets a title',
        (name, source) => {
            expect(source).toMatch(/<Head[\s>/]|<seo-head\b|<event-seo-head\b/);
        },
    );
});
