import { animDur } from './anim.js';
import { backCard, flyingCard } from './cardData.js';
import { all, byId, destroy, onClick, place, replayClass } from './dom.js';
import type { Hand } from './hand.js';
import type { Model } from './model.js';
import type { DialogManager } from './popup.js';
import type { Selection } from './selection.js';
import type { Tooltips } from './tooltips.js';
import { tplCard, tplEventCard, tplEventsRow, tplNoEvents, tplTable } from './tpls.js';

/** Cards on the board, the deck, the discard pile and the events */
export class Cards {
    /** Green cards in play that can't be used yet, by card id */
    private readonly waiting = new Map<number, BangCardView>();

    constructor(
        private readonly bga: BangBga,
        private readonly model: Model,
        private readonly selection: Selection,
        private readonly tooltips: Tooltips,
        private readonly hand: Hand,
        private readonly dialogs: DialogManager,
    ) {}

    createTable(): void {
        const { gamedatas } = this.model;
        place(tplTable(gamedatas.deckCount), 'board');
        if (gamedatas.eventsDeckCount !== undefined) {
            place(tplEventsRow(), 'table-container');
            place(tplNoEvents(_('No active events')), 'eventActive');
            byId('board')!.classList.add('events');
            this.updateEventCount(gamedatas.eventsDeckCount);
        }
        if (gamedatas.discard) this.add(gamedatas.discard, 'discard');
        if (gamedatas.eventActive) this.addEvent(gamedatas.eventActive, 'eventActive');
        if (gamedatas.eventNext) this.addEvent(gamedatas.eventNext, 'eventNext');
        byId('deck')!.addEventListener('click', () => this.selection.clickDeck());
        byId('discard')!.addEventListener('click', () => this.selection.clickDiscard());
    }

    /** `suffix` tells a copy apart, as in a dialog */
    add(card: BangCard & { flipped?: boolean; enforceTooltip?: boolean }, container: string, suffix: string = ''): HTMLElement {
        const view = this.model.view(card);
        view.uid = view.id + suffix;
        destroy(`bang-card-${view.uid}`);
        if (container.startsWith('player-inplay-') && this.model.gamedatas.greenNotReady?.includes(card.id)) {
            view.isWaiting = true;
            view.extraClass = 'waiting';
            this.waiting.set(card.id, view);
        }

        const element = place(tplCard(view), container);
        if (!view.flipped || view.enforceTooltip) this.tooltips.card(element.id, view);
        onClick(element, () => this.selection.clickCard(view));
        this.hand.center();
        return element;
    }

    private addEvent(card: BangEventCard, container: string): void {
        const view = this.model.view(card);
        view.uid = `${view.id}event`;
        destroy(`bang-card-${view.uid}`);

        const element = place(tplEventCard(view), container);
        this.tooltips.eventCard(element.id, view);
    }

    private discardSize(): number {
        return all('#discard .bang-card').length;
    }

    private stack(element: HTMLElement | null, order: number): void {
        element?.style.setProperty('--stack-order', String(order));
        element?.classList.add('stacked');
    }

    private async fly(html: string, sourceId: string, targetId: string, duration: number, delay: number = 0): Promise<void> {
        // Not a timer of the same length: what follows has to run even when animations are cut short, as in replays
        await this.bga.gameui.slideTemporaryObject(html, 'board', sourceId, targetId, animDur(duration), animDur(delay)).promise;
    }

    private slideToDiscard(card: BangCard, sourceId: string, duration: number = 1000): void {
        const flying = flyingCard({ ...this.model.view(card), id: -1 }, 'discard');
        this.fly(tplCard(flying), sourceId, 'discard', duration).then(() => {
            const element = this.add(card, 'discard');
            this.stack(element, this.discardSize());
            element.classList.add('discarded');
        });
        // A flight of 1 ms, as in replays, can be over before this line
        this.stack(byId(`bang-card-${flying.uid}`), this.discardSize());
        this.hand.center();
    }

    /** Takes a card off the board and returns where it was, or `fallback` */
    private take(cardId: number, fallback: string): string {
        const id = `bang-card-${cardId}`;
        const element = byId(id);
        if (!element) return fallback;

        element.dataset['type'] = 'empty';
        // Not by id: by then a new copy of the card may be in the discard pile
        setTimeout(() => element.remove(), animDur(700));
        return id;
    }

    private updateDeckCount(deckCount: number): void {
        byId('mainDeckCount')!.innerHTML = String(deckCount);
    }

    private updateEventCount(count: number): void {
        const element = byId('eventsDeckCount');
        if (!element) return;

        if (count) {
            element.innerHTML = String(count);
        } else {
            element.remove();
        }
    }

    private async wait(ms: number): Promise<void> {
        await this.bga.gameui.wait(animDur(ms));
    }

    async notif_cardPlayed(args: BangNotifArgs['cardPlayed']): Promise<void> {
        const { player_id: playerId, target, card } = args;
        if (args.isWaiting) (this.model.gamedatas.greenNotReady ??= []).push(card.id);
        let targetPlayer = args.player_id2;
        let duration = 1000;
        if (!targetPlayer && target === 'inPlay') {
            targetPlayer = playerId;
            duration = 700;
        }
        if (targetPlayer && target !== 'inPlay') {
            // Slide to player then to discard
            duration = 1600;
        }

        const flying = flyingCard({ ...this.model.view(card), id: -1 });
        const sourceId = this.take(card.id, `player-character-${playerId}`);
        if (targetPlayer) {
            const targetId = `${target === 'inPlay' ? 'player-inplay-' : 'player-character-'}${targetPlayer}`;
            const flight = target === 'inPlay' ? duration : duration / 2;
            this.fly(tplCard(flying), sourceId, targetId, flight).then(() => {
                if (target === 'inPlay') {
                    this.add(card, targetId);
                } else {
                    this.slideToDiscard(card, targetId, duration / 2);
                }
            });
        } else {
            this.slideToDiscard(card, sourceId, duration);
        }

        await this.wait(100 + duration);
    }

    async notif_greenCardsReady(): Promise<void> {
        this.model.gamedatas.greenNotReady = [];
        this.waiting.forEach((view) => {
            const element = byId(`bang-card-${view.uid}`);
            // It may have left the table since
            if (!element?.classList.contains('waiting')) return;
            element.classList.remove('waiting');
            this.tooltips.card(element.id, { ...view, isWaiting: false });
        });
        this.waiting.clear();
    }

    async notif_cardsGained(args: BangNotifArgs['cardsGained']): Promise<void> {
        if (args.ignore?.includes(this.model.playerId)) return;

        this.dialogs.remove('selectCard');
        const known = args.card ? [args.card] : (args.cards ?? []);
        const views = known.length
            ? known.map((card) => this.model.view(card))
            : Array.from({ length: args.amount ?? 0 }, backCard);

        views.forEach((view, i) => {
            const card = known[i];
            const flying = flyingCard(view);
            // Not every card of the discard pile is on the board
            if (card && args.src === 'discard' && !byId(`bang-card-${card.id}`)) this.add(card, 'discard');

            const sourceId = args.src === 'deck' ? 'deck' : this.take(view.id, `player-character-${args.player_id2}`);
            let targetId = `player-inplay-${args.player_id}`;
            if (args.target === 'hand') {
                targetId =
                    this.model.playerId === args.player_id && !args.isSelection ? 'hand' : `player-character-${args.player_id}`;
            }
            this.fly(tplCard(flying), sourceId, targetId, 800, 120 * i).then(() => {
                if (!card) return;
                if (targetId === 'hand' && !args.isSelection) this.add(card, 'hand-cards');
                if (args.target === 'inPlay') this.add(card, targetId);
            });

            if (args.src === 'deck' || args.src === 'discard') {
                // Make sure it will pass in front of the discard pile
                this.stack(byId(`bang-card-${flying.uid}`), this.discardSize() + i);
            }
        });

        if (args.src === 'deck') this.updateDeckCount(args.deckCount!);
        if (args.src === 'discard' && args.nextCard) this.stack(this.add(args.nextCard, 'discard'), this.discardSize());

        await this.wait(1200);
    }

    async notif_cardLost(args: BangNotifArgs['cardLost']): Promise<void> {
        this.slideToDiscard(args.card, this.take(args.card.id, `player-character-${args.player_id}`));
        await this.wait(args.player_id === this.model.playerId ? 800 : 1200);
    }

    async notif_cardLostToDeck(args: BangNotifArgs['cardLostToDeck']): Promise<void> {
        if (args.ignore?.includes(this.model.playerId)) return;

        const back = flyingCard(backCard());
        const sourceId = this.take(args.card?.id ?? -1, `player-character-${args.player_id}`);
        this.fly(tplCard(back), sourceId, 'deck', 800);
        this.updateDeckCount(args.deckCount);
        await this.wait(args.player_id === this.model.playerId ? 800 : 1200);
    }

    async notif_flipCard(args: BangNotifArgs['flipCard']): Promise<void> {
        const element = this.add({ ...args.card, flipped: true, enforceTooltip: true }, 'discard');
        this.stack(element, this.discardSize());
        setTimeout(() => byId(`bang-card-${args.card.id}`)?.classList.remove('flipped'), animDur(100));
        this.updateDeckCount(args.deckCount);
        await this.wait(800);
    }

    async notif_reshuffle(args: BangNotifArgs['reshuffle']): Promise<void> {
        all('#discard .bang-card').forEach((card, i) =>
            setTimeout(() => {
                card.classList.add('flipped');
                setTimeout(() => card.remove(), animDur(500));
            }, animDur(i * 10)),
        );
        this.updateDeckCount(args.deckCount);
        await this.wait(1500);
    }

    async notif_newEvent(args: BangNotifArgs['newEvent']): Promise<void> {
        const card = args.eventActive;
        this.model.gamedatas.eventActive = card;
        all('div.card-copy > .card-copy-color, div.card-copy > .card-copy-color-override').forEach((element) =>
            element.setAttribute('data-color-override', card.colorOverride || ''),
        );
        if (args.eventNext) this.addEvent(args.eventNext, 'eventNext');

        const id = `bang-card-${card.id}event`;
        destroy(id);
        const flying = { ...this.model.view(card), extraClass: 'slide' };
        this.fly(tplEventCard(flying), 'eventNext', 'eventActive', 700).then(() => {
            all('#eventActive .bang-card').forEach((element) => element.remove());
            this.addEvent(card, 'eventActive');
            const element = byId(id)!;
            replayClass(element, 'grow');
            setTimeout(() => element.classList.remove('grow'), animDur(3000));
        });
        this.updateEventCount(args.eventsDeckCount);
        await this.wait(1);
    }
}
