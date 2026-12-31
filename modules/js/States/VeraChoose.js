import { State } from './State.js';
export class VeraChoose extends State {
    get offered() {
        return this.isActive && this.args.characters.length > 1 ? this.args.characters : [];
    }
    buttons() {
        const { actions, model, tooltips } = this.context;
        this.offered.forEach(({ player_id: playerId, characterId }) => {
            const player = model.player(playerId);
            const character = _(player.character);
            const id = `buttonCopy${characterId}`;
            actions.button(id, character, () => this.choose(characterId));
            tooltips.character(id, { ...player, character });
        });
    }
    enter() {
        const { offered } = this;
        this.context.selection.makePlayers(offered.map(({ player_id: playerId }) => playerId), (playerId) => this.choose(offered.find((row) => row.player_id === playerId).characterId));
    }
    choose(character) {
        this.context.actions.perform('actChooseVeraCharacter', { character });
    }
}
