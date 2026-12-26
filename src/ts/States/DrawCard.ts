import { State } from './State.js';

/** Where the first card of the turn comes from */
export class DrawCard extends State<BangDrawCardArgs> {
    protected override buttons(): void {
        if (!this.isActive) return;

        const { actions, model, selection } = this.context;
        const players: number[] = [];
        this.args._private!.options.forEach((option) => {
            if (option === 'deck') {
                actions.button('buttonSelectDeck', _('Deck'), () => this.draw('deck'));
            } else if (option === 'discard') {
                actions.button('buttonSelectDiscard', _('Discard'), () => this.draw('discard'));
            } else {
                players.push(Number(option));
            }
        });
        players.forEach((playerId) =>
            actions.button(`buttonSelectPlayer${playerId}`, model.player(playerId).name, () => selection.clickPlayer(playerId)),
        );
    }

    protected override enter(): void {
        if (!this.isActive) return;

        const { selection } = this.context;
        const players: number[] = [];
        this.args._private!.options.forEach((option) => {
            if (option === 'deck') {
                selection.makeDeck(() => this.draw('deck'));
            } else if (option === 'discard') {
                selection.makeDiscard(() => this.draw('discard'));
            } else {
                players.push(Number(option));
            }
        });
        selection.makePlayers(players, (playerId) => this.draw(playerId));
    }

    private draw(selected: string | number): void {
        this.context.actions.perform('actDraw', { selected });
    }
}
