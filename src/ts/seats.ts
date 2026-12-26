/**
 * data-no of every living player: their order around the table, turned so that the viewer sits first,
 * or opposite with `viewerAtBottom`
 */
export function seatNumbers(
    players: Pick<BangPlayer, 'id' | 'no' | 'eliminated'>[],
    viewerId: number,
    viewerAtBottom: boolean,
): BangIdMap<number> {
    const living = players.filter((player) => !player.eliminated).sort((a, b) => a.no - b.no);
    const viewer = Math.max(
        living.findIndex((player) => player.id === viewerId),
        0,
    );
    const offset = viewerAtBottom ? Math.ceil(living.length / 2) : 0;

    return Object.fromEntries(
        living.map((player, index) => [player.id, (index + living.length - viewer + offset) % living.length]),
    );
}
