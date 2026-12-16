import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// Served through the backend container's Caddy at http://localhost:8096, which also routes /api/*
// to Symfony — so no Vite proxy is needed here.
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    host: true,
    port: 5173,
    // Vite rejects unknown Host headers; requests arrive with the one the browser used.
    allowedHosts: ['localhost'],
    // The HMR websocket is reached through Caddy on the published port, not on 5173.
    hmr: {
      host: 'localhost',
      clientPort: 8096,
    },
  },
})
