export class Messages {
    constructor(bga) {
        this.bga = bga;
    }
    async notif_studioReload() {
        window.location.reload();
    }
    async notif_showMessage() { }
    popup(log, args) {
        if (!args.showAsPopup)
            return;
        const message = log.replace(/\$\{(\w+)}/g, (_match, name) => String(args[name] ?? ''));
        this.bga.dialogs.showMessage(message, 'info');
    }
}
