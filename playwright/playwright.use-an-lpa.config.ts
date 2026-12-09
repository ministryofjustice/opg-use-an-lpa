import { defineConfig } from "@playwright/test";

// When run inside docker compose the browser still needs to use the `localhost` URLs that the
// mock One Login redirects between, so these rules point them at the compose services instead.
const hostResolverRules = process.env.CHROMIUM_HOST_RESOLVER_RULES;

// Config for Use an LPA tests running against the local docker compose stack (`make up`).
export default defineConfig({
  testDir: "./tests/use-an-lpa",
  retries: 0,
  reporter: [
    ["list"],
    ["html", { outputFolder: "playwright-report", open: "never" }],
  ],
  use: {
    baseURL: process.env.ACTOR_URL ?? "https://localhost:9042",
    ignoreHTTPSErrors: true,
    browserName: "chromium",
    javaScriptEnabled: true,
    launchOptions: hostResolverRules
      ? { args: [`--host-resolver-rules=${hostResolverRules}`] }
      : {},
  },
  workers: 1,
});
