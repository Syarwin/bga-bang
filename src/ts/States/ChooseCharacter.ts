import { byId, onClick, place } from '../dom.js';
import { Modal } from '../popup.js';
import { formatPowers } from '../symbols.js';
import { tplCardDialog, tplCharacter } from '../tpls.js';
import { State } from './State.js';

export class ChooseCharacter extends State<BangChooseCharacterArgs> {
    protected override enter(): void {
        if (this.isActive) this.showDialog();
    }

    protected override buttons(): void {
        if (this.isActive) {
            this.context.actions.button('buttonShowCharacters', _('Show characters'), () => this.showDialog());
        }
    }

    private showDialog(): void {
        const { dialogs, tooltips } = this.context;
        const modal = new Modal('chooseCharacter', {
            title: _('Choose a character'),
            content: tplCardDialog(),
            openFrom: 'buttonShowCharacters',
            onClose: () => dialogs.remove('chooseCharacter'),
        });
        dialogs.add('chooseCharacter', 20, modal);

        this.args._private!.characters.forEach((card) => {
            const element = place(tplCharacter(card, formatPowers(card.powers)), 'dialog-card-container');
            tooltips.character(element.id, card);
            onClick(element, () => this.choose(card.characterId));
        });
        byId('dialog-title-container')!.innerHTML = byId('pagemaintitletext')!.innerHTML;
    }

    private choose(character: number): void {
        const { actions, dialogs } = this.context;
        dialogs.remove('chooseCharacter');
        actions.removeButtons();
        actions.perform('actChooseCharacter', { character });
    }
}
