import { CLIENT_VERSION } from './constants.js';
import { byId } from './dom.js';

export class Actions {
    constructor(private readonly bga: BangBga) {}

    /** false when the framework refused to send it; `onError` runs when the server did */
    perform(action: string, args: Record<string, unknown> = {}, onError?: () => void): boolean {
        const data = Object.fromEntries(Object.entries(args).filter(([, value]) => value !== null));
        const request = this.bga.actions.performAction(action, { ...data, clientVersion: CLIENT_VERSION });
        request?.catch(() => onError?.());
        return request !== undefined;
    }

    /** For what any player may send at any time, without locking the interface */
    send(action: string, args: Record<string, unknown> = {}): void {
        const data = { ...args, clientVersion: CLIENT_VERSION };
        this.bga.actions.performAction(action, data, { lock: false, checkAction: false })?.catch(() => {});
    }

    /** A status bar button, unless one with this id is there */
    button(id: string, label: string, callback: () => void, color: BangButtonColor = 'primary'): void {
        if (!byId(id)) this.bga.statusBar.addActionButton(label, callback, { id, color });
    }

    buttonIn(destination: HTMLElement, id: string, label: string, callback: () => void): void {
        this.bga.statusBar.addActionButton(label, callback, { id, destination });
    }

    removeButtons(): void {
        this.bga.statusBar.removeActionButtons();
    }

    title(title: string, args: object = this.bga.gameui.gamedatas.gamestate.args ?? {}): void {
        this.bga.statusBar.setTitle(title, args);
    }

    /** Back to the description of the state */
    resetTitle(): void {
        const { description, descriptionmyturn } = this.bga.gameui.gamedatas.gamestate;
        const title = this.bga.players.isCurrentPlayerActive() ? descriptionmyturn : description;
        if (title) this.title(_(title));
    }

    async confirm(text: string, callback: () => void): Promise<void> {
        if (await this.bga.dialogs.confirmation(text)) callback();
    }
}
