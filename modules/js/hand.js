import { byId, destroy, place } from './dom.js';
import { getRole } from './roles.js';
import { tplHand } from './tpls.js';
export class Hand {
    constructor(tooltips) {
        this.tooltips = tooltips;
    }
    create(player, cards) {
        const role = getRole(player.role);
        place(tplHand(role), 'board-wrapper');
        player.hand.forEach((card) => cards.add(card, 'hand-cards'));
        if (role)
            this.tooltips.text('role-card', role.text);
    }
    destroy() {
        destroy('hand');
    }
    center() {
        const hand = byId('hand-cards');
        if (!hand)
            return;
        const cardsWidth = Array.from(hand.querySelectorAll('.bang-card')).reduce((sum, card) => sum + card.clientWidth, 0);
        hand.classList.toggle('centered', cardsWidth < hand.clientWidth);
    }
}
