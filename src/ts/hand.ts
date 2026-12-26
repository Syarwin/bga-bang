import type { Cards } from './cards.js';
import { byId, destroy, place } from './dom.js';
import { getRole } from './roles.js';
import type { Tooltips } from './tooltips.js';
import { tplHand } from './tpls.js';

/** The viewer's role card and hand */
export class Hand {
    constructor(private readonly tooltips: Tooltips) {}

    create(player: BangPlayer, cards: Cards): void {
        const role = getRole(player.role);
        place(tplHand(role), 'board-wrapper');
        player.hand.forEach((card) => cards.add(card, 'hand-cards'));
        if (role) this.tooltips.text('role-card', role.text);
    }

    destroy(): void {
        destroy('hand');
    }

    /** Centred while the cards don't fill the width, from the left once they scroll */
    center(): void {
        const hand = byId('hand-cards');
        if (!hand) return;

        const cardsWidth = Array.from(hand.querySelectorAll('.bang-card')).reduce((sum, card) => sum + card.clientWidth, 0);
        hand.classList.toggle('centered', cardsWidth < hand.clientWidth);
    }
}
