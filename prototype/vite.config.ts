import { fileURLToPath, URL } from 'node:url'
import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import { viteSingleFile } from 'vite-plugin-singlefile'

// `npm run build`        — обычная сборка (dist/), относительные пути → работает на GitHub Pages и любом статик-хостинге
// `npm run build:single` — весь MVP одним HTML-файлом (dist-single/index.html), удобно переслать и открыть без сервера
export default defineConfig(({ mode }) => ({
  base: './',
  plugins: [vue(), tailwindcss(), ...(mode === 'single' ? [viteSingleFile()] : [])],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  build: {
    outDir: mode === 'single' ? 'dist-single' : 'dist',
    chunkSizeWarningLimit: 1500,
  },
}))
