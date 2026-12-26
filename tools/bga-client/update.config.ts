/*
 * The update test in the browser: tables parked by the code production ran
 * before the upgrade, brought to the working copy and opened in the new client.
 * Run by hand, outside `npm test`:
 *
 *     cd tools/bga-client && npx playwright test --config update.config.ts [--grep react-]
 *
 * Parks what isn't parked yet (tools/update.php). See tools/README.md.
 */
import { defineConfig } from '@playwright/test';
import base from './playwright.config';

export default defineConfig(base, {
    testDir: 'tests/update',
    testIgnore: [],
    globalSetup: './tests/update/park.ts',
    // Seven players' tabs and a spectator's take longer to come up than R2's few
    use: { ...base.use, actionTimeout: 15_000 },
    // With two tables of seven at once a tab now and then fails to settle: a table that only fails under load shows as flaky
    retries: 1,
    // Up to eight tabs, some thirty clicks and a reload of each
    timeout: 180_000,
});
