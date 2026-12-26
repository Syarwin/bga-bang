import { State } from './State.js';
export class DrawCard extends State {
    buttons() {
        if (!this.isActive)
            return;
        const { actions, model, selection } = this.context;
        const players = [];
        this.args._private.options.forEach((option) => {
            if (option === 'deck') {
                actions.button('buttonSelectDeck', _('Deck'), () => this.draw('deck'));
            }
            else if (option === 'discard') {
                actions.button('buttonSelectDiscard', _('Discard'), () => this.draw('discard'));
            }
            else {
                players.push(Number(option));
            }
        });
        players.forEach((playerId) => actions.button(`buttonSelectPlayer${playerId}`, model.player(playerId).name, () => selection.clickPlayer(playerId)));
    }
    enter() {
        if (!this.isActive)
            return;
        const { selection } = this.context;
        const players = [];
        this.args._private.options.forEach((option) => {
            if (option === 'deck') {
                selection.makeDeck(() => this.draw('deck'));
            }
            else if (option === 'discard') {
                selection.makeDiscard(() => this.draw('discard'));
            }
            else {
                players.push(Number(option));
            }
        });
        selection.makePlayers(players, (playerId) => this.draw(playerId));
    }
    draw(selected) {
        this.context.actions.perform('actDraw', { selected });
    }
}
