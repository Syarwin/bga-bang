<?php
/**
 * The spike's first process: a table played on old code to its 100th move, then dumped.
 *
 *   php tools/update/spike-old.php <tree> <players> <options as JSON> <dump>
 */
declare(strict_types=1);

use BgaTools\Harness\Db;
use BgaTools\Tests\Game\RandomPlayer;
use BgaTools\Update\Dump;
use BgaTools\Update\OldHarness;

const MOVES = 100;
const SEEDS = 30;

[, $tree, $players, $options, $dump] = $argv;
$root = dirname(__DIR__, 2);
require __DIR__ . '/OldHarness.php';
require __DIR__ . '/Dump.php';
OldHarness::boot($root, $tree);

$warnings = [];
set_error_handler(function (int $level, string $message, string $file, int $line) use (&$warnings, $tree): bool {
    if ((error_reporting() & $level) !== 0) {
        $key = "{$message} at " . str_replace("{$tree}/", '', $file) . ":{$line}";
        $warnings[$key] = ($warnings[$key] ?? 0) + 1;
    }

    return true;
});

$seats = range(2001, 2000 + (int) $players);
for ($seed = 1; $seed <= SEEDS; $seed++) {
    $h = OldHarness::open($tree);
    $bot = new RandomPlayer($seed);
    $moves = 0;
    $last = 'setup';
    try {
        $h->createTable($seats, json_decode($options, true), $seed);
        while ($moves < MOVES && $h->stateId() !== ST_GAME_END) {
            $stateId = $h->stateId();
            $active = $h->read(fn($game) => array_map('intval', $game->gamestate->getActivePlayerList()));
            $last = "the page in state {$stateId}";
            $move = $bot->next($stateId, $active, $h->loadPage(...));
            $last = "{$move['player']} [{$stateId}] {$move['action']} " . json_encode($move['args']);
            OldHarness::act($h, $move['player'], $move['action'], $move['args']);
            $moves++;
        }
    } catch (\Throwable $e) {
        $at = str_replace("{$tree}/", '', $e->getFile()) . ':' . $e->getLine();
        echo "  seed {$seed}, move {$moves}, {$last}\n    " . $e::class . ": {$e->getMessage()} ({$at})\n";
        $h->dropTable();
        continue;
    }
    if ($moves < MOVES || $h->stateId() === ST_GAME_END) {
        $h->dropTable();
        continue;
    }

    Dump::save($dump);
    file_put_contents("{$dump}.json", json_encode([
        'seed' => $seed,
        'players' => $seats,
        'options' => json_decode($options, true),
        'state' => $h->stateId(),
        'active' => Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2'),
    ], JSON_PRETTY_PRINT));
    echo "  parked: seed {$seed}, {$moves} moves, state {$h->stateId()}\n";
    foreach ($warnings as $warning => $times) {
        echo "  warning x{$times}: {$warning}\n";
    }
    $h->dropTable();
    exit(0);
}
echo '  no seed of ' . SEEDS . ' got to move ' . MOVES . "\n";
exit(1);
