import {
    CARD_CAN_CAN,
    CARD_CAT_BALOU,
    CARD_CONESTOGA,
    CARD_JAIL,
    CARD_PANIC,
    CARD_RAG_TIME,
    TARGET_ALL_CARDS,
    TARGET_CARD,
    TARGET_NONE,
    TARGET_PLAYER,
} from '../constants.js';
import { all, byId, waitForDisappearance } from '../dom.js';
import type { SelectableCard } from '../selection.js';
import { unreleased } from '../unreleased.js';
import { State } from './State.js';

type PlayableCard = BangHandCard & SelectableCard;

interface Choice {
    player?: number;
    optionType?: 'player' | 'inPlay';
    optionArg?: number;
}

export class PlayCard extends State<BangPlayCardArgs> {
    private offered: PlayableCard[] = [];
    private card: PlayableCard | null = null;
    private secondCard: PlayableCard | null = null;
    private isToSelectSecondCard = false;
    private additionalCardId: number | null = null;

    protected override enter(): void {
        if (!this.isActive) return;

        all('#hand .bang-card').forEach((card) => card.classList.remove('selected'));
        const cards = this.args._private!.cards.filter((card) => card.options != null);
        waitForDisappearance('.slide').then(() => this.offer(cards));
    }

    protected override buttons(): void {
        if (!this.isActive) return;

        const { character, ability } = this.args._private ?? {};
        if (character != null && !this.card) this.context.abilities.button(character, () => this.restart(), ability);
        if (!this.card) this.useButtons(this.args._private?.cards ?? [], (card) => this.onCard(card));
        this.context.actions.button('buttonEndTurn', _('End of turn'), () => this.context.actions.perform('actEndTurn'));
    }

    protected override reset(): void {
        this.resetChoice();
        super.reset();
    }

    private resetChoice(): void {
        this.card = null;
        this.secondCard = null;
        this.isToSelectSecondCard = false;
        this.additionalCardId = null;
    }

    private offer(cards: PlayableCard[]): void {
        this.offered = cards;
        this.context.selection.makeCards(cards, (card) => this.onCard(card));
        this.context.actions.title(_('You can play a card'));
    }

    private onCard(card: PlayableCard): void {
        const confirmation = card.options.confirmationMsg;
        if (confirmation) {
            this.context.actions.confirm(_(confirmation), () => this.pick(card));
        } else {
            this.pick(card);
        }
    }

    private pick(card: PlayableCard): void {
        // A card is already chosen, so this click can only pick the second card to play with it
        if (this.card && !this.card.options.with_another_card?.cards.some(({ id }) => id === card.id)) return;

        this.greyOutCards();
        this.markSelected(card.id);
        if (this.card) {
            this.markSelected(this.card.id);
        } else {
            this.card = card;
        }

        if (card.options.additional_cards) {
            this.offerAdditionalCards(card, card.options.additional_cards);
        } else {
            this.chooseTarget(card);
        }
    }

    private offerAdditionalCards(card: PlayableCard, ids: number[]): void {
        this.startChoice(unreleased('You must choose another card to discard'));
        this.context.selection.makeCards(
            ids.map((id) => ({ id })),
            ({ id }) => {
                this.additionalCardId = id;
                this.greyOutCards();
                this.markSelected(card.id);
                this.markSelected(id);
                this.chooseTarget(card);
            },
        );
        this.markSelected(card.id);
    }

    private chooseTarget(card: PlayableCard): void {
        const { selection } = this.context;
        const { options } = card;
        if (options.with_another_card?.strict && !this.isToSelectSecondCard) {
            selection.highlightCards(options.with_another_card.cards);
            this.startChoice(_('You must choose a second card to play with'));
            this.isToSelectSecondCard = true;
            return;
        }

        selection.forgetPlayers();
        if (options.target_types.includes(TARGET_NONE)) this.send({});
        if (options.target_types.includes(TARGET_PLAYER)) {
            if (this.isToSelectSecondCard) {
                this.offerPlayers(options.with_another_card?.targets ?? options.targets!);
                selection.forgetCards();
                this.isToSelectSecondCard = false;
                this.secondCard = card;
            } else {
                this.offerPlayers(options.targets!);
                if (options.with_another_card) {
                    selection.highlightCards(options.with_another_card.cards);
                    this.isToSelectSecondCard = true;
                } else if (!options.target_types.includes(TARGET_ALL_CARDS)) {
                    selection.forgetCards();
                }
            }
        }
        if (options.target_types.includes(TARGET_CARD)) {
            this.offerCardsOf(options.targets!, false, options.status_bar_message);
        }
        if (options.target_types.includes(TARGET_ALL_CARDS)) {
            const others = this.context.model
                .players()
                .map((player) => player.id)
                .filter((id) => id !== this.context.model.playerId);
            this.offerCardsOf(others, true, options.status_bar_message);
        }
    }

    private greyOutCards(): void {
        all('#hand .bang-card, .player-inplay .bang-card').forEach((element) => {
            element.classList.remove('selectable', 'mustplay');
            element.classList.add('unselectable');
        });
    }

    private markSelected(cardId: number): void {
        const element = byId(`bang-card-${cardId}`)!;
        element.classList.remove('unselectable');
        element.classList.add('selected');
    }

    /** A new title and an Undo button instead of the others */
    private startChoice(title?: string): void {
        const { actions } = this.context;
        if (title) actions.title(title);
        actions.removeButtons();
        actions.button(
            'buttonCancel',
            _('Undo'),
            () => {
                this.reset();
                this.redraw();
                this.offer(this.offered);
            },
            'secondary',
        );
    }

    private offerPlayers(players: number[]): void {
        const { actions, model, selection } = this.context;
        this.startChoice(_('You must choose a player'));
        selection.makePlayers(players, (playerId) => this.onPlayer(playerId));
        players.forEach((playerId) =>
            actions.button(`buttonSelectPlayer${playerId}`, model.player(playerId).name, () => selection.clickPlayer(playerId)),
        );
    }

    private offerCardsOf(playerIds: number[], cardsOnly: boolean, message?: string): void {
        const { selection } = this.context;
        this.startChoice(message ? _(message) : undefined);

        if (!selection.hasPlayers && !cardsOnly) {
            const withCards = playerIds.filter((playerId) => this.cardsLeftInHand(playerId) > 0);
            selection.makePlayers(withCards, (playerId) => this.onPlayer(playerId));
        }
        const cards = playerIds.flatMap((playerId) => {
            if (!cardsOnly) selection.highlightPlayer(playerId);
            return all(`#bang-player-${playerId} .bang-card`)
                .map((element) => ({ id: Number(element.dataset['id']), playerId }))
                .filter(({ id }) => id !== this.card!.id);
        });
        selection.makeCards(cards, (card) => this.onTargetCard(card));
        this.markSelected(this.card!.id);
        if (this.additionalCardId !== null) this.markSelected(this.additionalCardId);
    }

    /** Without the cards being played */
    private cardsLeftInHand(playerId: number): number {
        const { model } = this.context;
        const played = playerId === model.playerId ? all('#hand-cards .bang-card.selected').length : 0;
        return model.player(playerId).handCount - played;
    }

    private onPlayer(playerId: number): void {
        const questions: Record<number, string> = {
            [CARD_JAIL]: _('Are you sure you want to put yourself to Jail?'),
            [CARD_PANIC]: _('Are you sure you want to use Panic! against yourself?'),
            [CARD_CAT_BALOU]: _('Are you sure you want to use Cat balou against yourself?'),
            ...this.dodgeCityQuestions(unreleased('Are you sure you want to use ${card_name} against yourself?')),
        };
        this.sendUnlessRegretted({ player: playerId, optionType: 'player' }, playerId, questions);
    }

    private onTargetCard(card: { id: number; playerId: number }): void {
        const questions: Record<number, string> = {
            [CARD_PANIC]: _('Are you sure you want to use Panic! against your card?'),
            [CARD_CAT_BALOU]: _('Are you sure you want to use Cat balou against your card?'),
            ...this.dodgeCityQuestions(unreleased('Are you sure you want to use ${card_name} against your card?')),
        };
        this.sendUnlessRegretted({ player: card.playerId, optionType: 'inPlay', optionArg: card.id }, card.playerId, questions);
    }

    private dodgeCityQuestions(question: string): Record<number, string> {
        const types = [CARD_RAG_TIME, CARD_CONESTOGA, CARD_CAN_CAN];
        return Object.fromEntries(types.map((type) => [type, question.replace('${card_name}', this.context.model.cardName(type))]));
    }

    private sendUnlessRegretted(choice: Choice, targetId: number, questions: Record<number, string>): void {
        const question = targetId === this.context.model.playerId ? questions[this.card?.type ?? -1] : undefined;
        if (question) {
            this.context.actions.confirm(question, () => this.send(choice));
        } else {
            this.send(choice);
        }
    }

    private send(choice: Choice): void {
        const data = {
            id: this.card!.id,
            ...choice,
            secondCardId: this.secondCard?.id ?? null,
            additionalCardId: this.additionalCardId,
        };
        const isSent = this.context.actions.perform('actPlayCard', data, () => this.restart());
        this.resetChoice();
        if (isSent) {
            this.context.selection.forgetCards();
            this.context.selection.forgetPlayers();
        }
    }
}
