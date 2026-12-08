import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    vue(),
    vueDevTools(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.ico', 'apple-touch-icon.png'],
      // Mise en cache dès la 1re visite (en parallèle du chargement de la page) : l'essentiel seulement.
      // Les icônes de l'appli sont lues à l'installation ; la 3D (three.js, chunk « avatar », ~150 Ko
      // compressé) seulement si le joueur ouvre le miroir ou une partie, puis gardée par le cache HTTP.
      includeManifestIcons: false,
      workbox: {
        globIgnores: ['**/avatar-*.js'],
      },
      manifest: {
        name: 'Cartes sur Table',
        short_name: 'Cartes sur Table',
        description: 'Jeux de cartes à plusieurs, dont le Tarot Africain',
        lang: 'fr',
        theme_color: '#120201',
        background_color: '#120201',
        display: 'standalone',
        icons: [
          {
            src: 'pwa-192x192.png',
            sizes: '192x192',
            type: 'image/png'
          },
          {
            src: 'pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png'
          },
          {
            // Marges élargies : Android découpe l'icône (cercle, goutte…) sans rogner l'emblème
            src: 'pwa-maskable-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable'
          }
        ]
      },
      devOptions: {
        enabled: false,
        type: 'module'
      }
    })
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url))
    },
  },

  server: {
    port: 9999,
    watch: process.env.VITE_USE_POLLING ? { usePolling: true, interval: 300 } : undefined,
    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      '/sanctum': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      '/broadcasting': { target: 'http://localhost:8000', changeOrigin: true },
      '/app': {
        target: 'http://localhost:8080',
        ws: true,
        changeOrigin: true,
      },
    },
  },
})
