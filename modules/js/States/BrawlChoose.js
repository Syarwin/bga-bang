import { waitForDisappearance } from '../dom.js';
import { unreleased } from '../unreleased.js';
import { State } from './State.js';
export class BrawlChoose extends State {
    constructor() {
        super(...arguments);
        this.visit = 0;
    }
    get isAsked() {
        const { cards, handCount } = this.args;
        return this.isActive && cards.length + Math.min(handCount, 1) > 1;
    }
    buttons() {
        if (!this.isAsked || this.args.handCount === 0)
            return;
        this.context.actions.button('buttonBrawlHand', unreleased('Card from hand'), () => this.sendHand());
    }
    enter() {
        if (!this.isAsked)
            return;
        const visit = ++this.visit;
        waitForDisappearance('.slide').then(() => {
            if (this.visit === visit)
                this.offer(this.args);
        });
    }
    reset() {
        this.visit++;
        super.reset();
    }
    offer({ player_id: victimId, cards, handCount }) {
        const { actions, selection } = this.context;
        selection.makeCards(cards, ({ id }) => actions.perform('actBrawl', { optionType: 'inPlay', optionArg: id }));
        if (handCount > 0)
            selection.makePlayers([victimId], () => this.sendHand());
    }
    sendHand() {
        this.context.actions.perform('actBrawl', { optionType: 'player' });
    }
}
