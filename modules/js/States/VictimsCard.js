import { unreleased } from '../unreleased.js';
import { State } from './State.js';
export class VictimsCard extends State {
    get isAsked() {
        const { cards, handCount } = this.args;
        return this.isActive && cards.length + Math.min(handCount, 1) > 1;
    }
    buttons() {
        if (!this.isAsked || this.args.handCount === 0)
            return;
        this.context.actions.button('buttonCardFromHand', unreleased('Card from hand'), () => this.sendHand());
    }
    enter() {
        if (!this.isAsked)
            return;
        this.whenCardsLanded(() => this.offer(this.args));
    }
    offer({ player_id: victimId, cards, handCount }) {
        const { actions, selection } = this.context;
        selection.makeCards(cards, ({ id }) => actions.perform(this.action, { optionType: 'inPlay', optionArg: id }));
        if (handCount > 0)
            selection.makePlayers([victimId], () => this.sendHand());
    }
    sendHand() {
        this.context.actions.perform(this.action, { optionType: 'player' });
    }
}
