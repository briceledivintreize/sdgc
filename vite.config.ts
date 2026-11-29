/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';

/*
 * Deux bundles distincts (docs/01-architecture.md §2) :
 *  - client : clients finaux, mobile d'abord, le plus léger possible ;
 *  - pro    : personnel et gestion.
 * Aucune police ni ressource externe : l'application doit fonctionner sur un
 * réseau faible et, à terme, sur un réseau local sans Internet (cahier §12).
 */

// Sous Vitest, le plugin Laravel est inutile, et il refuse de démarrer quand la
// variable CI est définie (GitHub Actions) : on ne le charge pas pour les tests.
const isVitest = process.env.VITEST !== undefined;

export default defineConfig({
    plugins: [
        ...(isVitest
            ? []
            : [
                  laravel({
                      input: ['resources/js/client/main.ts', 'resources/js/pro/main.ts'],
                      refresh: true,
                  }),
              ]),
        vue({
            template: {
                transformAssetUrls: { base: null, includeAbsolute: false },
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@shared': fileURLToPath(new URL('./resources/js/shared', import.meta.url)),
        },
    },
    build: {
        rolldownOptions: {
            output: {
                // Nomme chaque bundle d'après son application : « client-*.js », « pro-*.js ».
                entryFileNames: (chunk) => {
                    const app = chunk.facadeModuleId?.replaceAll('\\', '/').match(/resources\/js\/(client|pro)\//)?.[1];
                    return `assets/${app ?? '[name]'}-[hash].js`;
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.spec.ts'],
        restoreMocks: true,
    },
});
