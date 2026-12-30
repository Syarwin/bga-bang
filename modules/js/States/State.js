import { CARD_BARREL } from '../constants.js';
import { byId } from '../dom.js';
import { unreleased } from '../unreleased.js';
export class State {
    constructor(context) {
        this.context = context;
        this.isActive = false;
    }
    onEnteringState(args, isActive) {
        this.args = args;
        this.isActive = isActive;
        this.redraw();
        this.enter();
    }
    onLeavingState() {
        this.reset();
    }
    onPlayerActivationChange(args, isActive) {
        this.args = args;
        this.isActive = isActive;
        this.redraw();
    }
    enter() { }
    buttons() { }
    useButtons(cards, onClick) {
        cards.forEach((card) => {
            const element = byId(`bang-card-${card.id}`);
            if (element && element.parentElement.id !== 'hand-cards') {
                const label = this.useLabel(Number(element.dataset['type']));
                this.context.actions.button(`buttonUse${card.id}`, label, () => onClick({ ...card, uid: String(card.id) }));
            }
        });
    }
    useLabel(cardType) {
        if (cardType === CARD_BARREL)
            return _('Use barrel');
        return unreleased('Use ${card_name}').replace('${card_name}', this.context.model.cardName(cardType));
    }
    reset() {
        this.context.selection.clear();
    }
    redraw() {
        this.context.actions.removeButtons();
        this.buttons();
    }
    restart() {
        this.reset();
        this.context.actions.resetTitle();
        this.redraw();
        this.enter();
    }
}
