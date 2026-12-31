import { VictimsCard } from './VictimsCard.js';
export class ShareCards extends VictimsCard {
    constructor() {
        super(...arguments);
        this.action = 'actShareCards';
    }
}
