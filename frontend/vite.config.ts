import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import { fileURLToPath } from 'node:url'

// The build goes into the Symfony public folder; Symfony serves index.html for every page.
export default defineConfig(({ command }) => ({
  base: command === 'build' ? '/app/' : '/',
  plugins: [vue(), tailwindcss()],
  build: {
    outDir: fileURLToPath(new URL('../backend/public/app', import.meta.url)),
    emptyOutDir: true,
  },
  server: {
    port: 5173,
    proxy: {
      // Symfony backend for `npm run dev`
      '/api': { target: process.env.VITE_API_TARGET ?? 'http://localhost:8095', changeOrigin: true },
    },
  },
}))
