import { DiscardCards } from './DiscardCards.js';

export class VicePenalty extends DiscardCards<BangDiscardEliminateArgs> {
    protected readonly confirmId = 'buttonConfirmDiscardVicePenalty';
    protected readonly action = 'actDiscardVicePenalty';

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
                'buttonDefaultDiscardVicePenalty',
                _('Use default order'),
                () => actions.perform('actDefautDiscardVicePenalty'),
                'secondary',
            );
        }
    }
}
