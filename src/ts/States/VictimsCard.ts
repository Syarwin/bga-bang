import { unreleased } from '../unreleased.js';
import { State } from './State.js';

/** One card of another player: one they have in play, or a random one from their hand */
export abstract class VictimsCard extends State<BangVictimsCardArgs> {
    protected abstract readonly action: string;

    /** With a single possibility the server goes on by itself */
    private get isAsked(): boolean {
        const { cards, handCount } = this.args;
        return this.isActive && cards.length + Math.min(handCount, 1) > 1;
    }

    protected override buttons(): void {
        if (!this.isAsked || this.args.handCount === 0) return;

        this.context.actions.button('buttonCardFromHand', unreleased('Card from hand'), () => this.sendHand());
    }

    protected override enter(): void {
        if (!this.isAsked) return;

        this.whenCardsLanded(() => this.offer(this.args));
    }

    private offer({ player_id: victimId, cards, handCount }: BangVictimsCardArgs): void {
        const { actions, selection } = this.context;
        selection.makeCards(cards, ({ id }) => actions.perform(this.action, { optionType: 'inPlay', optionArg: id }));
        if (handCount > 0) selection.makePlayers([victimId], () => this.sendHand());
    }

    private sendHand(): void {
        this.context.actions.perform(this.action, { optionType: 'player' });
    }
}
