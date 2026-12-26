import { JOURDONNAIS, SID_KETCHUM } from './constants.js';
import { all, byId } from './dom.js';
export class Abilities {
    constructor(actions, selection) {
        this.actions = actions;
        this.selection = selection;
    }
    button(character, onCancel) {
        this.actions.button('buttonUseAbility', _('Use ability'), () => this.use(character, onCancel));
    }
    use(character, onCancel) {
        this.selection.selected = [];
        if (character === JOURDONNAIS) {
            this.perform();
        }
        else if (character === SID_KETCHUM) {
            const cards = all('#hand .bang-card').map((card) => ({ id: Number(card.dataset['id']) }));
            this.selection.amount = 2;
            this.selection.makeCards(cards, (card) => this.toggle(card));
            this.actions.title(_('You must select two cards'));
            this.actions.removeButtons();
            this.actions.button('buttonCancelUseAbility', _('Cancel'), onCancel, 'secondary');
        }
    }
    toggle(card) {
        this.selection.toggle(card);
        if (this.selection.isIncomplete) {
            byId('buttonConfirmUseAbility')?.remove();
        }
        else {
            this.actions.button('buttonConfirmUseAbility', _('Confirm'), () => this.perform());
        }
    }
    perform() {
        this.actions.perform('actUseAbility', { cards: this.selection.selected.join(';') });
    }
}
