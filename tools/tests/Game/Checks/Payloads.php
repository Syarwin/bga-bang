<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

/** What one request sends to the clients: types they know, texts they can fill in, not more than BGA takes. */
final class Payloads
{
    /** Every notification of one request together, in bytes: BGA aborts the request past it. */
    public const REQUEST_LIMIT = 128 * 1024;

    /** What the client has a `notif_…` for. */
    private const GAME_TYPES = [
        'cardLost', 'cardLostToDeck', 'cardPlayed', 'cardsGained', 'characterChosen', 'characterCopied', 'debug', 'flipCard',
        'newEvent', 'greenCardsReady', 'playerEliminated', 'playerUnconscious', 'reshuffle', 'showMessage', 'updateDistances', 'updateHP', 'updateHand',
        'updateOptions', 'updatePlayers', 'updatePlayersRoles', 'studioReload',
    ];

    /** What BGA's own client handles. */
    private const FRAMEWORK_TYPES = ['gameStateChange', 'gameStateMultipleActiveUpdate', 'message'];

    /** The client's `format_string_recursive()` fills it in. */
    private const FILLED_IN_LOGS = ['You'];

    /** BGA's client fills them in where a state is described. */
    private const FILLED_IN_STATES = ['you', 'actplayer'];

    /** $notifications: one request's */
    public static function failures(array $notifications): array
    {
        $failures = [];
        $total = 0;
        foreach ($notifications as $i => $n) {
            $where = "notification {$i} ({$n['type']})";
            if (!in_array($n['type'], [...self::GAME_TYPES, ...self::FRAMEWORK_TYPES], true)) {
                $failures[] = "N1: {$where}: a type no client handles";
            }
            $json = json_encode(['type' => $n['type'], 'log' => $n['log'], 'args' => $n['args']], JSON_THROW_ON_ERROR);
            $total += strlen($json);

            $args = json_decode($json, true)['args'];
            // The client shows `msgYou` in place of a log, never without one
            $texts = ['log' => $n['log'], 'msgYou' => $n['log'] === '' ? '' : $args['msgYou'] ?? ''];
            $filledIn = self::FILLED_IN_LOGS;
            if ($n['type'] === 'gameStateChange') {
                $args = $args['args'] ?? [];
                $texts = ['msgActive' => $args['msgActive'] ?? '', 'msgInactive' => $args['msgInactive'] ?? ''];
                $filledIn = self::FILLED_IN_STATES;
            }
            array_push($failures, ...self::holes($texts, $args, $filledIn, $where));
        }
        if ($total > self::REQUEST_LIMIT) {
            $failures[] = sprintf("N3: the request sent %.1f KB, over BGA's %d KB", $total / 1024, self::REQUEST_LIMIT / 1024);
        }

        return $failures;
    }

    /** Also in the lines inside an argument, which the client fills in the same way */
    private static function holes(array $texts, array $args, array $filledIn, string $where): array
    {
        $failures = [];
        foreach ($texts as $name => $text) {
            foreach (self::placeholders($text) as $placeholder) {
                if (!isset($args[$placeholder]) && !in_array($placeholder, $filledIn, true)) {
                    $failures[] = "N2: {$where}: nothing for \${{$placeholder}} in {$name} '{$text}'";
                }
            }
        }
        foreach ($args as $name => $line) {
            if (isset($line['log'], $line['args'])) {
                $inner = ['log' => $line['log'], 'msgYou' => $line['args']['msgYou'] ?? ''];
                array_push($failures, ...self::holes($inner, $line['args'], $filledIn, "{$where}, {$name}"));
            }
        }

        return $failures;
    }

    private static function placeholders(string $text): array
    {
        preg_match_all('/\$\{(\w+)}/', $text, $matches);

        return $matches[1];
    }
}
