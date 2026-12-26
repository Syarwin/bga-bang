/** A state with buttons and selections that can be drawn again while it lasts */
export abstract class State<A> implements StateClass<A> {
    /** Also filled in by the framework */
    args!: A;
    protected isActive = false;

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

    protected reset(): void {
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
