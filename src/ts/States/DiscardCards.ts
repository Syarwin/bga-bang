import type { SelectableCard, UnselectableScope } from '../selection.js';
import { State } from './State.js';

/** Picking `amount` of one's cards to discard, in the order they are clicked */
export abstract class DiscardCards<A extends { amount: number }> extends State<A> {
    protected abstract readonly confirmId: string;
    protected abstract readonly action: string;
    protected readonly scope: UnselectableScope = 'all';

    protected abstract confirmLabel(): string;

    protected abstract cards(): SelectableCard[] | undefined;

    protected override enter(): void {
        const cards = this.cards();
        if (!cards) return;

        const { selection } = this.context;
        selection.selected = [];
        selection.amount = this.args.amount;
        selection.makeCards(cards, (card) => this.onCard(card), this.scope);
    }

    private onCard(card: SelectableCard): void {
        const { actions, selection } = this.context;
        if (!selection.toggle(card)) return;

        if (selection.isIncomplete) {
            this.redraw();
        } else {
            actions.button(this.confirmId, this.confirmLabel(), () => this.send());
        }
    }

    protected send(): void {
        const { actions, selection } = this.context;
        actions.perform(this.action, { cards: selection.selected.join(';') });
    }
}
