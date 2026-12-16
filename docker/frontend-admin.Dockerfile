# Babylog admin frontend dev runtime: Vite dev server on Node 24.
FROM node:24-alpine

WORKDIR /app

EXPOSE 5174

CMD ["sh", "-c", "npm ci && npm run dev -- --host 0.0.0.0 --port 5174"]
