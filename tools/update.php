<?php
declare(strict_types=1);

/**
 * The update test: today's code on tables made by the code production ran before the plan. Run by hand, outside
 * `composer test`. Needs the harness's MySQL (tools/harness/start-db.sh).
 *
 *   composer update-test -- --spike    old code plays on the harness, and today's code opens its tables
 *
 * Old and new code never share a PHP process: each step is a process of its own.
 */

use BgaTools\Update\OldTree;

$root = dirname(__DIR__);
require __DIR__ . '/update/OldTree.php';

if (array_slice($argv, 1) !== ['--spike']) {
    fwrite(STDERR, "composer update-test -- --spike\n");
    exit(2);
}

putenv('HARNESS_TRACE=0');
putenv('HARNESS_DB_SCHEMA=' . (getenv('HARNESS_DB_SCHEMA') ?: 'bga_harness_bang_upd'));
$tree = OldTree::unpack($root);

/** @param list<string> $args */
$php = function (string $script, array $args) use ($root): bool {
    $command = [PHP_BINARY, "{$root}/tools/update/{$script}", ...$args];
    passthru(implode(' ', array_map('escapeshellarg', $command)), $status);

    return $status === 0;
};

// Option 110: characters; 111: events (1111 base, 1112 High Noon, 1113 A Fistful of Cards, 1114 both, 1115 one of them)
$failed = [];
foreach ([4, 7] as $players) {
    foreach ([1111, 1112, 1113, 1114, 1115] as $events) {
        $name = "{$players}p-{$events}";
        echo "{$name}\n";
        $dump = OldTree::cache() . "/spike/{$name}.sql";
        $options = [110 => $players === 7 ? 1102 : 1101, 111 => $events];
        if (!$php('spike-old.php', [$tree, (string) $players, json_encode($options), $dump]) || !$php('spike-open.php', [$dump])) {
            $failed[] = $name;
        }
    }
}
echo $failed === [] ? "\nSpike: go\n" : "\nSpike: failed for " . implode(', ', $failed) . "\n";
exit($failed === [] ? 0 : 1);
