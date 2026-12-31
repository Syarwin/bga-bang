/* The table around the cards: choosing characters, events, eliminations, the end, help, the log, a reload. */
import { test, expect, card, player } from './fixtures';

const CHOOSE = { 110: 1102 };
const HIGH_NOON_WITH_GHOST_TOWN = { 111: 1112, 112: 1123 };
const FISTFUL = { 111: 1113 };

test('characters are chosen, from a dialog closed and opened again', async ({ table }) => {
    await table.create({ players: 4, options: CHOOSE });
    const tabs = await table.seats();

    for (const tab of tabs) {
        const characters = tab.game.locator('#popin_chooseCharacter .player-info');
        await expect(characters).toHaveCount(2);
        await tab.click(tab.game.locator('#popin_chooseCharacter_close'));
        await expect(tab.game.locator('#popin_chooseCharacter')).toHaveCount(0);
        await tab.click('Show characters');
        await expect(characters).toHaveCount(2);
        await tab.click(characters.nth(1));
    }

    for (const tab of tabs) {
        await expect(tab.game.locator('#hand-cards .bang-card').first()).toBeVisible();
    }
});

test('the Ghost Town disclaimer is agreed to once', async ({ table }) => {
    await table.create({ players: 4, options: HIGH_NOON_WITH_GHOST_TOWN });
    const [first] = await table.seats();
    const disclaimer = first.game.locator('#popin_bang-information-dialog');

    await expect(disclaimer).toBeVisible();
    await first.click(disclaimer.locator('.bgabutton'));
    await expect(disclaimer).toHaveCount(0);

    await first.reload();
    await expect(disclaimer).toHaveCount(0);
});

test('an event pops up when nobody can use it', async ({ table }) => {
    await table.arrange({ options: FISTFUL, event: 'CARD_BLOOD_BROTHERS', hands: { 1: [] }, hp: { 2: 1 } });
    const [sheriff, next] = await table.seats();

    await expect(sheriff.game.locator('#eventActive .bang-card')).toBeVisible();
    await sheriff.click('End of turn');

    for (const tab of [sheriff, next]) {
        await expect(tab.game.locator('#head_infomsg')).toContainText('cannot use the effect of Blood Brothers');
    }
});

test('a killed player shows their role', async ({ table }) => {
    const cards = await table.arrange({ hands: { 1: ['CARD_BANG'], 2: [] }, hp: { 2: 1 } });
    const [sheriff, outlaw, third] = await table.seats();
    const role = (tab: typeof sheriff) => tab.game.locator(`#player-role-${outlaw.playerId}`);

    await expect(role(third)).toHaveCount(0);
    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(outlaw.playerId)} .player-info`));

    for (const tab of table.tabs) {
        await expect(role(tab)).toHaveAttribute('data-role', '2');
    }
    await third.reload();
    await expect(role(third)).toHaveAttribute('data-role', '2');
    await expect(third.game.locator(player(outlaw.playerId))).toHaveCount(0);
});

test('the game ends when the Sheriff dies', async ({ table }) => {
    const cards = await table.arrange({ hands: { 1: ['CARD_DUEL'], 2: ['CARD_BANG'] }, hp: { 1: 1 } });
    const [sheriff, outlaw] = await table.seats();

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(outlaw.playerId)} .player-info`));
    await outlaw.click(outlaw.game.locator(card(cards.hands[2][0])));

    for (const tab of table.tabs) {
        expect(await tab.stateId()).toBe(99);
    }
});

test('the help dialog lists the roles and every character', async ({ table }) => {
    await table.arrange({});
    const [first] = await table.seats();

    await first.click(first.game.locator('#help-icon').first());
    await expect(first.game.locator('#popin_playersHelp .dialog-character')).toHaveCount(4);
    await expect(first.game.locator('#popin_playersHelp .dialog-role')).toHaveCount(3);
    await first.click(first.game.locator('#popin_playersHelp_close'));
    await expect(first.game.locator('#popin_playersHelp')).toHaveCount(0);
});

test('the log has its cards and their suits, and its lines after a reload', async ({ table }) => {
    const cards = await table.arrange({ hands: { 1: ['CARD_BANG'], 2: ['CARD_MISSED'] } });
    const [sheriff, target] = await table.seats();
    const suits = target.game.locator('#logs .card-copy-color');

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(target.playerId)} .player-info`));
    await target.click(target.game.locator(card(cards.hands[2][0])));
    await expect(suits).toHaveCount(2);

    await target.reload();
    await expect(target.game.locator('#logs')).toContainText('BANG!');
    await expect(target.game.locator('#logs')).toContainText('Missed!');
    await expect(target.game.locator('#logs')).not.toContainText('${');
});

test('the log names the ability that brought a card, also after a reload', async ({ table }) => {
    const cards = await table.arrange({
        characters: { 1: 'WILLY_THE_KID', 2: 'BART_CASSIDY' },
        hands: { 1: ['CARD_BANG', 'CARD_BEER'], 2: ['CARD_MISSED'] },
    });
    const [sheriff, bart] = await table.seats();

    await sheriff.click(sheriff.game.locator(card(cards.hands[1][0])));
    await sheriff.click(sheriff.game.locator(`${player(bart.playerId)} .player-info`));
    await bart.click('Pass');
    await expect(bart.game.locator('#logs')).toContainText(/You draw .+ from the deck \(Bart Cassidy ability\)/);
    await expect(sheriff.game.locator('#logs')).toContainText('draws a card from the deck (Bart Cassidy ability)');

    for (const tab of [sheriff, bart]) {
        await tab.reload();
        await expect(tab.game.locator('#logs')).toContainText('from the deck (Bart Cassidy ability)');
        await expect(tab.game.locator('#logs')).not.toContainText('${');
    }
});

test('Abandoned Mine: a card drawn from the discard pile uncovers the right one', async ({ table }) => {
    const played = ['CARD_STAGECOACH', 'CARD_STAGECOACH', 'CARD_SALOON', 'CARD_WELLS_FARGO', 'CARD_INDIANS'];
    const cards = await table.arrange({
        options: FISTFUL,
        event: 'CARD_ABANDONED_MINE',
        hands: { 1: played, 2: [], 3: [], 4: [] },
        discard: ['CARD_BEER', 'CARD_SCOPE', 'CARD_MUSTANG', 'CARD_BARREL', 'CARD_GATLING'],
    });
    const [sheriff, next] = await table.seats();
    const shown = () =>
        next.frame.evaluate(() => {
            const pile = document.querySelector('#discard')!.getBoundingClientRect();

            return document.elementFromPoint(pile.x + pile.width / 2, pile.y + pile.height / 2)!.closest('.bang-card')?.id;
        });

    for (const id of cards.hands[1]) {
        await sheriff.click(sheriff.game.locator(card(id)));
    }
    await sheriff.click('End of turn');
    const excess = Number((await sheriff.title().innerText()).match(/discard (\d+)/)![1]);
    for (let i = 0; i < excess; i++) {
        await sheriff.click(sheriff.game.locator('#hand-cards .bang-card').nth(i));
    }
    await sheriff.click('Confirm discard');
    await expect(next.button('End of turn')).toBeVisible();

    const live = await shown();
    await next.reload();
    expect(live).toBe(await shown());
});
