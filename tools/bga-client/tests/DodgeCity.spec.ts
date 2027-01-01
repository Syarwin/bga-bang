/* Dodge City: green cards, "discard another card", the choices of its characters. Brawl is in Attacks.spec.ts. */
import { test, expect, card, player, type PlayerTab } from './fixtures';

const DODGE_CITY = { 116: 1 };

const character = (tab: PlayerTab, of: PlayerTab) => tab.game.locator(`#player-character-${of.playerId}`);

test('a green card waits a turn, also after a reload, then answers a BANG!', async ({ table }) => {
    const cards = await table.arrange({
        options: DODGE_CITY,
        characters: { 1: 'WILLY_THE_KID', 2: 'VULTURE_SAM' },
        hands: { 1: ['CARD_SOMBRERO', 'CARD_BEER'], 2: ['CARD_BANG', 'CARD_BEER'] },
    });
    const [sheriff, next] = await table.seats();
    const [sombrero] = cards.hands[1];
    const waiting = (tab: PlayerTab) => tab.game.locator(`#player-inplay-${sheriff.playerId} ${card(sombrero)}.waiting`);

    await sheriff.click(sheriff.game.locator(card(sombrero)));
    for (const tab of table.tabs) await expect(waiting(tab)).toHaveCount(1);
    await sheriff.reload();
    await expect(waiting(sheriff)).toHaveCount(1);
    await expect(sheriff.button(/^\s*Use Sombrero\s*$/i)).toHaveCount(0);

    await sheriff.click('End of turn');
    for (const tab of table.tabs) await expect(waiting(tab)).toHaveCount(0);
    await next.click(next.game.locator(card(cards.hands[2][0])));
    await next.click(next.game.locator(`${player(sheriff.playerId)} .player-info`));
    await sheriff.click(/^\s*Use Sombrero\s*$/i);

    for (const tab of table.tabs) {
        await expect(tab.game.locator(`#player-inplay-${sheriff.playerId} .bang-card`)).toHaveCount(0);
        await expect(character(tab, sheriff)).toHaveAttribute('data-bullets', '5');
    }
});

test('a green card a Ricochet is aimed at does not go along with a Missed!', async ({ table }) => {
    const cards = await table.arrange({
        options: { ...DODGE_CITY, 111: 1113 },
        event: 'CARD_RICOCHET',
        characters: { 1: 'SLAB_THE_KILLER' },
        hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED', 'CARD_BEER'] },
        inPlay: { 2: ['CARD_BIBLE'] },
    });
    const [sheriff, target] = await table.seats();
    const [bible] = cards.inPlay[2];

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(card(bible)));
    await target.click(target.game.locator(card(cards.hands[2][0])));
    await target.click(target.game.locator(card(bible)));

    await expect(target.game.locator(`${card(bible)}.selected`)).toHaveCount(0);
    await expect(target.button('Confirm react')).toHaveCount(0);
    await expect(target.button('Play single card')).toHaveCount(1);
});

test('Tequila takes another card, then a player; Undo gives both back', async ({ table }) => {
    const cards = await table.arrange({
        options: DODGE_CITY,
        hands: { 1: ['CARD_TEQUILA', 'CARD_JAIL', 'CARD_BEER'] },
        hp: { 3: 2 },
    });
    const [sheriff, , third] = await table.seats();
    const [tequila, jail] = cards.hands[1];
    const hand = sheriff.game.locator('#hand-cards .bang-card');

    await sheriff.click(sheriff.game.locator(card(tequila)));
    await expect(sheriff.title()).toContainText('another card to discard');
    await sheriff.click(sheriff.game.locator(card(jail)));
    await sheriff.click('Undo');
    await expect(hand).toHaveCount(3);

    await sheriff.click(sheriff.game.locator(card(tequila)));
    await sheriff.click(sheriff.game.locator(card(jail)));
    await sheriff.click(sheriff.game.locator(`${player(third.playerId)} .player-info`));

    await expect(hand).toHaveCount(1);
    for (const tab of table.tabs) await expect(character(tab, third)).toHaveAttribute('data-bullets', '3');
});

test('Vera Custer copies a character: a portrait on her card and its text in the help, also after a reload', async ({ table }) => {
    await table.arrange({
        options: DODGE_CITY,
        characters: { 1: 'WILLY_THE_KID', 2: 'VERA_CUSTER', 3: 'PIXIE_PETE', 4: 'PAUL_REGRET' },
        hands: { 1: ['CARD_BEER'], 2: [] },
    });
    const [sheriff, vera] = await table.seats();
    const portrait = (tab: PlayerTab) => tab.game.locator(`#copied-character-${vera.playerId}`);
    const pixiePete = /^\s*Pixie Pete\s*$/i;

    await sheriff.click('End of turn');
    await expect(sheriff.button(pixiePete)).toHaveCount(0);
    await vera.click(pixiePete);

    await expect(vera.game.locator('#hand-cards .bang-card')).toHaveCount(3);
    for (const tab of table.tabs) await expect(portrait(tab)).toHaveAttribute('data-character', '23');
    await sheriff.reload();
    await expect(portrait(sheriff)).toHaveAttribute('data-character', '23');

    await sheriff.click(sheriff.game.locator('#help-icon').first());
    const help = sheriff.game.locator('#popin_playersHelp .dialog-character[data-character="20"]');
    await expect(help).toContainText('Vera Custer');
    await expect(help).toContainText('draws 3 cards instead of 2');
});

test('Doc Holyday discards two cards to shoot, and can cancel before', async ({ table }) => {
    const cards = await table.arrange({
        options: DODGE_CITY,
        characters: { 1: 'DOC_HOLYDAY', 2: 'WILLY_THE_KID' },
        hands: { 1: ['CARD_BEER', 'CARD_JAIL', 'CARD_SALOON'], 2: ['CARD_MISSED'] },
    });
    const [doc, target] = await table.seats();
    const [beer, jail] = cards.hands[1];

    await doc.click('Discard 2 cards to shoot');
    await doc.click(doc.game.locator(card(beer)));
    await doc.click('Cancel');
    await doc.click('Discard 2 cards to shoot');
    await doc.click(doc.game.locator(card(beer)));
    await doc.click(doc.game.locator(card(jail)));
    await doc.click(doc.game.locator(`${player(target.playerId)} .player-info`));
    await target.click('Pass');

    for (const tab of table.tabs) await expect(character(tab, target)).toHaveAttribute('data-bullets', '3');
    await expect(doc.game.locator('#hand-cards .bang-card')).toHaveCount(1);
    await expect(doc.button('Discard 2 cards to shoot')).toHaveCount(0);
});
