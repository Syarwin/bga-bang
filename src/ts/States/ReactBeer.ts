import type { SelectableCard } from '../selection.js';
import { State } from './State.js';

export class ReactBeer extends State<BangReactBeerArgs> {
    protected override enter(): void {
        const { selection } = this.context;
        selection.amount = this.args.n;
        const cards = this.args._private?.cards;
        if (cards) selection.makeCards(cards, (card) => this.onCard(card));
        // Again: the buttons depend on the amount
        this.redraw();
    }

    protected override buttons(): void {
        const { _private } = this.args;
        if (!_private) return;

        const { abilities, actions, selection } = this.context;
        if (selection.selected.length > 0) {
            actions.button('buttonConfirmReact', _('Confirm'), () =>
                actions.perform('actReact', { cards: selection.selected.join(';') }),
            );
            return;
        }

        if (_private.character != null) abilities.button(_private.character, () => this.restart());
        actions.button('buttonConfirmPass', _('Pass and die'), () => actions.perform('actPass'), 'alert');
    }

    private onCard(card: SelectableCard): void {
        if (!this.context.selection.toggle(card)) return;

        this.redraw();
    }
}
