<?php
/**
 * The spike's second process: today's code opens what the old one parked.
 *
 *   php tools/update/spike-open.php <dump>
 */
declare(strict_types=1);

use Bga\Games\Bang\Game;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Validate;
use BgaTools\Update\Dump;
use BgaTools\Update\OldTree;

[, $dump] = $argv;
$root = dirname(__DIR__, 2);
require $root . '/tools/harness/bootstrap.php';
require __DIR__ . '/Dump.php';
require __DIR__ . '/OldTree.php';

$parked = json_decode(file_get_contents("{$dump}.json"), true);
$h = new Harness($root, 'Bga\\Games\\Bang');
Dump::load($dump, (new \ReflectionProperty($h, 'schema'))->getValue($h));
$h->attachTable();

$failures = [];
try {
    $h->arrange(fn(Game $game) => $game->upgradeTableDb(OldTree::VERSION));
    $active = Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
    if ($h->stateId() !== $parked['state'] || $active !== $parked['active']) {
        $failures[] = "parked in state {$parked['state']} with {$parked['active']}, opened in {$h->stateId()} with {$active}";
    }
    foreach ($parked['players'] as $playerId) {
        $h->loadPage($playerId);
    }
    array_push($failures, ...Validate::failures($h));
} catch (\Throwable $e) {
    $failures[] = $e::class . ": {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})";
}
$h->dropTable();

echo $failures === [] ? "  opens on today's code\n" : '  ' . implode("\n  ", $failures) . "\n";
exit($failures === [] ? 0 : 1);
