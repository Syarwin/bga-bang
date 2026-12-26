import type { SelectableCard } from '../selection.js';
import { State } from './State.js';

export class Ranch extends State<BangRanchArgs> {
    protected override enter(): void {
        const { selection } = this.context;
        const cards = this.args._private?.cards;
        if (cards) selection.makeCards(cards, (card) => this.onCard(card));
    }

    protected override buttons(): void {
        const { actions } = this.context;
        if (this.args._private) {
            actions.button('buttonIgnoreRanch', _('Pass'), () => actions.perform('actIgnoreRanch'));
        }
    }

    private onCard(card: SelectableCard): void {
        const { actions, selection } = this.context;
        if (!selection.toggle(card)) return;

        if (selection.isIncomplete) {
            this.redraw();
        } else {
            actions.button('buttonConfirmRanch', _('Discard'), () =>
                actions.perform('actDiscardCardsRanch', { cardIds: selection.selected.join(';') }),
            );
        }
    }
}
