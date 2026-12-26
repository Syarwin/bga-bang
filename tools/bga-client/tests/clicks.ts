/* What a tab offers to click, for the specs that play by clicking at random. */
import { expect, type PlayerTab, type Table } from './fixtures';

const SPECTATOR = 0;
const ST_END_GAME = 99;

/** Labels clicked only when nothing else is left: what takes a move back. Never: what only shows a window. */
const BACK = /^(undo|cancel)/i;
const SHOWS = /^show /i;

/** What a click can hit. With a dialog open, only what is in it. */
const BOARD = ['#generalactions .bgabutton', '#board .selectable', '#hand .selectable', '#deck.selectable', '#discard.selectable .bang-card'];
const DIALOG = ['[id^="popin_"] .selectable', '[id^="popin_"] .bgabutton', '#popin_chooseCharacter .player-info'];
const CONFIRM = '.standard_popin .bgabutton';

/** mulberry32: small, seeded, the same sequence in every run. */
export function generator(seed: number): () => number {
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

/** What a player would click next, the confirmation and the dialog in front first. */
export async function clickable(tab: PlayerTab) {
    for (const selectors of [[CONFIRM], DIALOG, BOARD]) {
        const found = await candidates(tab, selectors, [BACK, SHOWS]);
        if (found.length > 0) return found;
    }

    // The client offers a BANG! with nobody in range, and then only takes it back
    return candidates(tab, BOARD, [SHOWS]);
}

/** Clicks what an active player is offered, `while` there is something left to do. */
export async function play(table: Table, random: () => number, limit: number, done: () => boolean): Promise<void> {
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
