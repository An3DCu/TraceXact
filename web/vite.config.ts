import { readFileSync } from "node:fs";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vitest/config";

// Vite serves the app here during development. nginx serves the shop and its API at 8080.
const devOrigin = "http://localhost:5173";
const shopOrigin = "http://localhost:8080";

// The tests compare the app with these files of the API. A build never reads them. The image's
// build has only web/.
function repoFiles() {
  const read = (path: string) =>
    readFileSync(new URL(`../${path}`, import.meta.url), "utf8");

  return process.env.VITEST === undefined
    ? undefined
    : {
        seed: read("api/migrations/0004_shop_content.sql"),
        spec: read("docs/openapi.yaml"),
        engravingCases: read("api/tests/Support/engraving-cases.json"),
      };
}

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
    // CI runs in UTC. A page that showed UTC in place of the visitor's zone would pass there.
    env: { TZ: "Asia/Tokyo" },
    provide: repoFiles(),
  },
});
