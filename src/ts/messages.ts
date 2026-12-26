export class Messages {
    constructor(private readonly bga: BangBga) {}

    // The Studio undo changes too much to animate backwards
    async notif_studioReload(): Promise<void> {
        window.location.reload();
    }

    /** Its text is the log line, which only setupPromiseNotifications' onStart gets */
    async notif_showMessage(): Promise<void> {}

    popup(log: string, args: BangNotifArgs['showMessage']): void {
        if (!args.showAsPopup) return;

        const message = log.replace(/\$\{(\w+)}/g, (_match, name: string) => String(args[name] ?? ''));
        this.bga.dialogs.showMessage(message, 'info');
    }
}
