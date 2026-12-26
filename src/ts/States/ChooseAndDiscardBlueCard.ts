import { DiscardCards } from './DiscardCards.js';

export class ChooseAndDiscardBlueCard extends DiscardCards<BangDiscardBlueCardArgs> {
    protected readonly confirmId = 'buttonConfirmDiscardBlue';
    protected readonly action = 'actDiscardBlue';

    protected confirmLabel(): string {
        return _('Confirm discard');
    }

    protected cards(): BangCard[] | undefined {
        return this.args._private?.cards;
    }

    protected override send(): void {
        const { actions, selection } = this.context;
        actions.perform(this.action, { card: selection.selected[0] });
    }
}
