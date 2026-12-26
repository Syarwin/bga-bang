import { CLIENT_VERSION } from './constants.js';
import { byId } from './dom.js';
export class Actions {
    constructor(bga) {
        this.bga = bga;
    }
    perform(action, args = {}, onError) {
        const data = Object.fromEntries(Object.entries(args).filter(([, value]) => value !== null));
        const request = this.bga.actions.performAction(action, { ...data, clientVersion: CLIENT_VERSION });
        request?.catch(() => onError?.());
        return request !== undefined;
    }
    send(action, args = {}) {
        const data = { ...args, clientVersion: CLIENT_VERSION };
        this.bga.actions.performAction(action, data, { lock: false, checkAction: false })?.catch(() => { });
    }
    button(id, label, callback, color = 'primary') {
        if (!byId(id))
            this.bga.statusBar.addActionButton(label, callback, { id, color });
    }
    buttonIn(destination, id, label, callback) {
        this.bga.statusBar.addActionButton(label, callback, { id, destination });
    }
    removeButtons() {
        this.bga.statusBar.removeActionButtons();
    }
    title(title, args = this.bga.gameui.gamedatas.gamestate.args ?? {}) {
        this.bga.statusBar.setTitle(title, args);
    }
    resetTitle() {
        const { description, descriptionmyturn } = this.bga.gameui.gamedatas.gamestate;
        const title = this.bga.players.isCurrentPlayerActive() ? descriptionmyturn : description;
        if (title)
            this.title(_(title));
    }
    async confirm(text, callback) {
        if (await this.bga.dialogs.confirmation(text))
            callback();
    }
}
