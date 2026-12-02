import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';

const raiz = __dirname;

export default defineConfig({
  root: raiz,
  plugins: [react()],
  define: {
    'process.env.NODE_ENV': JSON.stringify('production'),
  },
  build: {
    outDir: resolve(raiz, '../../public/static/js/esteira-matricula'),
    emptyOutDir: true,
    minify: 'esbuild',
    sourcemap: false,
    target: 'es2019',
    cssCodeSplit: false,
    lib: {
      entry: resolve(raiz, 'src/main.tsx'),
      name: 'EsteiraKanban',
      formats: ['iife'],
      fileName: () => 'kanban.js',
    },
    rollupOptions: {
      output: {
        inlineDynamicImports: true,
      },
    },
  },
});
