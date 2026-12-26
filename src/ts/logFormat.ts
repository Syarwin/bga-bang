import type { Model } from './model.js';
import { logCardName } from './symbols.js';

function coloredSpan(player: BangPlayer, text: string): string {
    const background = player.color_back ? `background-color:#${player.color_back};` : '';
    return `<span style="font-weight:bold;color:#${player.color};${background}">${text}</span>`;
}

function coloredYou(model: Model): string {
    const you = __('lang_mainsite', 'You');
    const player = model.gamedatas.players[model.playerId];
    return player ? coloredSpan(player, you) : you;
}

function coloredPlayerName(model: Model, name: string): string {
    const player = model.players().find((candidate) => candidate.name === name);
    if (!player) return `<!--PNS--><span class="playername">${name}</span><!--PNE-->`;

    const background = player.color_back ? `background-color:#${player.color_back};` : '';
    return `<!--PNS--><span class="playername" style="color:#${player.color};${background}">${name}</span><!--PNE-->`;
}

/** For bgaFormatText: "You" in one's own lines, coloured names and card suits */
export function formatLog(model: Model, log: string, args: any): { log: string; args: any } {
    try {
        if (log && args && !args.processed) {
            args.processed = true;
            if (args.msgYou && args.player_id === model.playerId) log = args.msgYou;
            if (args.msgPrivate) log = args.msgPrivate;

            Object.keys(args)
                .filter((key) => key.startsWith('player_name'))
                .forEach((key) => {
                    args[key] = coloredPlayerName(model, args[key]);
                });
            args.You = coloredYou(model);

            const colorOverride: string = args.event?.colorOverride || '';
            if (args.card_name && args.card) {
                args.card_name = logCardName(_(args.card_name), args.card, colorOverride);
            }
            if (args.target_card_name && args.target_card) {
                args.target_card_name = logCardName(_(args.target_card_name), args.target_card, colorOverride);
            }
        }
    } catch (e) {
        console.error(log, args, 'Exception thrown', (e as Error).stack);
    }

    return { log, args };
}
