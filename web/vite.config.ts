import react from "@vitejs/plugin-react";
import { defineConfig } from "vitest/config";

// Vite serves the app here during development. nginx serves the shop and its API at 8080.
const devOrigin = "http://localhost:5173";
const shopOrigin = "http://localhost:8080";

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    strictPort: true,
    proxy: {
      "/api": {
        target: shopOrigin,
        configure(proxy) {
          // The API takes sign-in requests from the shop's own Origin only.
          // A request from Vite's page gets the shop's Origin. Any other Origin stays as it came.
          proxy.on("proxyReq", (proxyRequest, request) => {
            if (request.headers.origin === devOrigin) {
              proxyRequest.setHeader("Origin", shopOrigin);
            }
          });
        },
      },
    },
  },
  test: {
    environment: "jsdom",
    include: ["tests/**/*.test.{ts,tsx}"],
    setupFiles: ["tests/setup.ts"],
  },
});
