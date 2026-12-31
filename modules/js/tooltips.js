import { formatPowers } from './symbols.js';
import { tplCardTooltip, tplCharacterTooltip, tplEventCardTooltip } from './tpls.js';
export class Tooltips {
    constructor(bga) {
        this.bga = bga;
    }
    text(elementId, text) {
        this.bga.gameui.addTooltip(elementId, text, '');
    }
    action(elementId, action) {
        this.bga.gameui.addTooltip(elementId, '', action);
    }
    card(elementId, card) {
        this.bga.gameui.addTooltipHtml(elementId, tplCardTooltip(card));
    }
    eventCard(elementId, card) {
        this.bga.gameui.addTooltipHtml(elementId, tplEventCardTooltip(card));
    }
    character(elementId, ...cards) {
        const html = cards.map((card) => tplCharacterTooltip(card, formatPowers(card.powers))).join('');
        this.bga.gameui.addTooltipHtml(elementId, html);
    }
}
