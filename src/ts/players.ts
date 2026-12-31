import { animDur } from './anim.js';
import type { Cards } from './cards.js';
import { all, byId, destroy, onClick, place, replayClass } from './dom.js';
import type { Hand } from './hand.js';
import type { Model } from './model.js';
import type { PlayerPanels } from './playerPanels.js';
import { seatNumbers } from './seats.js';
import type { Selection } from './selection.js';
import type { Settings } from './settings.js';
import { truncate } from './symbols.js';
import type { Tooltips } from './tooltips.js';
import { tplCopiedCharacter, tplPlayer, tplPlayerNoCharacter } from './tpls.js';

/** The players' places around the table */
export class Players {
    private created = false;

    constructor(
        private readonly bga: BangBga,
        private readonly model: Model,
        private readonly selection: Selection,
        private readonly tooltips: Tooltips,
        private readonly cards: Cards,
        private readonly hand: Hand,
        private readonly panels: PlayerPanels,
        private readonly settings: Settings,
    ) {}

    create(): void {
        const seats = this.seats();
        this.model.players().forEach((player) => {
            this.createBoard(player, seats[player.id] ?? player.no);
            player.inPlay.forEach((card) => this.cards.add(card, `player-inplay-${player.id}`));
            if (player.character) this.setupCharacter(player);

            const isViewer = player.id === this.model.playerId;
            if (isViewer) {
                this.hand.create(player, this.cards);
                this.settings.checkPreferences(player.preferences);
            }
            if (isViewer || this.model.isSpectator) this.markOwnDistance(player.id);
        });
        this.update();
        this.updateDistances();
        this.created = true;
    }

    private seats(): BangIdMap<number> {
        return seatNumbers(this.model.players(), this.model.playerId, this.settings.isViewerAtBottom);
    }

    private createBoard(player: BangPlayer, seat: number): void {
        const view = {
            player,
            seat,
            shortName: truncate(player.name, 11),
            character: player.character ? _(player.character) : '',
        };
        place(player.character ? tplPlayer(view) : tplPlayerNoCharacter(view), 'board');
    }

    private setupCharacter(player: BangPlayer): void {
        const id = `player-character-${player.id}`;
        onClick(byId(id)!, () => this.selection.clickPlayer(player.id));
        this.tooltips.character(id, { ...player, character: _(player.character!) });
        this.panels.addCharacterData(player);
    }

    private showCopiedCharacter(player: BangPlayer): void {
        const { copiedCharacterId } = player;
        const id = `player-character-${player.id}`;
        if (copiedCharacterId === undefined || !byId(id)) return;

        destroy(`copied-character-${player.id}`);
        const copied = copiedCharacterId === null ? [] : this.model.players().filter(({ characterId }) => characterId === copiedCharacterId);
        copied.forEach(() => place(tplCopiedCharacter(player.id, copiedCharacterId!), id));
        this.tooltips.character(id, ...[player, ...copied].map((shown) => ({ ...shown, character: _(shown.character!) })));
    }

    private markOwnDistance(playerId: number): void {
        byId(`player-distance-${playerId}`)!.classList.add('current');
    }

    /** Roles, eliminations and seats */
    update(): void {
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
                if (player.id === this.model.playerId) this.hand.destroy();
            } else {
                board?.setAttribute('data-no', String(seats[player.id]));
                this.showCopiedCharacter(player);
            }
        });
        byId('board')!.setAttribute('data-players', String(Object.keys(seats).length));
    }

    /** The viewer's side of the table has changed */
    updateSeats(): void {
        if (this.created) this.update();
    }

    private updateDistances(): void {
        if (this.model.isSpectator) return;

        const distances = this.model.gamedatas.distances[this.model.playerId];
        if (!distances) {
            all('.player-distance').forEach((element) => element.classList.add('current'));
            return;
        }
        Object.entries(distances).forEach(([playerId, distance]) => {
            const element = byId(`player-distance-${playerId}`);
            if (element) element.innerHTML = String(distance);
        });
    }

    /** Greys out whoever is not to act, and frames whose turn it is */
    updateStatus(): void {
        const { type, name, active_player: activePlayer, multiactive } = this.bga.gameui.gamedatas.gamestate;
        all('.bang-player').forEach((element) => element.classList.add('inactive'));
        let active: (number | string)[] = type === 'activeplayer' ? [activePlayer!] : [];
        if (type === 'multipleactiveplayer') active = multiactive ?? [];
        active.forEach((playerId) => byId(`bang-player-${playerId}`)?.classList.remove('inactive', 'eliminated'));
        if (name === 'playCard') this.markTurn(Number(activePlayer));
    }

    markTurn(playerId: number): void {
        if (!playerId) return;

        all('div.bang-player-container').forEach((element) => {
            element.classList.add('turn-framed');
            element.classList.remove('turn-current');
        });
        const container = document.querySelector<HTMLElement>(`#bang-player-${playerId} .bang-player-container`);
        container?.style.setProperty('--turn-color', `#${this.model.player(playerId).color}`);
        container?.classList.add('turn-current');
    }

    private setHandCount(playerId: number, count: number): void {
        byId(`player-character-${playerId}`)?.setAttribute('data-hand', String(count));
        byId(`bang-player-board-${playerId}`)?.setAttribute('data-hand', String(count));
        this.model.player(playerId).handCount = count;
    }

    private async wait(ms: number): Promise<void> {
        await this.bga.gameui.wait(animDur(ms));
    }

    async notif_updateHP({ player_id: playerId, hp }: BangNotifArgs['updateHP']): Promise<void> {
        const character = byId(`player-character-${playerId}`)!;
        const before = Number(character.getAttribute('data-bullets'));
        document.querySelectorAll<HTMLElement>(`#bang-player-${playerId} .bullet`).forEach((bullet, i) => {
            if ((before <= i && i < hp) || (hp <= i && i < before)) replayClass(bullet, 'pulse');
        });
        this.model.player(playerId).hp = hp;
        character.setAttribute('data-bullets', String(hp));
        byId(`bang-player-board-${playerId}`)?.setAttribute('data-bullets', String(hp));
        await this.wait(200);
    }

    async notif_updateHand(args: BangNotifArgs['updateHand']): Promise<void> {
        if (args.ignore?.includes(this.model.playerId)) return;

        this.setHandCount(args.player_id, args.total);
        await this.wait(200);
    }

    async notif_playerEliminated(args: BangNotifArgs['playerEliminated']): Promise<void> {
        byId(`bang-player-${args.who_quits}`)?.classList.add('eliminated');
        await this.wait(1000);
    }

    async notif_playerUnconscious(args: BangNotifArgs['playerUnconscious']): Promise<void> {
        byId(`bang-player-${args.player_id}`)?.classList.add('eliminated');
        this.panels.markEliminated(args.player_id);
        await this.wait(1000);
    }

    async notif_updatePlayers(args: BangNotifArgs['updatePlayers']): Promise<void> {
        this.model.gamedatas.players = args.players;
        this.update();
        await this.wait(100);
    }

    async notif_updateDistances(args: BangNotifArgs['updateDistances']): Promise<void> {
        this.model.gamedatas.distances = args.distances;
        this.updateDistances();
        await this.wait(100);
    }

    async notif_updatePlayersRoles(args: BangNotifArgs['updatePlayersRoles']): Promise<void> {
        Object.values(args.players).forEach((player) => this.panels.showRole(player.id, player.role));
        await this.wait(1);
    }

    async notif_characterCopied({ player_id: playerId, copiedCharacterId }: BangNotifArgs['characterCopied']): Promise<void> {
        const player = this.model.player(playerId);
        player.copiedCharacterId = copiedCharacterId;
        this.showCopiedCharacter(player);
        await this.wait(copiedCharacterId === null ? 1 : 500);
    }

    async notif_characterChosen(args: BangNotifArgs['characterChosen']): Promise<void> {
        const player = { ...this.model.player(args.player_id), ...args.character };
        this.model.gamedatas.players[args.player_id] = player;
        destroy(`bang-player-${player.id}`);
        this.createBoard(player, this.seats()[player.id] ?? player.no);
        this.updateStatus();
        this.setupCharacter(player);
        if (player.id === this.model.playerId || this.model.isSpectator) this.markOwnDistance(player.id);
        await this.wait(1);
    }
}
