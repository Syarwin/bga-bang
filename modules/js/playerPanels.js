import { byId, place } from './dom.js';
import { getRole } from './roles.js';
import { tplPlayerBoardData, tplPlayerRole } from './tpls.js';
export class PlayerPanels {
    constructor(bga, tooltips) {
        this.bga = bga;
        this.tooltips = tooltips;
    }
    addCharacterData(player) {
        place(tplPlayerBoardData(player), this.bga.playerPanels.getElement(player.id));
    }
    showRole(playerId, role) {
        const info = getRole(role);
        if (!info || byId(`player-role-${playerId}`))
            return;
        place(tplPlayerRole(playerId, info.role), this.bga.playerPanels.getElement(playerId));
        this.tooltips.text(`player-role-${playerId}`, info.name);
    }
    markEliminated(playerId) {
        this.bga.playerPanels.getElement(playerId).closest('.player-board').classList.add('eliminated');
    }
}
