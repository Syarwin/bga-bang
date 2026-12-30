import { CARD_BARREL } from '../constants.js';
import { byId } from '../dom.js';
import type { SelectableCard } from '../selection.js';
import { unreleased } from '../unreleased.js';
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

        // Cards in play have their own buttons, not offered once cards are being picked
        if (nothingSelected) {
            _private?.cards.forEach((card) => {
                const element = byId(`bang-card-${card.id}`);
                if (element && element.parentElement!.id !== 'hand-cards') {
                    const type = Number(element.dataset['type']);
                    actions.button(`buttonUse${card.id}`, this.useLabel(type), () => this.onCard({ ...card, uid: String(card.id) }));
                }
            });
        }
    }

    private useLabel(cardType: number): string {
        if (cardType === CARD_BARREL) return _('Use barrel');
        return unreleased('Use ${card_name}').replace('${card_name}', this.context.model.cardName(cardType));
    }

    private onCard(card: ReactionCard): void {
        const { actions, selection } = this.context;
        if (card.amount === 1 && selection.amount === undefined) {
            selection.selected = [card.id];
            this.confirm();
            return;
        }

        selection.amount ??= card.amount;
        if (!selection.toggle(card)) return;

        if (selection.selected.length === 0) selection.amount = undefined;
        this.redraw();
        if (selection.amount !== undefined && selection.selected.length >= selection.amount) {
            actions.button('buttonConfirmReact', _('Confirm react'), () => this.confirm());
        } else if (selection.selected.length === 1) {
            actions.button('buttonPlayerOneCard', _('Play single card'), () => this.confirm());
        }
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
