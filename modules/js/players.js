import { animDur } from './anim.js';
import { all, byId, destroy, onClick, place, replayClass } from './dom.js';
import { seatNumbers } from './seats.js';
import { truncate } from './symbols.js';
import { tplCopiedCharacter, tplPlayer, tplPlayerNoCharacter } from './tpls.js';
export class Players {
    constructor(bga, model, selection, tooltips, cards, hand, panels, settings) {
        this.bga = bga;
        this.model = model;
        this.selection = selection;
        this.tooltips = tooltips;
        this.cards = cards;
        this.hand = hand;
        this.panels = panels;
        this.settings = settings;
        this.created = false;
    }
    create() {
        const seats = this.seats();
        this.model.players().forEach((player) => {
            this.createBoard(player, seats[player.id] ?? player.no);
            player.inPlay.forEach((card) => this.cards.add(card, `player-inplay-${player.id}`));
            if (player.character)
                this.setupCharacter(player);
            const isViewer = player.id === this.model.playerId;
            if (isViewer) {
                this.hand.create(player, this.cards);
                this.settings.checkPreferences(player.preferences);
            }
            if (isViewer || this.model.isSpectator)
                this.markOwnDistance(player.id);
        });
        this.update();
        this.updateDistances();
        this.created = true;
    }
    seats() {
        return seatNumbers(this.model.players(), this.model.playerId, this.settings.isViewerAtBottom);
    }
    createBoard(player, seat) {
        const view = {
            player,
            seat,
            shortName: truncate(player.name, 11),
            character: player.character ? _(player.character) : '',
        };
        place(player.character ? tplPlayer(view) : tplPlayerNoCharacter(view), 'board');
    }
    setupCharacter(player) {
        const id = `player-character-${player.id}`;
        onClick(byId(id), () => this.selection.clickPlayer(player.id));
        this.tooltips.character(id, { ...player, character: _(player.character) });
        this.panels.addCharacterData(player);
    }
    showCopiedCharacter(player) {
        const { copiedCharacterId } = player;
        const id = `player-character-${player.id}`;
        if (copiedCharacterId === undefined || !byId(id))
            return;
        destroy(`copied-character-${player.id}`);
        const copied = copiedCharacterId === null ? [] : this.model.players().filter(({ characterId }) => characterId === copiedCharacterId);
        copied.forEach(() => place(tplCopiedCharacter(player.id, copiedCharacterId), id));
        this.tooltips.character(id, ...[player, ...copied].map((shown) => ({ ...shown, character: _(shown.character) })));
    }
    markOwnDistance(playerId) {
        byId(`player-distance-${playerId}`).classList.add('current');
    }
    update() {
        const seats = this.seats();
        this.model.players().forEach((player) => {
            this.panels.showRole(player.id, player.role);
            const board = byId(`bang-player-${player.id}`);
            if (player.eliminated || player.unconscious) {
                board?.classList.add('eliminated');
                this.panels.markEliminated(player.id);
            }
            if (player.eliminated) {
                board?.remove();
                if (player.id === this.model.playerId)
                    this.hand.destroy();
            }
            else {
                board?.setAttribute('data-no', String(seats[player.id]));
                this.showCopiedCharacter(player);
            }
        });
        byId('board').setAttribute('data-players', String(Object.keys(seats).length));
    }
    updateSeats() {
        if (this.created)
            this.update();
    }
    updateDistances() {
        if (this.model.isSpectator)
            return;
        const distances = this.model.gamedatas.distances[this.model.playerId];
        if (!distances) {
            all('.player-distance').forEach((element) => element.classList.add('current'));
            return;
        }
        Object.entries(distances).forEach(([playerId, distance]) => {
            const element = byId(`player-distance-${playerId}`);
            if (element)
                element.innerHTML = String(distance);
        });
    }
    updateStatus() {
        const { type, name, active_player: activePlayer, multiactive } = this.bga.gameui.gamedatas.gamestate;
        all('.bang-player').forEach((element) => element.classList.add('inactive'));
        let active = type === 'activeplayer' ? [activePlayer] : [];
        if (type === 'multipleactiveplayer')
            active = multiactive ?? [];
        active.forEach((playerId) => byId(`bang-player-${playerId}`)?.classList.remove('inactive', 'eliminated'));
        if (name === 'playCard')
            this.markTurn(Number(activePlayer));
    }
    markTurn(playerId) {
        if (!playerId)
            return;
        all('div.bang-player-container').forEach((element) => {
            element.classList.add('turn-framed');
            element.classList.remove('turn-current');
        });
        const container = document.querySelector(`#bang-player-${playerId} .bang-player-container`);
        container?.style.setProperty('--turn-color', `#${this.model.player(playerId).color}`);
        container?.classList.add('turn-current');
    }
    setHandCount(playerId, count) {
        byId(`player-character-${playerId}`)?.setAttribute('data-hand', String(count));
        byId(`bang-player-board-${playerId}`)?.setAttribute('data-hand', String(count));
        this.model.player(playerId).handCount = count;
    }
    async wait(ms) {
        await this.bga.gameui.wait(animDur(ms));
    }
    async notif_updateHP({ player_id: playerId, hp }) {
        const character = byId(`player-character-${playerId}`);
        const before = Number(character.getAttribute('data-bullets'));
        document.querySelectorAll(`#bang-player-${playerId} .bullet`).forEach((bullet, i) => {
            if ((before <= i && i < hp) || (hp <= i && i < before))
                replayClass(bullet, 'pulse');
        });
        this.model.player(playerId).hp = hp;
        character.setAttribute('data-bullets', String(hp));
        byId(`bang-player-board-${playerId}`)?.setAttribute('data-bullets', String(hp));
        await this.wait(200);
    }
    async notif_updateHand(args) {
        if (args.ignore?.includes(this.model.playerId))
            return;
        this.setHandCount(args.player_id, args.total);
        await this.wait(200);
    }
    async notif_playerEliminated(args) {
        byId(`bang-player-${args.who_quits}`)?.classList.add('eliminated');
        await this.wait(1000);
    }
    async notif_playerUnconscious(args) {
        byId(`bang-player-${args.player_id}`)?.classList.add('eliminated');
        this.panels.markEliminated(args.player_id);
        await this.wait(1000);
    }
    async notif_updatePlayers(args) {
        this.model.gamedatas.players = args.players;
        this.update();
        await this.wait(100);
    }
    async notif_updateDistances(args) {
        this.model.gamedatas.distances = args.distances;
        this.updateDistances();
        await this.wait(100);
    }
    async notif_updatePlayersRoles(args) {
        Object.values(args.players).forEach((player) => this.panels.showRole(player.id, player.role));
        await this.wait(1);
    }
    async notif_characterCopied({ player_id: playerId, copiedCharacterId }) {
        const player = this.model.player(playerId);
        player.copiedCharacterId = copiedCharacterId;
        this.showCopiedCharacter(player);
        await this.wait(copiedCharacterId === null ? 1 : 500);
    }
    async notif_characterChosen(args) {
        const player = { ...this.model.player(args.player_id), ...args.character };
        this.model.gamedatas.players[args.player_id] = player;
        destroy(`bang-player-${player.id}`);
        this.createBoard(player, this.seats()[player.id] ?? player.no);
        this.updateStatus();
        this.setupCharacter(player);
        if (player.id === this.model.playerId || this.model.isSpectator)
            this.markOwnDistance(player.id);
        await this.wait(1);
    }
}
