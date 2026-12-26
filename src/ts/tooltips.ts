import { formatPowers } from './symbols.js';
import { tplCardTooltip, tplCharacterTooltip, tplEventCardTooltip } from './tpls.js';

export class Tooltips {
    constructor(private readonly bga: BangBga) {}

    text(elementId: string, text: string): void {
        this.bga.gameui.addTooltip(elementId, text, '');
    }

    action(elementId: string, action: string): void {
        this.bga.gameui.addTooltip(elementId, '', action);
    }

    card(elementId: string, card: BangCardView): void {
        this.bga.gameui.addTooltipHtml(elementId, tplCardTooltip(card));
    }

    eventCard(elementId: string, card: BangCardView): void {
        this.bga.gameui.addTooltipHtml(elementId, tplEventCardTooltip(card));
    }

    character(elementId: string, card: { characterId: number | null; character: string; powers: string[] }): void {
        this.bga.gameui.addTooltipHtml(elementId, tplCharacterTooltip(card, formatPowers(card.powers)));
    }
}
