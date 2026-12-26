import { DiscardCards } from './DiscardCards.js';

export class PreEliminate extends DiscardCards<BangDiscardEliminateArgs> {
    protected readonly confirmId = 'buttonConfirmDiscardEliminate';
    protected readonly action = 'actDiscardEliminate';

    protected confirmLabel(): string {
        return _('Confirm discard order');
    }

    protected cards(): BangCard[] | undefined {
        return this.isActive ? this.args._private : undefined;
    }

    protected override buttons(): void {
        const { actions } = this.context;
        if (this.isActive) {
            actions.button(
                'buttonDefaultDiscardExcess',
                _('Use default order'),
                () => actions.perform('actDefautDiscardExcess'),
                'secondary',
            );
        }
    }
}
