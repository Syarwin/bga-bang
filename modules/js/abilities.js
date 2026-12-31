import { CHUCK_WENGAM, DOC_HOLYDAY, JOSE_DELGADO, SID_KETCHUM } from './constants.js';
import { all, byId } from './dom.js';
import { unreleased } from './unreleased.js';
export class Abilities {
    constructor(actions, selection, model) {
        this.actions = actions;
        this.selection = selection;
        this.model = model;
    }
    button(character, onCancel, options) {
        this.actions.button('buttonUseAbility', this.label(character), () => this.use(character, onCancel, options));
    }
    label(character) {
        const labels = {
            [JOSE_DELGADO]: unreleased('Discard a blue card'),
            [CHUCK_WENGAM]: unreleased('Lose a life point, draw 2 cards'),
            [DOC_HOLYDAY]: unreleased('Discard 2 cards to shoot'),
        };
        return labels[character] ?? _('Use ability');
    }
    use(character, onCancel, options) {
        this.selection.selected = [];
        if (character === SID_KETCHUM) {
            const ids = all('#hand .bang-card').map((card) => Number(card.dataset['id']));
            this.offerCards({ card_ids: ids, amount: 2 }, onCancel);
        }
        else if (options) {
            this.offerCards(options, onCancel);
        }
        else {
            this.perform();
        }
    }
    offerCards(options, onCancel) {
        this.selection.amount = options.amount;
        this.selection.makeCards(options.card_ids.map((id) => ({ id })), (card) => this.toggle(card, options.targets));
        this.actions.title(options.amount === 1 ? unreleased('You must select a blue card') : _('You must select two cards'));
        this.actions.removeButtons();
        this.actions.button('buttonCancelUseAbility', _('Cancel'), onCancel, 'secondary');
    }
    toggle(card, targets) {
        this.selection.toggle(card);
        if (this.selection.isIncomplete) {
            byId('buttonConfirmUseAbility')?.remove();
        }
        else if (targets) {
            this.offerPlayers(targets);
        }
        else {
            this.actions.button('buttonConfirmUseAbility', _('Confirm'), () => this.perform());
        }
    }
    offerPlayers(targets) {
        this.selection.forgetCards();
        this.actions.title(_('You must choose a player'));
        this.selection.makePlayers(targets, (playerId) => this.perform(playerId));
        targets.forEach((playerId) => this.actions.button(`buttonSelectPlayer${playerId}`, this.model.player(playerId).name, () => this.selection.clickPlayer(playerId)));
    }
    perform(playerId = null) {
        this.actions.perform('actUseAbility', { cards: this.selection.selected.join(';'), player: playerId });
    }
}
