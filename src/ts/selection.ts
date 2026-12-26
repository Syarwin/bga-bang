import { all, byId } from './dom.js';
import type { Model } from './model.js';

export type SelectableCard = { id: number; uid?: string; mustPlay?: boolean };
/** Which other cards are greyed out */
export type UnselectableScope = 'all' | 'own' | 'none';

function addClasses(selector: string, ...classes: string[]): void {
    all(selector).forEach((element) => element.classList.add(...classes));
}

function removeClasses(selector: string, ...classes: string[]): void {
    all(selector).forEach((element) => element.classList.remove(...classes));
}

/** What can be clicked on the board, and what has been picked so far */
export class Selection {
    cards: SelectableCard[] = [];
    selected: number[] = [];
    /** How many cards to pick, any number when undefined */
    amount: number | undefined;
    private players: number[] = [];
    private onCard: (card: any) => void = () => {};
    private onPlayer: (playerId: number) => void = () => {};
    private onDeck: (() => void) | null = null;
    private onDiscard: (() => void) | null = null;

    constructor(private readonly model: Model) {}

    makeCards<T extends SelectableCard>(
        cards: T[],
        onClick: (card: T) => void,
        scope: UnselectableScope = 'all',
        suffix: string = '',
    ): void {
        if (scope === 'own') {
            addClasses(`#hand .bang-card, #bang-player-${this.model.playerId} .bang-card`, 'unselectable');
        } else if (scope === 'all') {
            addClasses('.bang-card', 'unselectable');
        }

        this.onCard = onClick;
        this.cards = cards.map((card) => ({ ...card, uid: card.id + suffix }));
        this.cards.forEach((card) => {
            const element = byId(`bang-card-${card.uid}`)!;
            element.classList.remove('unselectable');
            element.classList.add('selectable');
            if (card.mustPlay) element.classList.add('mustplay');
        });
    }

    /** Lets these be clicked too, keeping the current ones */
    highlightCards(cards: { id: number }[]): void {
        cards.forEach((card) => {
            const element = byId(`bang-card-${card.id}`)!;
            element.classList.remove('unselectable');
            element.classList.add('selectable');
        });
    }

    /** Forgets what can be picked but leaves the board as it looks */
    forgetCards(): void {
        this.cards = [];
    }

    forgetPlayers(): void {
        this.players = [];
    }

    get hasPlayers(): boolean {
        return this.players.length > 0;
    }

    clickCard(card: { id: number; uid: string }): void {
        if (byId(`bang-card-${card.uid}`)?.parentElement?.id === 'discard') {
            this.clickDiscard();
            return;
        }
        const selectable = this.cards.find((candidate) => candidate.id === card.id);
        if (selectable) this.onCard(selectable);
    }

    /** Selects or unselects, false when enough cards are selected already */
    toggle(card: SelectableCard): boolean {
        const element = byId(`bang-card-${card.uid}`)!;
        if (this.selected.includes(card.id)) {
            this.selected = this.selected.filter((id) => id !== card.id);
            element.classList.remove('selected');
            this.cards.forEach((other) => {
                // Cards in play stay out while anything is selected
                const prefix = this.selected.length > 0 ? ':not(.player-inplay .bang-card)' : '';
                all(`${prefix}#bang-card-${other.uid}`).forEach((otherElement) => {
                    otherElement.classList.add('selectable');
                    otherElement.classList.remove('unselectable');
                });
            });
            return true;
        }

        if (this.amount !== undefined && this.selected.length >= this.amount) return false;

        this.selected.push(card.id);
        element.classList.add('selected');
        removeClasses('.player-inplay .bang-card', 'selectable');
        addClasses('.player-inplay .bang-card', 'unselectable');
        if (this.selected.length === this.amount) {
            all('.bang-card.selectable').forEach((other) => {
                other.classList.remove('selectable');
                other.classList.add('unselectable');
            });
            all('.bang-card.selected').forEach((other) => {
                other.classList.remove('unselectable');
                other.classList.add('selectable');
            });
        }
        return true;
    }

    /** Some cards still have to be picked before confirming */
    get isIncomplete(): boolean {
        return this.selected.length === 0 || (this.amount !== undefined && this.selected.length < this.amount);
    }

    makePlayers(players: number[], onClick: (playerId: number) => void): void {
        this.players = players;
        this.onPlayer = onClick;
        players.forEach((playerId) => this.highlightPlayer(playerId));
    }

    highlightPlayer(playerId: number): void {
        addClasses(`#bang-player-${playerId} .player-info`, 'selectable');
    }

    clickPlayer(playerId: number): void {
        if (this.players.includes(playerId)) this.onPlayer(playerId);
    }

    makeDeck(onClick: () => void): void {
        this.onDeck = onClick;
        byId('deck')!.classList.add('selectable');
    }

    makeDiscard(onClick: () => void): void {
        this.onDiscard = onClick;
        byId('discard')!.classList.add('selectable');
    }

    clickDeck(): void {
        if (this.model.isActive) this.onDeck?.();
    }

    clickDiscard(): void {
        if (this.model.isActive) this.onDiscard?.();
    }

    clear(): void {
        this.cards = [];
        this.players = [];
        this.selected = [];
        this.amount = undefined;
        this.onDeck = null;
        this.onDiscard = null;
        removeClasses('.bang-card', 'unselectable', 'selectable', 'selected');
        removeClasses('.bang-player .player-info, #deck, #discard', 'selectable');
    }
}
