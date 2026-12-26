import { DiscardCards } from './DiscardCards.js';
export class PreEliminate extends DiscardCards {
    constructor() {
        super(...arguments);
        this.confirmId = 'buttonConfirmDiscardEliminate';
        this.action = 'actDiscardEliminate';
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
            actions.button('buttonDefaultDiscardExcess', _('Use default order'), () => actions.perform('actDefautDiscardExcess'), 'secondary');
        }
    }
}
