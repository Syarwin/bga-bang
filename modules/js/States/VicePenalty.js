import { DiscardCards } from './DiscardCards.js';
export class VicePenalty extends DiscardCards {
    constructor() {
        super(...arguments);
        this.confirmId = 'buttonConfirmDiscardVicePenalty';
        this.action = 'actDiscardVicePenalty';
    }
    confirmLabel() {
        return _('Confirm discard order');
    }
    cards() {
        return this.isActive ? this.args._private : undefined;
    }
    buttons() {
        const { actions } = this.context;
        if (this.isActive) {
            actions.button('buttonDefaultDiscardVicePenalty', _('Use default order'), () => actions.perform('actDefautDiscardVicePenalty'), 'secondary');
        }
    }
}
