import { waitForDisappearance } from '../dom.js';
import { unreleased } from '../unreleased.js';
import { State } from './State.js';

/** Which card another player discards: one they have in play, or a random one from their hand */
export class BrawlChoose extends State<BangBrawlChooseArgs> {
    /** Changes on entering and on leaving: the button can be clicked before the cards have landed */
    private visit = 0;

    /** With a single possibility the server goes on by itself */
    private get isAsked(): boolean {
        const { cards, handCount } = this.args;
        return this.isActive && cards.length + Math.min(handCount, 1) > 1;
    }

    protected override buttons(): void {
        if (!this.isAsked || this.args.handCount === 0) return;

        this.context.actions.button('buttonBrawlHand', unreleased('Card from hand'), () => this.sendHand());
    }

    protected override enter(): void {
        if (!this.isAsked) return;

        const visit = ++this.visit;
        waitForDisappearance('.slide').then(() => {
            if (this.visit === visit) this.offer(this.args);
        });
    }

    protected override reset(): void {
        this.visit++;
        super.reset();
    }

    private offer({ player_id: victimId, cards, handCount }: BangBrawlChooseArgs): void {
        const { actions, selection } = this.context;
        selection.makeCards(cards, ({ id }) => actions.perform('actBrawl', { optionType: 'inPlay', optionArg: id }));
        if (handCount > 0) selection.makePlayers([victimId], () => this.sendHand());
    }

    private sendHand(): void {
        this.context.actions.perform('actBrawl', { optionType: 'player' });
    }
}
