import { State } from './State.js';
export class DiscardCards extends State {
    constructor() {
        super(...arguments);
        this.scope = 'all';
    }
    enter() {
        const cards = this.cards();
        if (!cards)
            return;
        const { selection } = this.context;
        selection.selected = [];
        selection.amount = this.args.amount;
        selection.makeCards(cards, (card) => this.onCard(card), this.scope);
    }
    onCard(card) {
        const { actions, selection } = this.context;
        if (!selection.toggle(card))
            return;
        if (selection.isIncomplete) {
            this.redraw();
        }
        else {
            actions.button(this.confirmId, this.confirmLabel(), () => this.send());
        }
    }
    send() {
        const { actions, selection } = this.context;
        actions.perform(this.action, { cards: selection.selected.join(';') });
    }
}
