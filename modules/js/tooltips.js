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
    character(elementId, card) {
        this.bga.gameui.addTooltipHtml(elementId, tplCharacterTooltip(card, formatPowers(card.powers)));
    }
}
