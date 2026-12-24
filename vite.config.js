import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import inertia from '@inertiajs/vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import ui from '@nuxt/ui/vite';
import i18n from 'laravel-vue-i18n/vite';
import { uiConfig } from './ui.config.ts';

import { ICON_NAMES } from './resources/js/Support/iconCatalog.js';

export default defineConfig({
    server: {
        host: '127.0.0.1',
    },
    build: {
        // Off by default; `VITE_SOURCEMAP=1 pnpm build:ssr` turns it on.
        //
        // A minified production chunk answers a console TypeError with a
        // file and a column, and nothing else — and vendor chunks bundle
        // Vue, Inertia and axios together, so the same file name covers
        // dozens of unrelated call sites. Chasing one of those by reading
        // the minified source is guesswork; a sourcemap names the line.
        // Gated rather than always-on so a deploy build does not ship the
        // application's own source alongside it.
        sourcemap: process.env.VITE_SOURCEMAP === '1',
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            ssr: 'resources/js/ssr.js',
            refresh: true,
        }),
        // Lets `pnpm dev` answer Laravel's SSR requests on /__inertia_ssr.
        // Without it a running dev server (public/hot) turns SSR off silently.
        inertia({ ssr: 'resources/js/ssr.js' }),
        i18n(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        // Mirrors I:\tv-dashboard\vite.config.js — same @nuxt/ui/vite plugin,
        // same Inertia router mode. The only prototype-specific addition is
        // colorMode staying on (needed to prove it survives SSR without a
        // `window`, see the SSR entry / evaluation notes).
        ui({
            router: 'inertia',
            colorMode: true,
            ui: uiConfig,
            // Without it every one of Nuxt UI's components gets its theme
            // classes generated, and the render-blocking stylesheet was 271 KB.
            // Detection reads `<u-…>`/`<U…>` in source, so a component only
            // ever reached by name at runtime has to be listed here instead.
            experimental: { componentDetection: true },
            // Nuxt UI auto-bundles its own default icon set (lucide) so those
            // render offline with no runtime request. Any OTHER collection —
            // simple-icons:discord for the login button here — falls back to a
            // live fetch against api.iconify.design at runtime unless told to
            // bundle it too. Confirmed live: the discord icon rendered as a
            // permanently empty <svg> (0 <path> children, no network request
            // ever fired for it) while every i-lucide-* icon on the same page
            // rendered fine. `scan: true` bundles every icon actually
            // referenced in the source automatically, matching @nuxt/icon's
            // own scan behavior, so this doesn't need updating by hand every
            // time a new non-lucide icon gets used — see the Icons docs
            // (ui.nuxt.com/getting-started/icons/vue#collections).
            icon: {
                clientBundle: {
                    scan: true,
                    // scan: true only finds icons written literally in source.
                    // The CMS icon picker offers icons by NAME from a catalog,
                    // which the scanner cannot see — so the same catalog is fed
                    // in here explicitly. Without this, an admin could pick an
                    // icon that renders as a permanently empty <svg>.
                    icons: [...ICON_NAMES, 'mdi:snake'],
                },
            },
            autoImport: {
                vueTemplate: true,
                exclude: [/[\\/]node_modules[\\/]/, /[\\/]vendor[\\/]/, /[\\/]\.git[\\/]/],
                imports: [
                    'vue',
                    {
                        '@inertiajs/vue3': ['router', 'useForm', 'usePage', 'Head'],
                    },
                ],
            },
        }),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            'ziggy-js': fileURLToPath(new URL('./vendor/tightenco/ziggy', import.meta.url)),
        },
    },
    // NOTE: no ssr.noExternal here — see resources/js/Components/ClientOnly.vue
    // for why. @nuxt/ui components that touch useComponentIcons.js
    // (u-select/u-switch/u-modal/u-tabs — interactive form components, not
    // the static/marketing ones the app first shipped with) statically
    // import a virtual '#imports' specifier that only resolves through the
    // ui() plugin's bundler-time pipeline. Vite's SSR build externalizes
    // node_modules deps by default, bypassing that pipeline, so '#imports'
    // reaches Node unresolved and crashes SSR at import time — UNLESS those
    // components are kept out of the SSR module graph entirely. Forcing
    // @nuxt/ui to bundle instead (ssr.noExternal) does dodge the crash, but
    // trades it for a worse, silent one: every page's SSR output becomes an
    // empty <div id="app">, no error anywhere, because @nuxt/ui's own
    // BUILD-TIME code (dist/vite.mjs, meant to run inside Vite's plugin
    // pipeline, not inside the SSR runtime) gets bundled alongside the
    // runtime components and breaks Vue's component resolution globally.
    // ClientOnly.vue sidesteps the whole problem instead of fighting the
    // bundler over it.
});
