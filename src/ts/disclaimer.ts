import type { Actions } from './actions.js';
import { byId } from './dom.js';
import type { DialogManager } from './popup.js';
import { tplDisclaimer } from './tpls.js';

/** To be agreed to by the players of a table where the eliminated may come back */
export function showGhostTownDisclaimer(bga: BangBga, actions: Actions, dialogs: DialogManager): void {
    const text = [
        {
            text: _(
                'Please be aware that you are starting a game with a Ghost Town and/or a Dead Man card. These are special event cards making some or all eliminated players return to the game after elimination.',
            ),
            header: false,
        },
        { text: _('What Ghost Town/Dead Man cards mean to you?'), header: true },
        {
            text: _(
                'Until one or both events are played some players won\'t be fully eliminated from the game even if they are out of life points. You might be forced to stay at the table until Ghost Town/Dead Man effects are played. If you decide to leave the game before that - you will be penalised. If you do not agree with this - please propose to end this game now.',
            ),
            header: false,
        },
        { text: _('Hope you will have a great time!'), header: false },
    ];
    const content = tplDisclaimer(text, _('I agree to play with the Ghost Town and/or Dead Man card'));

    bga.dialogs.generic(_('Welcome to BANG!'), content, {
        id: 'bang-information-dialog',
        hideCloseIcon: true,
        // The manager only has to close it, and keeps the others waiting meanwhile
        beforeShow: (dialog) => dialogs.add('ghostTown', 10, { show: () => {}, destroy: () => dialog.destroy() }),
    });
    byId('i_agree_button')!.addEventListener('click', (event) => {
        event.preventDefault();
        actions.send('actAgreedToDisclaimer');
        dialogs.remove('ghostTown');
    });
}
