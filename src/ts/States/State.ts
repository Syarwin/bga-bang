import { CARD_BARREL } from '../constants.js';
import { byId, waitForDisappearance } from '../dom.js';
import type { SelectableCard } from '../selection.js';
import { unreleased } from '../unreleased.js';

/** A state with buttons and selections that can be drawn again while it lasts */
export abstract class State<A> implements StateClass<A> {
    /** Also filled in by the framework */
    args!: A;
    protected isActive = false;
    /** Changes on entering and on leaving */
    private visit = 0;

    constructor(protected readonly context: BangContext) {}

    onEnteringState(args: A, isActive: boolean): void {
        this.args = args;
        this.isActive = isActive;
        this.redraw();
        this.enter();
    }

    onLeavingState(): void {
        this.reset();
    }

    onPlayerActivationChange(args: A, isActive: boolean): void {
        this.args = args;
        this.isActive = isActive;
        this.redraw();
    }

    /** What the state does once, after its buttons are there */
    protected enter(): void {}

    protected buttons(): void {}

    /** Cards in play have their own buttons */
    protected useButtons<T extends SelectableCard>(cards: T[], onClick: (card: T) => void): void {
        cards.forEach((card) => {
            const element = byId(`bang-card-${card.id}`);
            if (element && element.parentElement!.id !== 'hand-cards') {
                const label = this.useLabel(Number(element.dataset['type']));
                this.context.actions.button(`buttonUse${card.id}`, label, () => onClick({ ...card, uid: String(card.id) }));
            }
        });
    }

    private useLabel(cardType: number): string {
        if (cardType === CARD_BARREL) return _('Use barrel');
        return unreleased('Use ${card_name}').replace('${card_name}', this.context.model.cardName(cardType));
    }

    /** Unless the state is left before that: its buttons can be clicked while cards still fly */
    protected whenCardsLanded(action: () => void): void {
        const visit = ++this.visit;
        waitForDisappearance('.slide').then(() => {
            if (this.visit === visit) action();
        });
    }

    protected reset(): void {
        this.visit++;
        this.context.selection.clear();
    }

    protected redraw(): void {
        this.context.actions.removeButtons();
        this.buttons();
    }

    /** As if the state had just been entered */
    protected restart(): void {
        this.reset();
        this.context.actions.resetTitle();
        this.redraw();
        this.enter();
    }
}
