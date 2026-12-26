import { all, byId } from './dom.js';
function addClasses(selector, ...classes) {
    all(selector).forEach((element) => element.classList.add(...classes));
}
function removeClasses(selector, ...classes) {
    all(selector).forEach((element) => element.classList.remove(...classes));
}
export class Selection {
    constructor(model) {
        this.model = model;
        this.cards = [];
        this.selected = [];
        this.players = [];
        this.onCard = () => { };
        this.onPlayer = () => { };
        this.onDeck = null;
        this.onDiscard = null;
    }
    makeCards(cards, onClick, scope = 'all', suffix = '') {
        if (scope === 'own') {
            addClasses(`#hand .bang-card, #bang-player-${this.model.playerId} .bang-card`, 'unselectable');
        }
        else if (scope === 'all') {
            addClasses('.bang-card', 'unselectable');
        }
        this.onCard = onClick;
        this.cards = cards.map((card) => ({ ...card, uid: card.id + suffix }));
        this.cards.forEach((card) => {
            const element = byId(`bang-card-${card.uid}`);
            element.classList.remove('unselectable');
            element.classList.add('selectable');
            if (card.mustPlay)
                element.classList.add('mustplay');
        });
    }
    highlightCards(cards) {
        cards.forEach((card) => {
            const element = byId(`bang-card-${card.id}`);
            element.classList.remove('unselectable');
            element.classList.add('selectable');
        });
    }
    forgetCards() {
        this.cards = [];
    }
    forgetPlayers() {
        this.players = [];
    }
    get hasPlayers() {
        return this.players.length > 0;
    }
    clickCard(card) {
        if (byId(`bang-card-${card.uid}`)?.parentElement?.id === 'discard') {
            this.clickDiscard();
            return;
        }
        const selectable = this.cards.find((candidate) => candidate.id === card.id);
        if (selectable)
            this.onCard(selectable);
    }
    toggle(card) {
        const element = byId(`bang-card-${card.uid}`);
        if (this.selected.includes(card.id)) {
            this.selected = this.selected.filter((id) => id !== card.id);
            element.classList.remove('selected');
            this.cards.forEach((other) => {
                const prefix = this.selected.length > 0 ? ':not(.player-inplay .bang-card)' : '';
                all(`${prefix}#bang-card-${other.uid}`).forEach((otherElement) => {
                    otherElement.classList.add('selectable');
                    otherElement.classList.remove('unselectable');
                });
            });
            return true;
        }
        if (this.amount !== undefined && this.selected.length >= this.amount)
            return false;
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
    get isIncomplete() {
        return this.selected.length === 0 || (this.amount !== undefined && this.selected.length < this.amount);
    }
    makePlayers(players, onClick) {
        this.players = players;
        this.onPlayer = onClick;
        players.forEach((playerId) => this.highlightPlayer(playerId));
    }
    highlightPlayer(playerId) {
        addClasses(`#bang-player-${playerId} .player-info`, 'selectable');
    }
    clickPlayer(playerId) {
        if (this.players.includes(playerId))
            this.onPlayer(playerId);
    }
    makeDeck(onClick) {
        this.onDeck = onClick;
        byId('deck').classList.add('selectable');
    }
    makeDiscard(onClick) {
        this.onDiscard = onClick;
        byId('discard').classList.add('selectable');
    }
    clickDeck() {
        if (this.model.isActive)
            this.onDeck?.();
    }
    clickDiscard() {
        if (this.model.isActive)
            this.onDiscard?.();
    }
    clear() {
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
