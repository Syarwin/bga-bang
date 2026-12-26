/*
 * The browser tests: BGA's own client (a capture, see capture.mjs) on the
 * harness, through a local server of their own (server.php): its own port,
 * database schema and state folder, so a run never touches the table of the
 * server you play on.
 *
 *     cd tools/bga-client && npm test [-- --grep Opening]
 *     BGA_CLIENT_SLOW=1 npm test -- --headed     real animation speed, to watch
 *
 * Needs the test database (tools/harness/start-db.sh) and a capture.
 * One table per worker: each starts a server of its own (tests/fixtures.ts: port,
 * database schema and state folder by the worker's index), so
 * BGA_CLIENT_WORKERS changes how many tests run at once, 2 by default. See tools/README.md.
 */
import { defineConfig } from '@playwright/test';

const workers = Math.max(1, Number(process.env.BGA_CLIENT_WORKERS ?? 2));

export default defineConfig({
    testDir: 'tests',
    // The IDE's TypeScript watcher may leave a compiled .js beside a spec
    testMatch: '**/*.spec.ts',
    // The update test has a config of its own (update.config.ts)
    testIgnore: '**/update/**',
    workers,
    fullyParallel: workers > 1,
    timeout: 60_000,
    reporter: [['list']],
    use: {
        browserName: 'chromium',
        // The installed Chrome, as capture.mjs: no browser download needed
        channel: 'chrome',
        viewport: { width: 1600, height: 1000 },
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        // A control that never shows fails fast
        actionTimeout: 5_000,
    },
});
