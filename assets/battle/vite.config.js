import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [react()],
    build: {
        outDir: '../../public/build/battle',
        emptyOutDir: true,
        cssTarget: ['chrome88', 'edge88', 'firefox78', 'safari14'],
        rollupOptions: {
            input: 'src/main.jsx',
            output: {
                entryFileNames: 'battle.js',
                chunkFileNames: 'battle-[name].js',
                assetFileNames: 'battle.[ext]',
            },
        },
    },
});
