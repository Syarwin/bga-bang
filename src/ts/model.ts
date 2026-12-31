import { cardTypes, cardView, type CardTypes } from './cardData.js';

/** gamedatas, and who is looking at it */
export class Model {
    private readonly types: CardTypes;

    constructor(
        private readonly bga: BangBga,
        public readonly gamedatas: BangGamedatas,
    ) {
        this.types = cardTypes(gamedatas.cards);
    }

    get playerId(): number {
        return this.bga.players.getCurrentPlayerId();
    }

    get isSpectator(): boolean {
        return this.bga.players.isCurrentPlayerSpectator();
    }

    get isActive(): boolean {
        return this.bga.players.isCurrentPlayerActive();
    }

    /** Spectators and replays */
    get isReadOnly(): boolean {
        return this.isSpectator || typeof g_replayFrom !== 'undefined' || g_archive_mode;
    }

    player(id: number): BangPlayer {
        return this.gamedatas.players[id]!;
    }

    players(): BangPlayer[] {
        return Object.values(this.gamedatas.players);
    }

    /** Whose ability Vera Custer has */
    copiedBy(player: BangPlayer): BangPlayer | undefined {
        const { copiedCharacterId: copiedId } = player;
        return copiedId == null ? undefined : this.players().find(({ characterId }) => characterId === copiedId);
    }

    cardName(type: number): string {
        const printed = Object.values(this.gamedatas.cards).find((card) => card.type === type);
        return printed ? _(printed.name) : '';
    }

    view(card: BangCard & { flipped?: boolean; enforceTooltip?: boolean }): BangCardView {
        return cardView(this.types, card, this.gamedatas.eventActive?.colorOverride || '');
    }
}
