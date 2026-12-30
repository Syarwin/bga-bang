/*
 * Cards aimed at somebody, played in one tab and answered in another. The
 * Sheriff keeps a Beer where their turn has to go on: an empty hand ends it.
 * A player with nothing to answer with is not asked.
 */
import { test, expect, card, player, type PlayerTab } from './fixtures';

const lives = (tab: PlayerTab, of: PlayerTab) => tab.game.locator(`#player-character-${of.playerId}`);

test('a BANG! is answered with a Missed!, the next one costs a life point', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 1: 'WILLY_THE_KID' },
        hands: { 1: ['CARD_BANG', 'CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED', 'CARD_MISSED'] },
    });
    const [sheriff, target] = await table.seats();
    const [first, second] = cards.hands[1];
    const [missed] = cards.hands[2];

    await sheriff.click(sheriff.game.locator(card(first)));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await expect(target.title()).toContainText('may react');
    await target.click(target.game.locator(card(missed)));
    await expect(lives(sheriff, target)).toHaveAttribute('data-bullets', '4');

    await sheriff.click(sheriff.game.locator(card(second)));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await target.click('Pass');
    for (const tab of table.tabs) {
        await expect(lives(tab, target)).toHaveAttribute('data-bullets', '3');
    }
});

test('the one who attacked can reload while the attack is answered', async ({ table }) => {
    const cards = await table.arrange({ hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED'] } });
    const [sheriff, target] = await table.seats();

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await sheriff.reload();
    await target.click('Pass');

    await expect(lives(sheriff, target)).toHaveAttribute('data-bullets', '3');
});

test('Slab the Killer: two Missed! stop his BANG!', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 1: 'SLAB_THE_KILLER' },
        hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED', 'CARD_MISSED'] },
    });
    const [sheriff, target] = await table.seats();

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await target.click(target.game.locator(card(cards.hands[2][0])));
    await target.click(target.game.locator(card(cards.hands[2][1])));
    await target.click('Confirm react');

    await expect(lives(sheriff, target)).toHaveAttribute('data-bullets', '4');
    await expect(lives(sheriff, target)).toHaveAttribute('data-hand', '0');
});

test('Slab the Killer: one Missed! is not enough, and the client asks first', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 1: 'SLAB_THE_KILLER' },
        hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED', 'CARD_MISSED'] },
    });
    const [sheriff, target] = await table.seats();

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await target.click(target.game.locator(card(cards.hands[2][0])));
    await target.click('Play single card');
    await target.confirm();
    await target.click('Pass');

    await expect(lives(sheriff, target)).toHaveAttribute('data-bullets', '3');
    await expect(lives(sheriff, target)).toHaveAttribute('data-hand', '1');
});

test('Cat Balou takes a card from the hand, then one in play', async ({ table }) => {
    const cards = await table.arrange({
        hands: { 1: ['CARD_CAT_BALOU', 'CARD_CAT_BALOU'], 2: ['CARD_BEER'] },
        inPlay: { 2: ['CARD_BARREL'] },
    });
    const [sheriff, target] = await table.seats();
    const [barrel] = cards.inPlay[2];

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await expect(lives(sheriff, target)).toHaveAttribute('data-hand', '0');

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][1])));
    await sheriff.click(sheriff.game.locator(card(barrel)));
    for (const tab of table.tabs) {
        await expect(tab.game.locator(`#player-inplay-${target.playerId} .bang-card`)).toHaveCount(0);
    }
});

test('Panic! brings a card in play into the hand', async ({ table }) => {
    const cards = await table.arrange({ hands: { 1: ['CARD_PANIC'], 2: [] }, inPlay: { 2: ['CARD_SCOPE'] } });
    const [sheriff, target] = await table.seats();
    const [scope] = cards.inPlay[2];

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(card(scope)));

    await expect(sheriff.game.locator(`#hand ${card(scope)}`)).toBeVisible();
    await expect(target.game.locator(`#player-inplay-${target.playerId} .bang-card`)).toHaveCount(0);
});

test('Ricochet: a BANG! aimed at a card discards it', async ({ table }) => {
    const cards = await table.arrange({
        options: { 111: 1113 },
        event: 'CARD_RICOCHET',
        hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED'] },
        inPlay: { 2: ['CARD_SCOPE'] },
    });
    const [sheriff, target] = await table.seats();
    const [scope] = cards.inPlay[2];

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(card(scope)));
    await expect(target.title()).toContainText('ricocheting');
    await target.click('Pass');

    await expect(target.game.locator(`#player-inplay-${target.playerId} .bang-card`)).toHaveCount(0);
    await expect(lives(sheriff, target)).toHaveAttribute('data-bullets', '4');
});

test('Panic! brings an unseen card from a hand into the thief\'s hand only', async ({ table }) => {
    const cards = await table.arrange({ hands: { 1: ['CARD_PANIC'], 2: ['CARD_BEER'] } });
    const [sheriff, target, third] = await table.seats();
    const [beer] = cards.hands[2];

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));

    await expect(sheriff.game.locator(`#hand-cards ${card(beer)}`)).toBeVisible();
    await expect(sheriff.game.locator('#hand-cards .bang-card')).toHaveCount(1);
    await expect(target.game.locator('#hand-cards .bang-card')).toHaveCount(0);
    await expect(third.game.locator(card(beer))).toHaveCount(0);
    for (const tab of table.tabs) {
        await expect(lives(tab, target)).toHaveAttribute('data-hand', '0');
        await expect(lives(tab, sheriff)).toHaveAttribute('data-hand', '1');
    }
});

test('Brawl: whoever plays it chooses for each player, a card in play or their hand', async ({ table }) => {
    const cards = await table.arrange({
        options: { 116: 1 },
        hands: { 1: ['CARD_BRAWL', 'CARD_JAIL', 'CARD_MISSED'], 2: ['CARD_BEER'], 3: ['CARD_SALOON'], 4: [] },
        inPlay: { 2: ['CARD_BARREL', 'CARD_SCOPE'], 3: ['CARD_MUSTANG'] },
    });
    const [sheriff, second, third] = await table.seats();
    const [brawl, jail] = cards.hands[1];
    const [barrel, scope] = cards.inPlay[2];

    await sheriff.click(sheriff.game.locator(card(brawl)));
    await sheriff.click(sheriff.game.locator(card(jail)));
    await expect(sheriff.title()).toContainText('to discard');
    await expect(second.button('Card from hand')).toHaveCount(0);
    await sheriff.click(sheriff.game.locator(card(scope)));
    await sheriff.click('Card from hand');

    await expect(sheriff.button('End of turn')).toBeVisible();
    for (const tab of table.tabs) {
        await expect(tab.game.locator(`#player-inplay-${second.playerId} ${card(barrel)}`)).toBeVisible();
        await expect(tab.game.locator(`#player-inplay-${second.playerId} .bang-card`)).toHaveCount(1);
        await expect(tab.game.locator(`#player-inplay-${third.playerId} .bang-card`)).toHaveCount(1);
        await expect(lives(tab, second)).toHaveAttribute('data-hand', '1');
        await expect(lives(tab, third)).toHaveAttribute('data-hand', '0');
    }
});
