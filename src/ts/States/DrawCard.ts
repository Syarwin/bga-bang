import { PAT_BRENNAN } from '../constants.js';
import { unreleased } from '../unreleased.js';
import { State } from './State.js';

const CARD_IN_PLAY = /^card(\d+)$/;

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
            } else if (!this.cardInPlay(option)) {
                players.push(Number(option));
            }
        });
        players.forEach((playerId) =>
            actions.button(`buttonSelectPlayer${playerId}`, model.player(playerId).name, () => selection.clickPlayer(playerId)),
        );
    }

    protected override enter(): void {
        if (!this.isActive) {
            this.tellOthers();
            return;
        }

        const { selection } = this.context;
        const players: number[] = [];
        const cards: { id: number }[] = [];
        this.args._private!.options.forEach((option) => {
            const cardId = this.cardInPlay(option);
            if (option === 'deck') {
                selection.makeDeck(() => this.draw('deck'));
            } else if (option === 'discard') {
                selection.makeDiscard(() => this.draw('discard'));
            } else if (cardId) {
                cards.push({ id: cardId });
            } else {
                players.push(Number(option));
            }
        });
        selection.makePlayers(players, (playerId) => this.draw(playerId));
        if (cards.length > 0) {
            this.context.actions.title(unreleased('You must choose: draw your cards or take a card in play'));
            this.whenCardsLanded(() => selection.makeCards(cards, ({ id }) => this.draw(`card${id}`)));
        }
    }

    private tellOthers(): void {
        const { actions, bga, model } = this.context;
        const player = model.player(Number(bga.gameui.gamedatas.gamestate.active_player));
        if ((model.copiedBy(player) ?? player).characterId === PAT_BRENNAN) {
            actions.title(unreleased('${actplayer} must choose: draw cards or take a card in play'));
        }
    }

    private cardInPlay(option: string | number): number | null {
        const match = CARD_IN_PLAY.exec(String(option));
        return match && Number(match[1]);
    }

    private draw(selected: string | number): void {
        this.context.actions.perform('actDraw', { selected });
    }
}
