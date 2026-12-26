/* What a turn asks of its player: the draws with a choice, the abilities, the discard at its end. */
import { test, expect, card, player } from './fixtures';

test('the end of turn discard can be cancelled, then made', async ({ table }) => {
    const cards = await table.arrange({
        hands: { 1: ['CARD_MISSED', 'CARD_MISSED', 'CARD_MISSED', 'CARD_BANG', 'CARD_BANG'] },
        hp: { 1: 3 },
    });
    const [sheriff] = await table.seats();
    const hand = sheriff.game.locator('#hand-cards .bang-card');

    await sheriff.click('End of turn');
    await sheriff.click('Cancel');
    await expect(sheriff.button('End of turn')).toBeVisible();

    await sheriff.click('End of turn');
    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(card(cards.hands[1][1])));
    await sheriff.click('Confirm discard');

    await expect(hand).toHaveCount(3);
    await expect(sheriff.button('End of turn')).toHaveCount(0);
});

test('Sid Ketchum discards two cards for a life point', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 1: 'SID_KETCHUM' },
        hands: { 1: ['CARD_BANG', 'CARD_MISSED'] },
        hp: { 1: 3 },
    });
    const [sheriff] = await table.seats();

    await sheriff.click('Use ability');
    for (const id of cards.hands[1]) {
        await sheriff.click(sheriff.game.locator(card(id)));
    }
    await sheriff.click('Confirm');

    await expect(sheriff.game.locator(`#player-character-${sheriff.playerId}`)).toHaveAttribute('data-bullets', '4');
    await expect(sheriff.game.locator('#hand-cards .bang-card')).toHaveCount(0);
});

test('Sid Ketchum uses his ability while reacting, after cancelling it once, and still answers', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 2: 'SID_KETCHUM' },
        hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED', 'CARD_MISSED', 'CARD_STAGECOACH', 'CARD_SCOPE'] },
        hp: { 2: 3 },
    });
    const [sheriff, sid] = await table.seats();
    const [first, second, coach] = cards.hands[2];
    const hand = sid.game.locator('#hand-cards .bang-card');
    const lives = sid.game.locator(`#player-character-${sid.playerId}`);

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(sid.playerId)} .player-info`));
    await sid.click('Use ability');
    await sid.click(sid.game.locator(card(first)));
    await sid.click('Cancel');
    await expect(hand).toHaveCount(4);

    await sid.click('Use ability');
    await sid.click(sid.game.locator(card(first)));
    await sid.click(sid.game.locator(card(coach)));
    await sid.click('Confirm');
    await expect(lives).toHaveAttribute('data-bullets', '4');
    await expect(hand).toHaveCount(2);

    await sid.click(sid.game.locator(card(second)));
    await expect(hand).toHaveCount(1);
    await expect(lives).toHaveAttribute('data-bullets', '4');
});

test('Kit Carlson keeps two of three cards', async ({ table }) => {
    await table.arrange({ characters: { 1: 'KIT_CARLSON' }, hands: { 1: [] } });
    const [sheriff] = await table.seats();
    const offered = sheriff.game.locator('#popin_selectCard .bang-card');

    await expect(offered).toHaveCount(3);
    await sheriff.click(offered.nth(0));
    await sheriff.click(offered.nth(1));
    await sheriff.click(sheriff.game.locator('#popin_selectCard .bgabutton').filter({ hasText: 'Confirm selection' }));

    await expect(sheriff.game.locator('#hand-cards .bang-card')).toHaveCount(2);
    await expect(sheriff.button('End of turn')).toBeVisible();
});

test('a card selection that is closed and opened again starts with nothing picked', async ({ table }) => {
    await table.arrange({ characters: { 1: 'KIT_CARLSON' }, hands: { 1: [] } });
    const [sheriff] = await table.seats();
    const offered = sheriff.game.locator('#popin_selectCard .bang-card');
    const idsOf = async (cards: typeof offered) =>
        (await cards.evaluateAll((elements) => elements.map((element) => element.id.replace(/\D+/g, '')))).sort();

    await expect(offered).toHaveCount(3);
    const [, second, third] = await offered.evaluateAll((elements) => elements.map((element) => element.id.replace(/\D+/g, '')));
    await sheriff.click(offered.nth(0));
    await sheriff.click(sheriff.game.locator('#popin_selectCard_close'));
    await sheriff.click('Show cards');
    await sheriff.click(offered.nth(1));
    await sheriff.click(offered.nth(2));
    await sheriff.click(sheriff.game.locator('#popin_selectCard .bgabutton').filter({ hasText: 'Confirm selection' }));

    const hand = sheriff.game.locator('#hand-cards .bang-card');
    await expect(hand).toHaveCount(2);
    expect(await idsOf(hand)).toEqual([second, third].sort());
});

test('Lucky Duke picks which of two cards his Barrel flips', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 2: 'LUCKY_DUKE' },
        hands: { 1: ['CARD_BANG'], 2: [] },
        inPlay: { 2: ['CARD_BARREL'] },
        deck: ['CARD_STAGECOACH', 'CARD_STAGECOACH'],
    });
    const [sheriff, duke] = await table.seats();

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(duke.playerId)} .player-info`));
    await duke.click('Use barrel');
    const flipped = duke.game.locator('#popin_selectCard .bang-card');
    await expect(flipped).toHaveCount(2);
    await duke.click(flipped.first());
    await duke.click(duke.game.locator('#popin_selectCard .bgabutton').filter({ hasText: 'Confirm selection' }));

    // Neither is a heart, and Lucky Duke has nothing else to answer with
    await expect(sheriff.game.locator(`#player-character-${duke.playerId}`)).toHaveAttribute('data-bullets', '3');
});

test('General Store: everybody picks from the dialog, a reload in the middle keeps it', async ({ table }) => {
    const cards = await table.arrange({
        hands: { 1: ['CARD_GENERAL_STORE'], 2: [], 3: [], 4: [] },
        deck: ['CARD_BEER', 'CARD_SCOPE', 'CARD_MUSTANG', 'CARD_SALOON'],
        prefs: { 108: 0 },
    });
    const tabs = await table.seats();

    await tabs[0].click(tabs[0].game.locator(card(cards.hands[1][0])));
    for (const [seat, tab] of tabs.entries()) {
        if (seat === 1) {
            await tab.reload();
        }
        const pool = tab.game.locator('#popin_selectCard .bang-card');
        await expect(pool).toHaveCount(4 - seat);
        await tab.click(pool.first());
        await tab.click(tab.game.locator('#popin_selectCard .bgabutton').filter({ hasText: 'Confirm selection' }));
    }

    for (const tab of tabs) {
        await expect(tab.game.locator('#hand-cards .bang-card')).toHaveCount(1);
    }
});

test('the cards drawn at the start of a turn show without a reload', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 2: 'WILLY_THE_KID' },
        hands: { 1: ['CARD_BANG'], 2: [] },
        deck: ['CARD_BEER', 'CARD_SCOPE'],
    });
    const [sheriff, next, third] = await table.seats();

    await sheriff.click('End of turn');

    await expect(next.game.locator('#hand-cards .bang-card')).toHaveCount(2);
    for (const id of cards.deck) {
        await expect(next.game.locator(`#hand-cards ${card(id)}`)).toBeVisible();
        await expect(sheriff.game.locator(card(id))).toHaveCount(0);
        await expect(third.game.locator(card(id))).toHaveCount(0);
    }
});
