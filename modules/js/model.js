import { cardTypes, cardView } from './cardData.js';
export class Model {
    constructor(bga, gamedatas) {
        this.bga = bga;
        this.gamedatas = gamedatas;
        this.types = cardTypes(gamedatas.cards);
    }
    get playerId() {
        return this.bga.players.getCurrentPlayerId();
    }
    get isSpectator() {
        return this.bga.players.isCurrentPlayerSpectator();
    }
    get isActive() {
        return this.bga.players.isCurrentPlayerActive();
    }
    get isReadOnly() {
        return this.isSpectator || typeof g_replayFrom !== 'undefined' || g_archive_mode;
    }
    player(id) {
        return this.gamedatas.players[id];
    }
    players() {
        return Object.values(this.gamedatas.players);
    }
    copiedBy(player) {
        const { copiedCharacterId: copiedId } = player;
        return copiedId == null ? undefined : this.players().find(({ characterId }) => characterId === copiedId);
    }
    cardName(type) {
        const printed = Object.values(this.gamedatas.cards).find((card) => card.type === type);
        return printed ? _(printed.name) : '';
    }
    view(card) {
        return cardView(this.types, card, this.gamedatas.eventActive?.colorOverride || '');
    }
}
