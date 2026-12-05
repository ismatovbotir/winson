import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/admin-editor.js'],
            refresh: true,
            fonts: [
                // Both fonts cover Latin (incl. Uzbek oʻ/gʻ) AND Cyrillic, so uz and ru
                // pages render in the same font and keep the same layout.
                bunny('JetBrains Mono', {
                    weights: [400, 700],
                    subsets: ['latin', 'latin-ext', 'cyrillic'],
                }),
                bunny('Onest', {
                    weights: [400, 500, 600, 700],
                    subsets: ['latin', 'latin-ext', 'cyrillic'],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
