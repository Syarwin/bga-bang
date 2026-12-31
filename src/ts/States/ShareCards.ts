import { VictimsCard } from './VictimsCard.js';

/** Which card of an eliminated player Vulture Sam takes, in turns with Vera Custer */
export class ShareCards extends VictimsCard {
    protected override readonly action = 'actShareCards';
}
