/*
 * The pure modules of the TypeScript client, without a table or a browser.
 */
import { test, expect } from '@playwright/test';
import { backCard, cardTypes, cardView, flyingCard } from '../../../src/ts/cardData';
import { logCardName, replaceSuits, truncate } from '../../../src/ts/symbols';
import { seatNumbers } from '../../../src/ts/seats';
import { tplCardTooltip } from '../../../src/ts/tpls';

(globalThis as any)._ = (text: string) => text;

const table = (eliminated: number[] = []) =>
    [3, 1, 4, 2].map((no) => ({ id: no * 10, no, eliminated: eliminated.includes(no) ? 1 : 0 }));

test('seats start at the viewer', () => {
    expect(seatNumbers(table(), 30, false)).toEqual({ 30: 0, 40: 1, 10: 2, 20: 3 });
});

test('the viewer can sit at the bottom', () => {
    expect(seatNumbers(table(), 30, true)).toEqual({ 30: 2, 40: 3, 10: 0, 20: 1 });
});

test('the eliminated leave no empty seat', () => {
    expect(seatNumbers(table([4]), 30, false)).toEqual({ 30: 0, 10: 1, 20: 2 });
});

test('a spectator or an eliminated viewer sees the turn order', () => {
    expect(seatNumbers(table(), 99, false)).toEqual({ 10: 0, 20: 1, 30: 2, 40: 3 });
    expect(seatNumbers(table([3]), 30, false)).toEqual({ 10: 0, 20: 1, 40: 2 });
});

test('a card takes its name and text from its type', () => {
    const types = cardTypes([{ type: 5, name: 'Bang!', text: 'Shoot' }]);
    const view = cardView(types, { id: 7, type: 5, color: 'H', value: 'A' }, 'S');
    expect(view).toMatchObject({ uid: '7', name: 'BANG!', text: 'Shoot', colorOverride: 'S', flipped: false });
    expect(flyingCard(view)).toMatchObject({ uid: '7slide', extraClass: ' slide' });
    expect(flyingCard(backCard()).uid).toBe('-1slide');
});

test('a green card says that it has to be put in play', () => {
    const types = cardTypes([{ type: 33, name: 'Sombrero', text: 'Avoid', isGreen: true }, { type: 6, name: 'Missed!', text: 'Avoid' }]);
    expect(tplCardTooltip(cardView(types, { id: 7, type: 33 }, ''))).toContain('put it in play first');
    expect(tplCardTooltip(cardView(types, { id: 8, type: 6 }, ''))).not.toContain('put it in play first');
});

test('suits in texts and log lines', () => {
    expect(replaceSuits('Red {H}/{D}').match(/data-color="."/g)).toEqual(['data-color="H"', 'data-color="D"']);
    expect(logCardName('Bang!', { id: 1, type: 5, color: 'H', value: 'A' }, '')).not.toContain('override"><');
    expect(logCardName('Bang!', { id: 1, type: 5, color: 'H', value: 'A' }, 'S')).toContain('card-copy-color-override');
    expect(truncate('Abcdefghijkl', 11)).toBe('Abcdefghij&hellip;');
    expect(truncate('Abc', 11)).toBe('Abc');
});
