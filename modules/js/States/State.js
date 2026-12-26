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
