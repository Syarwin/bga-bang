import { State } from './State.js';
export class BloodBrothers extends State {
    buttons() {
        const players = this.args._private?.players;
        if (!players)
            return;
        const { actions, model, selection } = this.context;
        players.forEach((playerId) => actions.button(`buttonSelectPlayer${playerId}`, model.player(playerId).name, () => selection.clickPlayer(playerId)));
        actions.button('buttonSkipBloodBrothers', _('Skip'), () => actions.perform('actReactBloodBrothers'));
    }
    enter() {
        const players = this.args._private?.players;
        if (!players)
            return;
        const { actions, selection } = this.context;
        selection.makePlayers(players, (playerId) => actions.perform('actReactBloodBrothers', { playerId }));
    }
}
