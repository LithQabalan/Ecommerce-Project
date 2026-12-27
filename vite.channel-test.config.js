import { defineConfig, loadEnv } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = fileURLToPath(new URL('.', import.meta.url));

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, root, '');
    const config = {
        apiBase: env.VITE_API_BASE_URL || '',
        reverb: {
            host: env.VITE_REVERB_HOST || '',
            port: Number(env.VITE_REVERB_PORT || 8080),
            scheme: env.VITE_REVERB_SCHEME || '',
            key: env.VITE_REVERB_APP_KEY || env.REVERB_APP_KEY || 'ecommerce-local-key',
        },
    };

    return {
        configFile: false,
        root,
        publicDir: false,
        plugins: [tailwindcss()],
        define: {
            __CHANNEL_TEST_CONFIG__: JSON.stringify(config),
        },
        build: {
            outDir: path.resolve(root, 'public/channel-test/assets'),
            emptyOutDir: true,
            cssCodeSplit: false,
            rollupOptions: {
                input: path.resolve(root, 'resources/js/channel-test.js'),
                output: {
                    entryFileNames: 'app.js',
                    assetFileNames: 'app.css',
                },
            },
        },
    };
});
