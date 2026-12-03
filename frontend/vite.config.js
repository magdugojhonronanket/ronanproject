import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// In dev, the browser calls http://localhost:5173/api/... and Vite forwards it to Laragon.
// Same origin means the login cookie works with no CORS setup.
// IMPORTANT: change the path below to where YOUR api/ folder is under Laragon's www folder.
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/api': {
        target: 'http://127.0.0.1',
        changeOrigin: true,
        rewrite: (path) =>
          path.replace(/^\/api/, '/Final%20Project/it304-3c-magdugo-jhon-ronan-ket/api'),
      },
    },
  },
});
