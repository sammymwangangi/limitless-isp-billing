import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    build: {
        // Async Alpine imports this entry's default export on demand.
        rollupOptions: { preserveEntrySignatures: 'exports-only' },
    },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/network-topology.css',
                'resources/js/app.js',
                'resources/js/network-topology.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
