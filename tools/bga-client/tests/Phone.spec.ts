/*
 * A phone: BGA lays the whole page out at gameinfos' `min` of 840px and scales
 * it down (`"autoscale": "viewport"`), popups included. Report 264269.
 */
import { card, expect, test } from './fixtures';

test.use({ viewport: { width: 393, height: 780 }, isMobile: true, hasTouch: true });

test('a full General Store fits a phone', async ({ table }) => {
    const cards = await table.arrange({ players: 7, hands: { 1: ['CARD_GENERAL_STORE', 'CARD_BEER'] } });
    const sheriff = await table.open(table.players[0]);
    expect(await sheriff.frame.evaluate(() => window.innerWidth)).toBe(840);

    await sheriff.game.locator(card(cards.hands[1][0])).tap();
    await table.idle();
    const store = sheriff.game.locator('#popin_selectCard .bang-card');
    await expect(store).toHaveCount(7);
    for (const box of await Promise.all((await store.all()).map((one) => one.boundingBox()))) {
        expect(box!.x).toBeGreaterThanOrEqual(0);
        expect(box!.x + box!.width).toBeLessThanOrEqual(393);
    }

    await sheriff.page.screenshot({ path: test.info().outputPath('general-store.png') });
    await store.first().tap();
    await sheriff.game.locator('#popin_selectCard .bgabutton').filter({ hasText: 'Confirm selection' }).tap();
    await table.idle();
    await expect(store).toHaveCount(6);
    await expect(sheriff.game.locator('#hand-cards .bang-card')).toHaveCount(2);
});
