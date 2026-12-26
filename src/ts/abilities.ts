import type { Actions } from './actions.js';
import { JOURDONNAIS, SID_KETCHUM } from './constants.js';
import { all, byId } from './dom.js';
import type { Selection } from './selection.js';

export class Abilities {
    constructor(
        private readonly actions: Actions,
        private readonly selection: Selection,
    ) {}

    button(character: number, onCancel: () => void): void {
        this.actions.button('buttonUseAbility', _('Use ability'), () => this.use(character, onCancel));
    }

    private use(character: number, onCancel: () => void): void {
        this.selection.selected = [];
        if (character === JOURDONNAIS) {
            this.perform();
        } else if (character === SID_KETCHUM) {
            const cards = all('#hand .bang-card').map((card) => ({ id: Number(card.dataset['id']) }));
            this.selection.amount = 2;
            this.selection.makeCards(cards, (card) => this.toggle(card));
            this.actions.title(_('You must select two cards'));
            this.actions.removeButtons();
            this.actions.button('buttonCancelUseAbility', _('Cancel'), onCancel, 'secondary');
        }
    }

    private toggle(card: { id: number }): void {
        this.selection.toggle(card);
        if (this.selection.isIncomplete) {
            byId('buttonConfirmUseAbility')?.remove();
        } else {
            this.actions.button('buttonConfirmUseAbility', _('Confirm'), () => this.perform());
        }
    }

    private perform(): void {
        this.actions.perform('actUseAbility', { cards: this.selection.selected.join(';') });
    }
}
