import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// Served at /admin/ in both dev and production — dev through the backend container's Caddy on
// http://localhost:8094/admin/, production from public/admin/ inside the image.
//
// base is therefore no longer conditional. It used to be '/' in dev because dev served this app on
// its own hostname, which meant dev never exercised the prefix that production uses.
export default defineConfig({
  base: '/admin/',
  plugins: [react(), tailwindcss()],
  server: {
    host: true,
    port: 5174,
    allowedHosts: ['localhost'],
    // Caddy passes /admin/* through without stripping, and base above makes Vite ask for the
    // websocket under the same prefix.
    hmr: {
      host: 'localhost',
      clientPort: 8094,
    },
  },
})
