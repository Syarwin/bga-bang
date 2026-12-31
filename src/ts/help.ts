import { byId, place } from './dom.js';
import type { Model } from './model.js';
import { type DialogManager, Modal } from './popup.js';
import { getRole } from './roles.js';
import { formatPowers } from './symbols.js';
import { tplHelpDialog, tplHelpDialogCharacter, tplHelpDialogCopiedCharacter, tplHelpDialogRole } from './tpls.js';

/** The roles in the order they come into play as players are added */
const ROLES_BY_SEAT = [0, 2, 2, 3, 1, 2, 1];

export function showPlayersHelp(model: Model, dialogs: DialogManager): void {
    const modal = new Modal('playersHelp', {
        title: _('Players information'),
        content: tplHelpDialog(),
        openFrom: 'help-icon',
        onClose: () => dialogs.remove('playersHelp'),
        alignTop: true,
    });
    dialogs.add('playersHelp', 20, modal);

    ROLES_BY_SEAT.slice(0, model.players().length).forEach((roleId) => {
        const count = byId(`dialog-role-count-${roleId}`);
        if (count) {
            count.innerHTML = String(Number(count.innerHTML) + 1);
        } else {
            place(tplHelpDialogRole(getRole(roleId)!), 'dialog-roles');
        }
    });

    model.players().forEach((player) => {
        if (!player.character) return;
        const copied = model.copiedBy(player);
        const copiedPowers = copied ? tplHelpDialogCopiedCharacter(_(copied.character!), formatPowers(copied.powers)) : '';
        place(tplHelpDialogCharacter(player, _(player.character), formatPowers(player.powers), copiedPowers), 'dialog-players');
    });
}
