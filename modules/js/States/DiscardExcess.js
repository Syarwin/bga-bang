import { DiscardCards } from './DiscardCards.js';
export class DiscardExcess extends DiscardCards {
    constructor() {
        super(...arguments);
        this.confirmId = 'buttonConfirmDiscardExcess';
        this.action = 'actDiscardExcess';
        this.scope = 'own';
    }
    confirmLabel() {
        return _('Confirm discard');
    }
    cards() {
        return this.isActive ? this.args._private : undefined;
    }
    buttons() {
        const { actions } = this.context;
        if (this.isActive) {
            actions.button('buttonCancelEnd', _('Cancel'), () => actions.perform('actCancelEndTurn'), 'secondary');
        }
    }
}
