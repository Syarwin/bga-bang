import { DiscardCards } from './DiscardCards.js';

export class DiscardExcess extends DiscardCards<BangDiscardExcessArgs> {
    protected readonly confirmId = 'buttonConfirmDiscardExcess';
    protected readonly action = 'actDiscardExcess';
    protected override readonly scope = 'own';

    protected confirmLabel(): string {
        return _('Confirm discard');
    }

    protected cards(): BangCard[] | undefined {
        return this.isActive ? this.args._private : undefined;
    }

    protected override buttons(): void {
        const { actions } = this.context;
        if (this.isActive) {
            actions.button('buttonCancelEnd', _('Cancel'), () => actions.perform('actCancelEndTurn'), 'secondary');
        }
    }
}
