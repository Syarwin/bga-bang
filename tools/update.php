<?php
declare(strict_types=1);

/**
 * The update test: today's code on tables made by the code production ran before the plan. Run by hand, outside
 * `composer test`. Needs the harness's MySQL (tools/harness/start-db.sh).
 *
 *   composer update-test -- --park [<regex>]    old code plays until its tables rest in every situation, and dumps them
 *
 * A table already parked is kept: delete tools/update/cache/parked/ to park afresh. Old and new code never share a PHP
 * process: each table is a process of its own.
 */

use BgaTools\Update\OldHarness;
use BgaTools\Update\OldTree;
use BgaTools\Update\Park;
use BgaTools\Update\Situations;

const WORKERS = 8;

$root = dirname(__DIR__);
foreach (['OldTree', 'OldHarness', 'Board', 'Situations', 'Park', 'Dump'] as $class) {
    require __DIR__ . "/update/{$class}.php";
}

putenv('HARNESS_TRACE=0');
putenv('HARNESS_DB_SCHEMA=' . (getenv('HARNESS_DB_SCHEMA') ?: 'bga_harness_bang_upd'));
$tree = OldTree::unpack($root);
[$command, $argument] = array_slice($argv, 1) + [null, null];

if ($command === '--park-one') {
    OldHarness::boot($root, $tree);
    exit(Park::one($tree, $argument) ? 0 : 1);
}
if ($command !== '--park') {
    fwrite(STDERR, "composer update-test -- --park [<regex>]\n");
    exit(2);
}

// Constants only: the list of situations is built from them
require $tree . '/modules/constants.inc.php';
$names = preg_grep('~' . ($argument ?? '') . '~', array_keys(Situations::all()));
$waiting = array_values(array_filter($names, fn(string $name) => !is_file(Park::dump($name) . '.json')));
printf("%d situations, %d already parked\n", count($names), count($names) - count($waiting));

$running = [];
$missing = [];
while ($waiting !== [] || $running !== []) {
    while ($waiting !== [] && count($running) < WORKERS) {
        $name = array_shift($waiting);
        $output = tmpfile();
        $process = proc_open([PHP_BINARY, __FILE__, '--park-one', $name], [1 => $output, 2 => $output], $pipes);
        $running[$name] = [$process, $output, microtime(true)];
    }
    usleep(100_000);
    foreach ($running as $name => [$process, $output, $started]) {
        $status = proc_get_status($process);
        if ($status['running']) {
            continue;
        }
        proc_close($process);
        unset($running[$name]);
        rewind($output);
        printf("%-32s %s (%ds)\n", $name, trim(stream_get_contents($output)), microtime(true) - $started);
        if ($status['exitcode'] !== 0) {
            $missing[] = $name;
        }
    }
}
echo $missing === []
    ? "\nAll " . count($names) . " parked\n"
    : "\nNot parked: " . implode(', ', $missing) . "\n";
exit($missing === [] ? 0 : 1);
