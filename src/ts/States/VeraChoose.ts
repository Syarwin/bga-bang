import { State } from './State.js';

/** Whose ability Vera Custer has until her next turn */
export class VeraChoose extends State<BangVeraChooseArgs> {
    /** With a single possibility the server goes on by itself */
    private get offered(): BangVeraChooseArgs['characters'] {
        return this.isActive && this.args.characters.length > 1 ? this.args.characters : [];
    }

    protected override buttons(): void {
        const { actions, model, tooltips } = this.context;
        this.offered.forEach(({ player_id: playerId, characterId }) => {
            const player = model.player(playerId);
            const character = _(player.character!);
            const id = `buttonCopy${characterId}`;
            actions.button(id, character, () => this.choose(characterId));
            tooltips.character(id, { ...player, character });
        });
    }

    protected override enter(): void {
        const { offered } = this;
        this.context.selection.makePlayers(
            offered.map(({ player_id: playerId }) => playerId),
            (playerId) => this.choose(offered.find((row) => row.player_id === playerId)!.characterId),
        );
    }

    private choose(character: number): void {
        this.context.actions.perform('actChooseVeraCharacter', { character });
    }
}
