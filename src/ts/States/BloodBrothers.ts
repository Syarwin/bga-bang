import { State } from './State.js';

/** A life point may be given to another player */
export class BloodBrothers extends State<BangBloodBrothersArgs> {
    protected override buttons(): void {
        const players = this.args._private?.players;
        if (!players) return;

        const { actions, model, selection } = this.context;
        players.forEach((playerId) =>
            actions.button(`buttonSelectPlayer${playerId}`, model.player(playerId).name, () => selection.clickPlayer(playerId)),
        );
        actions.button('buttonSkipBloodBrothers', _('Skip'), () => actions.perform('actReactBloodBrothers'));
    }

    protected override enter(): void {
        const players = this.args._private?.players;
        if (!players) return;

        const { actions, selection } = this.context;
        selection.makePlayers(players, (playerId) => actions.perform('actReactBloodBrothers', { playerId }));
    }
}
