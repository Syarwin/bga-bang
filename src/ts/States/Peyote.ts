import { replaceSuits } from '../symbols.js';
import { State } from './State.js';

export class Peyote extends State<BangTwoOptionsArgs> {
    protected override buttons(): void {
        if (!this.isActive) return;

        const { actions } = this.context;
        const [red, black] = this.args.options as [string, string];
        actions.button('buttonPeyoteRed', replaceSuits(_(red)), () => actions.perform('actPeyoteGuess', { isRed: true }));
        actions.button('buttonPeyoteBlack', replaceSuits(_(black)), () =>
            actions.perform('actPeyoteGuess', { isRed: false }),
        );
    }
}
