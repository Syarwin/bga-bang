import { byId } from '../dom.js';
import { Modal } from '../popup.js';
import type { SelectableCard } from '../selection.js';
import { tplCardDialog } from '../tpls.js';
import { State } from './State.js';

/** Picking from a pool shown in a popin: General Store, Kit Carlson and the like */
export class SelectCard extends State<BangSelectCardArgs> {
    private pool(): BangCard[] | undefined {
        return this.args.cards?.length ? this.args.cards : this.args._private?.cards;
    }

    protected override enter(): void {
        const { actions } = this.context;
        if (this.args.amountToPick === 1) {
            const title = this.isActive
                ? _('${you} must select a card for the effect of ${src}')
                : _('${actplayer} must select a card for the effect of ${src}');
            actions.title(title, this.args);
        }
        if (this.pool()) this.showDialog();
    }

    protected override buttons(): void {
        if (this.pool()) this.context.actions.button('buttonShowCards', _('Show cards'), () => this.showDialog());
    }

    private showDialog(): void {
        const { cards, dialogs, selection } = this.context;
        const modal = new Modal('selectCard', {
            title: _('Pool of cards'),
            content: tplCardDialog(),
            openFrom: 'buttonShowCards',
            onClose: () => dialogs.remove('selectCard'),
        });
        dialogs.add('selectCard', 40, modal);

        const pool = this.pool()!;
        pool.forEach((card) => cards.add(card, 'dialog-card-container', 'dialog'));
        byId('dialog-title-container')!.innerHTML = byId('pagemaintitletext')!.innerHTML;

        if (!this.isActive) return;

        selection.selected = [];
        selection.amount = this.args.amountToPick;
        selection.makeCards(pool, (card) => this.onCard(card), 'none', 'dialog');
    }

    private onCard(card: SelectableCard): void {
        const { actions, dialogs, selection } = this.context;
        if (!selection.toggle(card)) return;

        const container = byId('dialog-button-container')!;
        container.replaceChildren();
        if (selection.selected.length === selection.amount) {
            actions.buttonIn(container, 'buttonConfirmSelectCard', _('Confirm selection'), () => {
                dialogs.remove('selectCard');
                actions.perform('actSelect', { cards: selection.selected.join(';') });
            });
        }
    }
}
