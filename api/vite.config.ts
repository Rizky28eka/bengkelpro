import { defineConfig } from 'vitest/config';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.ts'], refresh: true }),
        tailwindcss(),
        // aset di public/ dilayani apa adanya, bukan diimpor lewat bundler
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
    ],
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
    test: { environment: 'jsdom', include: ['tests/js/**/*.test.ts'] },
});
