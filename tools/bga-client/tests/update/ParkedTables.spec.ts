/*
 * A table the old code left in each situation of tools/update/Situations.php,
 * upgraded and opened in the new client: its log, the controls of its state,
 * that state played through by clicking, some twenty clicks more and a reload,
 * after which what the board shows differently is listed.
 * fixtures.ts fails a test on a console error, an uncaught exception, a server
 * error or a failed check on the server. A screenshot of each table is left in
 * cache/update-shots/, to look at.
 */
import fs from 'node:fs';
import path from 'node:path';
import { clickable, generator } from '../clicks';
import { expect, test, type PlayerTab, type Table } from '../fixtures';
import { root } from './park';

const PARKED = path.join(root, 'tools/update/cache/parked/7c7f14f');
const SHOTS = path.join(root, 'tools/bga-client/cache/update-shots');

const SPECTATOR = 0;
const ST_END_GAME = 99;
const EXTRA_CLICKS = 20;
/** More than the picks and the confirmation of any one move. */
const CLICKS_OF_A_MOVE = 40;
/** A table parked this far in has a log. */
const HAS_HISTORY = 15;

/** What only an active player of the state has, by state id. */
const CONTROLS: Record<number, string> = {
    26: '#popin_chooseCharacter .player-info',
    17: '#buttonSelectDeck, #buttonSelectDiscard, [id^="buttonSelectPlayer"]',
    5: '#buttonEndTurn',
    8: '#buttonSkip',
    9: '#buttonConfirmPass',
    15: '#popin_selectCard .bang-card.selectable',
    12: '#buttonCancelEnd',
    21: '#buttonDefaultDiscardExcess',
    22: '#buttonDefaultDiscardVicePenalty',
    32: '#hand .bang-card.selectable, #board .bang-card.selectable',
    37: '#buttonSkipBloodBrothers',
    38: '#buttonHardLiquorGainHP',
    39: '#buttonIgnoreRanch',
    40: '#buttonPeyoteRed',
};

/** As tools/update/Resume.php: the old code queued a draw for a dead Bart Cassidy, and today's passes over it. */
const KNOWN: Record<string, RegExp> = {
    'vice-penalty-5p': /^P5: eliminated player \d+ still has triggerAbility to come$/,
};

/**
 * Not the update's doing, the old code wrote the same: after a reload the line of a card stolen from one's hand has lost
 * its card's name, as the harness rebuilds a log (only the args a line's public text names, and `preserve`).
 */
const LOST_CARD_NAME = /\$\{player_name\} stole your \$\{card_name\}/;

const names = fs.existsSync(PARKED)
    ? fs.readdirSync(PARKED).filter((file) => file.endsWith('.sql.json')).map((file) => file.replace('.sql.json', '')).sort()
    : [];

/** The board and the hand as they look, and what the status bar says. */
async function pageOf(tab: PlayerTab): Promise<string[]> {
    return tab.frame.evaluate(() => {
        const lines: string[] = [];
        document.querySelectorAll('#board *, #hand, #hand *').forEach((element) => {
            // The discard pile holds what has flown to it since the page was loaded: only its top counts
            if (element.closest('#discard, [data-type="empty"]')) return;
            const data = [...element.attributes]
                .filter((a) => a.name.startsWith('data-') && a.name !== 'data-random-pick')
                .map((a) => `${a.name}=${a.value}`)
                .sort();
            // Marked as one's own, a distance is not shown: an eliminated player's all are
            const text = element.matches('.player-distance.current')
                ? ''
                : [...element.childNodes]
                      .filter((node) => node.nodeType === Node.TEXT_NODE)
                      .map((node) => node.textContent!.trim())
                      .join('');
            const eliminated = element.matches('.bang-player.eliminated') ? 'eliminated' : '';
            if (!element.id && data.length === 0 && !text) return;
            lines.push([element.parentElement?.closest('[id]')?.id, element.id, ...data, eliminated, text].join(' '));
        });
        lines.push(`top of the discard pile: ${[...document.querySelectorAll('#discard .bang-card')].at(-1)?.id}`);
        lines.push(`title: ${document.getElementById('pagemaintitletext')?.textContent}`);
        document.querySelectorAll('#generalactions .bgabutton').forEach((button) => lines.push(`button: ${button.textContent!.trim()}`));

        return lines.sort();
    });
}

/** Ghost Town's disclaimer covers the table until it is agreed to. */
async function agreeToDisclaimer(tab: PlayerTab): Promise<void> {
    const button = tab.game.locator('#popin_bang-information-dialog .bgabutton');
    if ((await button.count()) > 0) await tab.click(button);
}

/** Clicks what an active player is offered, `while` there is something left to do. */
async function click(table: Table, random: () => number, limit: number, done: () => boolean): Promise<void> {
    const pick = <T>(items: T[]): T => items[Math.floor(random() * items.length)]!;
    for (let clicks = 0, idle = 0; clicks < limit && !done(); ) {
        const { stateId, active } = await table.page(SPECTATOR);
        if (stateId === ST_END_GAME) return;
        const playerId = pick(active);
        const tab = table.tabs.find((open) => open.playerId === playerId) ?? (await table.open(playerId));
        const targets = await clickable(tab);
        if (targets.length === 0) {
            expect(++idle, `nothing to click in state ${stateId}: "${await tab.title().innerText()}"`).toBeLessThan(20);
            await tab.page.waitForTimeout(250);
            continue;
        }
        idle = 0;
        clicks++;
        await pick(targets).locator.click({ timeout: 2_000 }).catch(() => {});
        await table.idle();
    }
}

async function checkLog(tab: PlayerTab, moves: number): Promise<void> {
    const logs = tab.game.locator('#logs');
    if (moves >= HAS_HISTORY) await expect(logs.locator('.log').first()).toBeVisible();
    await expect
        .poll(async () => (await logs.innerText()).split('\n').filter((line) => line.includes('${') && !LOST_CARD_NAME.test(line)))
        .toEqual([]);
}

/** A card of the old table still says what it is. */
async function checkTooltip(tab: PlayerTab): Promise<void> {
    const pool = tab.game.locator('#popin_selectCard .bang-card');
    const board = tab.game.locator('#hand-cards .bang-card, .player-inplay .bang-card');
    const card = ((await pool.count()) > 0 ? pool : board).first();
    if ((await card.count()) === 0) return;
    await card.hover();
    await expect(tab.game.locator('.dijitTooltip:visible, .bga-tooltip:visible').first()).toBeVisible();
    await tab.page.mouse.move(0, 0);
}

test('every situation is parked', () => {
    expect(names.length, `no dumps in ${PARKED}: run composer update-test -- --park`).toBeGreaterThan(0);
});

for (const name of names) {
    test(name, async ({ table }) => {
        table.tolerated = KNOWN[name] ?? null;
        table.toleratedConsole = LOST_CARD_NAME;
        const parked = await table.parked(name);
        const { active } = await table.page(SPECTATOR);
        const waiting = parked.players.filter((id) => !active.includes(id));
        const controls = CONTROLS[parked.state];
        expect(controls, `no check for state ${parked.state}`).toBeDefined();

        const first = await table.open(active[0]!);
        const other = await table.open(waiting[0] ?? active[1]!);
        const spectator = await table.open(SPECTATOR);

        for (const tab of [first, other]) {
            await agreeToDisclaimer(tab);
        }
        for (const tab of [first, other, spectator]) {
            await checkLog(tab, parked.moves);
        }
        await checkTooltip(first);
        await expect(first.game.locator(controls!).first()).toBeVisible();
        for (const tab of [other, spectator]) {
            if (!active.includes(tab.playerId)) await expect(tab.game.locator(controls!)).toHaveCount(0);
        }
        await first.page.screenshot({ path: path.join(SHOTS, `${name}.png`) });

        const random = generator(1);
        const before = table.moves;
        await click(table, random, CLICKS_OF_A_MOVE, () => table.moves > before);
        expect(table.moves, 'the state was not played through').toBeGreaterThan(before);
        await click(table, random, EXTRA_CLICKS, () => false);

        for (const tab of table.tabs) {
            const shown = await pageOf(tab);
            await tab.reload();
            // A page that only a reload puts right is listed, not failed: its player can press F5
            const reloaded = await pageOf(tab);
            const gone = shown.filter((line) => !reloaded.includes(line));
            const added = reloaded.filter((line) => !shown.includes(line));
            if (gone.length + added.length > 0) {
                const lines = [...gone.map((line) => `- ${line}`), ...added.map((line) => `+ ${line}`)];
                test.info().annotations.push({ type: 'changed by F5', description: lines.join('\n') });
                console.log(`${name}, player ${tab.playerId}, changed by F5:\n  ${lines.join('\n  ')}`);
            }
            await checkLog(tab, parked.moves);
        }
    });
}
