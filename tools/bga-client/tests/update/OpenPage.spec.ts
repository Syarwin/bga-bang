/*
 * A deploy under open pages: tabs opened on the old code, the table upgraded
 * beneath them, a move from one without F5. That move brings up BGA's "Update
 * needed!", whose button reloads the page, and the game goes on. What the old
 * tab complains of on the way is listed.
 */
import { generator, play } from '../clicks';
import { expect, test, type PlayerTab, type Table } from '../fixtures';

/** More than the picks and the confirmation of any one move. */
const CLICKS_OF_A_MOVE = 40;

const window_ = (tab: PlayerTab) => tab.game.locator('.standard_popin').filter({ hasText: 'Update needed' });

async function toldToReload(table: Table): Promise<PlayerTab> {
    for (const tab of table.tabs) {
        if ((await window_(tab).count()) > 0) return tab;
    }
    throw new Error('no tab says "Update needed!"');
}

for (const name of ['play-fresh-4p', 'react-bang-4p', 'discard-4p', 'select-general-store-4p']) {
    test(`${name}, left open`, async ({ table }) => {
        const parked = await table.parked(name, { old: true });
        await table.open(parked.active);
        await table.open(parked.players.find((id) => id !== parked.active)!);
        await table.update();

        const random = generator(1);
        await play(table, random, CLICKS_OF_A_MOVE, () => table.refused > 0);
        expect(table.moves, 'the old page made a move').toBe(0);

        const told = await toldToReload(table);
        await window_(told).locator('.bgabutton').click();
        await expect(window_(told)).toHaveCount(0);
        await told.loaded();
        const complaints = table.problems.splice(0);
        if (complaints.length > 0) {
            test.info().annotations.push({ type: 'old page', description: complaints.join('\n') });
            console.log(`${name}, the old page:\n  ${complaints.join('\n  ')}`);
        }

        for (const tab of table.tabs) {
            if (tab !== told) await tab.reload();
        }
        await table.idle();
        await play(table, random, CLICKS_OF_A_MOVE, () => table.moves > 0);
        expect(table.moves, 'the game does not go on after the reload').toBeGreaterThan(0);
    });
}
