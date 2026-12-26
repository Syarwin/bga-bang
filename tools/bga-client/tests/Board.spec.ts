/*
 * The board at every player count, on a wide and on a narrow screen. The
 * pictures land in test-results/ to look at; the test itself only checks that
 * every board is there and inside the page.
 */
import { test, expect, player } from './fixtures';

const SCREENS = [
    { name: 'wide', size: { width: 1600, height: 1000 } },
    { name: 'narrow', size: { width: 420, height: 900 } },
];

for (const players of [4, 5, 6, 7]) {
    for (const screen of SCREENS) {
        test(`the board of ${players} players, ${screen.name}`, async ({ table }, testInfo) => {
            await table.create({ players });
            const first = await table.open(table.players[0]);
            await first.page.setViewportSize(screen.size);
            await first.reload();

            const width = await first.frame.evaluate(() => document.documentElement.clientWidth);
            for (const playerId of table.players) {
                const board = await first.game.locator(`${player(playerId)} .player-info`).boundingBox();
                expect(board, `board of player ${playerId}`).not.toBeNull();
                expect(board!.x, `left edge of player ${playerId}`).toBeGreaterThanOrEqual(0);
                expect(board!.x + board!.width, `right edge of player ${playerId}`).toBeLessThanOrEqual(width + 1);
            }
            await first.page.screenshot({ path: testInfo.outputPath(`${players}p-${screen.name}.png`) });
        });
    }
}
