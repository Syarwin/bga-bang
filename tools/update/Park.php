<?php
declare(strict_types=1);

namespace BgaTools\Update;

use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\RandomPlayer;

/** The bot plays the old code until a table rests in the situation; its database is then dumped. */
final class Park
{
    /** A state few tables of four reach, after an event that has to be revealed first, takes some games. */
    private const SEEDS = 1000;

    private const MOVES_OF_A_GAME = 600;

    public static function dump(string $name): string
    {
        return OldTree::cache() . '/parked/' . OldTree::COMMIT . "/{$name}.sql";
    }

    /** @return array{situation: string, seed: int, players: list<int>, options: array<int, int>, state: int, active: int} */
    public static function side(string $name): array
    {
        return json_decode(file_get_contents(self::dump($name) . '.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return bool false: no seed got there */
    public static function one(string $tree, string $name): bool
    {
        $situation = Situations::all()[$name];
        $seats = Board::seats($situation['players']);
        $board = new Board();
        $errors = [];
        $warnings = [];
        set_error_handler(function (int $level, string $message, string $file, int $line) use (&$warnings, $tree): bool {
            if ((error_reporting() & $level) !== 0) {
                $warnings["{$message} at " . str_replace("{$tree}/", '', $file) . ":{$line}"] = true;
            }

            return true;
        });

        for ($seed = 1; $seed <= self::SEEDS; $seed++) {
            $h = OldHarness::open($tree);
            try {
                $moves = self::playUntil($h, $board, $situation, $seats, $seed);
                if ($moves !== null) {
                    self::save($name, $h, $board, $situation['options'], $seats, $seed, $moves);
                    echo "seed {$seed}, {$moves} moves";
                    foreach (array_keys($warnings) as $warning) {
                        echo "\n    warning: {$warning}";
                    }

                    return true;
                }
            } catch (\Throwable $e) {
                $at = str_replace("{$tree}/", '', $e->getFile()) . ':' . $e->getLine();
                $errors[$e::class . ": {$e->getMessage()} ({$at})"][] = $seed;
            } finally {
                $h->dropTable();
                $h->release();
            }
        }
        echo 'no seed of ' . self::SEEDS . ' got there';
        foreach ($errors as $error => $seeds) {
            echo "\n    " . count($seeds) . "x, first seed {$seeds[0]}: {$error}";
        }

        return false;
    }

    /**
     * @param list<int> $seats
     * @return ?int the moves it took, null if the game ended or ran too long first
     */
    private static function playUntil(Harness $h, Board $board, array $situation, array $seats, int $seed): ?int
    {
        $bot = new RandomPlayer($seed, $situation['characters']);
        $h->createTable($seats, $situation['options'], $seed);
        $h->arrange(fn() => $situation['setup']($board));
        for ($moves = 0; $moves < self::MOVES_OF_A_GAME && $board->state() !== \ST_GAME_END; $moves++) {
            if ($situation['each'] !== null) {
                $h->arrange(fn() => $situation['each']($board, $moves));
            }
            if ($situation['at']($board, $moves)) {
                return $moves;
            }
            $active = $h->read(fn($game) => array_map('intval', $game->gamestate->getActivePlayerList()));
            $move = $bot->next($board->state(), $active, $h->loadPage(...));
            OldHarness::act($h, $move['player'], $move['action'], $move['args']);
        }

        return null;
    }

    private static function save(string $name, Harness $h, Board $board, array $options, array $seats, int $seed, int $moves): void
    {
        $dump = self::dump($name);
        Dump::save($dump);
        // Written last: a dump without it was cut short and is parked again
        file_put_contents("{$dump}.json", json_encode([
            'situation' => $name,
            'seed' => $seed,
            'moves' => $moves,
            'players' => $seats,
            'options' => $options,
            'state' => $board->state(),
            'active' => $board->activeId(),
        ], JSON_PRETTY_PRINT));
    }
}
