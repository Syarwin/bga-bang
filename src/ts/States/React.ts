import { CARD_BARREL } from '../constants.js';
import { byId } from '../dom.js';
import type { SelectableCard } from '../selection.js';
import { State } from './State.js';

type ReactionCard = BangReactionCard & SelectableCard;

export class React extends State<BangReactArgs> {
    protected override enter(): void {
        const { actions, selection } = this.context;
        const cards = this.args._private?.cards;
        if (cards) selection.makeCards(cards as ReactionCard[], (card) => this.onCard(card));
        actions.title(_(this.isActive ? this.args.msgActive : this.args.msgInactive), this.args);
    }

    protected override buttons(): void {
        if (!this.isActive) return;

        const { abilities, actions, selection } = this.context;
        const { type, _private } = this.args;
        const nothingSelected = selection.selected.length === 0;

        if (type === 'attack') {
            actions.button('buttonSkip', _('Pass and lose life point'), () => actions.perform('actPass'), 'alert');
        } else if (type === 'russian_roulette') {
            actions.button(
                'buttonSkip',
                _('Pass and lose 2 life points'),
                () => actions.perform('actPassEndRussianRoulette'),
                'alert',
            );
        } else {
            actions.button('buttonSkip', _('Pass'), () => actions.perform('actPass'));
        }

        if (_private?.character != null && nothingSelected) {
            abilities.button(_private.character, () => this.restart());
        }

        // Not offered once cards are being picked
        if (nothingSelected) this.useButtons(_private?.cards ?? [], (card) => this.onCard(card));
    }

    private onCard(card: ReactionCard): void {
        const { actions, selection } = this.context;
        if (card.amount === 1 && selection.amount === undefined) {
            selection.selected = [card.id];
            this.confirm();
            return;
        }
        if (this.isOnlyUsedAlone(card)) return;

        selection.amount ??= card.amount;
        if (!selection.toggle(card)) return;

        if (selection.selected.length === 0) selection.amount = undefined;
        // Green cards go along with another Missed!, a Barrel is used on its own
        if (selection.isIncomplete) selection.highlightCards(this.combinable());
        this.redraw();
        if (selection.amount !== undefined && selection.selected.length >= selection.amount) {
            actions.button('buttonConfirmReact', _('Confirm react'), () => this.confirm());
        } else if (selection.selected.length === 1) {
            actions.button('buttonPlayerOneCard', _('Play single card'), () => this.confirm());
        }
    }

    /** The green card a Ricochet is aimed at, the server refuses it together with a Missed! */
    private isOnlyUsedAlone(card: ReactionCard): boolean {
        return card.amount === 1 && Number(byId(`bang-card-${card.id}`)!.dataset['type']) !== CARD_BARREL;
    }

    private combinable(): ReactionCard[] {
        return (this.args._private?.cards ?? []).filter((card) => card.amount > 1) as ReactionCard[];
    }

    private confirm(): void {
        const { actions, selection } = this.context;
        const react = () => actions.perform('actReact', { cards: selection.selected.join(';') });
        if ((selection.amount ?? 0) > 1 && selection.selected.length === 1) {
            actions.confirm(
                _('Attention: this BANG! requires 2 Missed! to be cancelled. Are you sure you want to play just a single one?'),
                react,
            );
        } else {
            react();
        }
    }
}
