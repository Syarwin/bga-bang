import { State } from './State.js';

export class HardLiquor extends State<BangTwoOptionsArgs> {
    protected override buttons(): void {
        if (!this.isActive) return;

        const { actions } = this.context;
        const [skip, draw] = this.args.options as [string, string];
        actions.button('buttonHardLiquorGainHP', _(skip), () => actions.perform('actHardLiquorGainHP'));
        actions.button('buttonDeclineHardLiquor', _(draw), () => actions.perform('actDeclineHardLiquor'));
    }
}
