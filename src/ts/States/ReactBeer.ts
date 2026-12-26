import { SID_KETCHUM } from '../constants.js';
import type { SelectableCard } from '../selection.js';
import { State } from './State.js';

export class ReactBeer extends State<BangReactBeerArgs> {
    /** Once a card has been picked and unpicked, the ability is offered by the character alone */
    private hasPicked = false;

    protected override enter(): void {
        const { selection } = this.context;
        this.hasPicked = false;
        selection.amount = this.args.n;
        const cards = this.args._private?.cards;
        if (cards) selection.makeCards(cards, (card) => this.onCard(card));
        // Again: the buttons depend on the amount
        this.redraw();
    }

    protected override buttons(): void {
        const { _private } = this.args;
        if (!_private) return;

        const { abilities, actions, model, selection } = this.context;
        if (selection.selected.length > 0) {
            actions.button('buttonConfirmReact', _('Confirm'), () =>
                actions.perform('actReact', { cards: selection.selected.join(';') }),
            );
            return;
        }

        let character = _private.character;
        if (this.hasPicked) {
            character = model.player(model.playerId).characterId === SID_KETCHUM ? SID_KETCHUM : null;
        }
        if (character != null) abilities.button(character, () => this.restart());
        actions.button('buttonConfirmPass', _('Pass and die'), () => actions.perform('actPass'), 'alert');
    }

    private onCard(card: SelectableCard): void {
        if (!this.context.selection.toggle(card)) return;

        this.hasPicked = true;
        this.redraw();
    }
}
