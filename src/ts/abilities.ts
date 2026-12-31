import type { Actions } from './actions.js';
import { CHUCK_WENGAM, DOC_HOLYDAY, JOSE_DELGADO, SID_KETCHUM } from './constants.js';
import { all, byId } from './dom.js';
import type { Model } from './model.js';
import type { Selection } from './selection.js';
import { unreleased } from './unreleased.js';

export class Abilities {
    constructor(
        private readonly actions: Actions,
        private readonly selection: Selection,
        private readonly model: Model,
    ) {}

    button(character: number, onCancel: () => void, options?: BangAbilityOptions): void {
        this.actions.button('buttonUseAbility', this.label(character), () => this.use(character, onCancel, options));
    }

    private label(character: number): string {
        const labels: Record<number, string> = {
            [JOSE_DELGADO]: unreleased('Discard a blue card'),
            [CHUCK_WENGAM]: unreleased('Lose a life point, draw 2 cards'),
            [DOC_HOLYDAY]: unreleased('Discard 2 cards to shoot'),
        };
        return labels[character] ?? _('Use ability');
    }

    private use(character: number, onCancel: () => void, options?: BangAbilityOptions): void {
        this.selection.selected = [];
        if (character === SID_KETCHUM) {
            const ids = all('#hand .bang-card').map((card) => Number(card.dataset['id']));
            this.offerCards({ card_ids: ids, amount: 2 }, onCancel);
        } else if (options) {
            this.offerCards(options, onCancel);
        } else {
            this.perform();
        }
    }

    private offerCards(options: BangAbilityOptions, onCancel: () => void): void {
        this.selection.amount = options.amount;
        this.selection.makeCards(
            options.card_ids.map((id) => ({ id })),
            (card) => this.toggle(card, options.targets),
        );
        this.actions.title(options.amount === 1 ? unreleased('You must select a blue card') : _('You must select two cards'));
        this.actions.removeButtons();
        this.actions.button('buttonCancelUseAbility', _('Cancel'), onCancel, 'secondary');
    }

    private toggle(card: { id: number }, targets?: number[]): void {
        this.selection.toggle(card);
        if (this.selection.isIncomplete) {
            byId('buttonConfirmUseAbility')?.remove();
        } else if (targets) {
            this.offerPlayers(targets);
        } else {
            this.actions.button('buttonConfirmUseAbility', _('Confirm'), () => this.perform());
        }
    }

    private offerPlayers(targets: number[]): void {
        this.selection.forgetCards();
        this.actions.title(_('You must choose a player'));
        this.selection.makePlayers(targets, (playerId) => this.perform(playerId));
        targets.forEach((playerId) =>
            this.actions.button(`buttonSelectPlayer${playerId}`, this.model.player(playerId).name, () =>
                this.selection.clickPlayer(playerId),
            ),
        );
    }

    private perform(playerId: number | null = null): void {
        this.actions.perform('actUseAbility', { cards: this.selection.selected.join(';'), player: playerId });
    }
}
