import { byId, place } from './dom.js';
import { getRole } from './roles.js';
import type { Tooltips } from './tooltips.js';
import { tplPlayerBoardData, tplPlayerRole } from './tpls.js';

/** What the game adds to the framework's player panels */
export class PlayerPanels {
    constructor(
        private readonly bga: BangBga,
        private readonly tooltips: Tooltips,
    ) {}

    addCharacterData(player: BangPlayer): void {
        place(tplPlayerBoardData(player), this.bga.playerPanels.getElement(player.id));
    }

    showRole(playerId: number, role: BangPlayer['role']): void {
        const info = getRole(role);
        if (!info || byId(`player-role-${playerId}`)) return;

        place(tplPlayerRole(playerId, info.role), this.bga.playerPanels.getElement(playerId));
        this.tooltips.text(`player-role-${playerId}`, info.name);
    }

    markEliminated(playerId: number): void {
        this.bga.playerPanels.getElement(playerId).closest('.player-board')!.classList.add('eliminated');
    }
}
