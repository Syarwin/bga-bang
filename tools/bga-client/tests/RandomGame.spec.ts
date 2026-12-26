/*
 * A game played by random clicks in BGA's own client until it ends: each step
 * clicks one random thing an active player's tab offers, a status bar button or
 * something the game made `.selectable`, one that takes a move back only when
 * there is nothing else. The
 * whole game goes through the real client code, and fixtures.ts fails the test
 * on a console error, an uncaught exception, a server error that is not a
 * player's mistake, or a failed check on the server.
 *
 *     RANDOM_SEED=3 npm test -- --grep RandomGame   another game
 *     RANDOM_PLAYERS=7 ...                          4 to 7 players (default 4)
 *     RANDOM_EXPANSION=1114 ...                     the option 111's value (default 1111, the base game)
 *     RANDOM_LOG=1 ...                              every click, printed
 *
 * The clicks come from a seeded generator and the server seeds every request
 * from the table's seed.
 */
import { expect, test, type PlayerTab } from './fixtures';

function setting(name: string, fallback: number): number {
    const value = Number(process.env[name] ?? fallback);
    if (!Number.isInteger(value) || value < 0) throw new Error(`${name}=${process.env[name]}: a whole number`);

    return value;
}

const SEED = setting('RANDOM_SEED', 1);
const PLAYERS = setting('RANDOM_PLAYERS', 4);
const EXPANSION = setting('RANDOM_EXPANSION', 1111);

/** BGA's end of the game. */
const ST_END_GAME = 99;

/** More clicks than a game to its end takes. */
const MAX_CLICKS = 5000;

/** Labels clicked only when nothing else is left: what takes a move back. Never: what only shows a window. */
const BACK = /^(undo|cancel)/i;
const SHOWS = /^show /i;

/** What a click can hit. With a dialog open, only what is in it. */
const BOARD = ['#generalactions .bgabutton', '#customActions .bgabutton', '#board .selectable', '#hand .selectable', '#deck.selectable', '#discard.selectable .bang-card'];
const DIALOG = ['[id^="popin_"] .selectable', '[id^="popin_"] .bgabutton', '#popin_chooseCharacter .player-info'];
const CONFIRM = '.standard_popin .bgabutton';

/** mulberry32: small, seeded, the same sequence in every run. */
function generator(seed: number): () => number {
    let a = seed >>> 0;

    return () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** The visible, enabled matches of `selectors`, read in one pass in the page, each tagged so it can be clicked by its tag. */
async function candidates(tab: PlayerTab, selectors: string[], excluded: RegExp[]) {
    const tags = await tab.frame.evaluate(([selector, sources]) => {
        document.querySelectorAll('[data-random-pick]').forEach((el) => el.removeAttribute('data-random-pick'));
        const excluded = sources.map((source) => new RegExp(source, 'i'));

        return [...document.querySelectorAll<HTMLElement>(selector)]
            .filter((el) => el.getClientRects().length > 0 && !el.classList.contains('disabled') && !el.classList.contains('unselectable'))
            // A closing dialog is still there while it fades out
            .filter((el) => getComputedStyle(el).pointerEvents !== 'none')
            .filter((el) => !el.classList.contains('bgabutton') || !excluded.some((label) => label.test((el.textContent ?? '').trim())))
            .map((el, i) => {
                el.dataset.randomPick = String(i);

                return { i, label: el.id || (el.textContent ?? '').trim().slice(0, 40) };
            });
    }, [selectors.join(', '), excluded.map((label) => label.source)] as const);

    return tags.map(({ i, label }) => ({ label, locator: tab.game.locator(`[data-random-pick="${i}"]`) }));
}

async function clickable(tab: PlayerTab) {
    for (const selectors of [[CONFIRM], DIALOG, BOARD]) {
        const found = await candidates(tab, selectors, [BACK, SHOWS]);
        if (found.length > 0) return found;
    }

    // The client offers a BANG! with nobody in range, and then only takes it back
    return candidates(tab, BOARD, [SHOWS]);
}

test.setTimeout(900_000);

test(`${PLAYERS} players, random clicks until the game ends (seed ${SEED})`, async ({ table }) => {
    const random = generator(SEED);
    const pick = <T>(items: T[]): T => items[Math.floor(random() * items.length)]!;
    await table.create({ players: PLAYERS, seed: SEED, options: { 111: EXPANSION } });
    const tabs = await table.seats();

    const active = async () => {
        const found: PlayerTab[] = [];
        for (const tab of tabs) {
            if (await tab.frame.evaluate(() => (window as any).gameui.isCurrentPlayerActive())) found.push(tab);
        }

        return found;
    };

    let clicks = 0;
    let idle = 0;
    while ((await tabs[0]!.stateId()) !== ST_END_GAME) {
        expect(++clicks, 'the game never ends').toBeLessThan(MAX_CLICKS);
        const playing = await active();
        const tab = playing.length > 0 ? pick(playing) : pick(tabs);
        const targets = await clickable(tab);
        if (targets.length === 0) {
            // A dialog or a button can come a moment after the tab has settled
            expect(++idle, `nothing to click in state ${await tab.stateId()}: "${await tab.title().innerText()}"`).toBeLessThan(20);
            await tab.page.waitForTimeout(250);
            continue;
        }
        idle = 0;
        const chosen = pick(targets);
        if (process.env.RANDOM_LOG) console.log('CLICK', clicks, tab.playerId, await tab.stateId(), chosen.label, '| of', targets.length);
        // An element can be covered (a tooltip, a card still flying): such a click is let go
        await chosen.locator.click({ timeout: 2_000 }).catch(() => {});
        await table.idle();
    }

    console.log(`seed ${SEED}: ${PLAYERS} players, game ended after ${clicks} clicks`);
});
