import { defineConfig, devices } from "@playwright/test";

// The browser tests run on the stack that npm run e2e:up starts.
const isCi = process.env.CI !== undefined;

export default defineConfig({
  testDir: "e2e",
  forbidOnly: isCi,
  reporter: "list",
  use: {
    ...devices["Desktop Chrome"],
    baseURL: "http://localhost:8081",
    // A trace holds the test account's password. It stays on this computer.
    trace: isCi ? "off" : "retain-on-failure",
  },
});
