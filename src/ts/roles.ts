import { DEPUTY, OUTLAW, RENEGADE, SHERIFF } from './constants.js';

/** null for a hidden role */
export function getRole(role: number | null): BangRole | null {
    switch (role) {
        case SHERIFF:
            return { role, name: _('Sheriff'), text: _('Kill all the Outlaws and the Renegade!') };
        case DEPUTY:
            return { role, name: _('Vice'), text: _('Protect the Sheriff! Kill all the Outlaws and the Renegade!') };
        case OUTLAW:
            return { role, name: _('Outlaw'), text: _('Kill the Sheriff!') };
        case RENEGADE:
            return { role, name: _('Renegade'), text: _('Be the last one in play!') };
        default:
            return null;
    }
}
