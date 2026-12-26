import { DiscardCards } from './DiscardCards.js';
export class ChooseAndDiscardBlueCard extends DiscardCards {
    constructor() {
        super(...arguments);
        this.confirmId = 'buttonConfirmDiscardBlue';
        this.action = 'actDiscardBlue';
    }
    confirmLabel() {
        return _('Confirm discard');
    }
    cards() {
        return this.args._private?.cards;
    }
    send() {
        const { actions, selection } = this.context;
        actions.perform(this.action, { card: selection.selected[0] });
    }
}
