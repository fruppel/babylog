# Babylog frontend dev runtime: Vite dev server on Node 24.
FROM node:24-alpine

WORKDIR /app

EXPOSE 5173

# Install deps (if needed) then start Vite, bound to all interfaces so the
# host can reach it through the published port.
CMD ["sh", "-c", "npm ci && npm run dev -- --host 0.0.0.0 --port 5173"]
