import { defineConfig } from 'vite';

export default defineConfig({
  // Relative asset paths work both in the browser and in Capacitor's local WebView.
  base: './',
  server: {
    port: 5173,
    strictPort: true,
  },
  preview: {
    port: 4173,
    strictPort: true,
  },
});
