import { VictimsCard } from './VictimsCard.js';
export class BrawlChoose extends VictimsCard {
    constructor() {
        super(...arguments);
        this.action = 'actBrawl';
    }
}
