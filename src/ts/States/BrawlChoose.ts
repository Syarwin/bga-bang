import { VictimsCard } from './VictimsCard.js';

/** Which card another player discards */
export class BrawlChoose extends VictimsCard {
    protected override readonly action = 'actBrawl';
}
