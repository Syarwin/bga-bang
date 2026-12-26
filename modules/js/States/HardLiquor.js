import { State } from './State.js';
export class HardLiquor extends State {
    buttons() {
        if (!this.isActive)
            return;
        const { actions } = this.context;
        const [skip, draw] = this.args.options;
        actions.button('buttonHardLiquorGainHP', _(skip), () => actions.perform('actHardLiquorGainHP'));
        actions.button('buttonDeclineHardLiquor', _(draw), () => actions.perform('actDeclineHardLiquor'));
    }
}
