import { replaceSuits } from '../symbols.js';
import { State } from './State.js';
export class Peyote extends State {
    buttons() {
        if (!this.isActive)
            return;
        const { actions } = this.context;
        const [red, black] = this.args.options;
        actions.button('buttonPeyoteRed', replaceSuits(_(red)), () => actions.perform('actPeyoteGuess', { isRed: true }));
        actions.button('buttonPeyoteBlack', replaceSuits(_(black)), () => actions.perform('actPeyoteGuess', { isRed: false }));
    }
}
