<?php
declare(strict_types=1);

/**
 * The update test: today's code on tables made by the code production ran before the plan. Run by hand, outside
 * `composer test`. Needs the harness's MySQL (tools/harness/start-db.sh).
 *
 *   composer update-test [-- <regex>]           every parked table (parked first if it isn't) on the working copy
 *   composer update-test -- --park [<regex>]    old code plays until its tables rest in every situation, and dumps them
 *
 * A table already parked is kept: delete tools/update/cache/parked/ to park afresh. Old and new code never share a PHP
 * process: each table is a process of its own, and the old page it is resumed with comes from one more.
 */

use BgaTools\Update\FirstMove;
use BgaTools\Update\OldHarness;
use BgaTools\Update\OldTree;
use BgaTools\Update\Park;
use BgaTools\Update\Resume;
use BgaTools\Update\Situations;

const WORKERS = 8;

$root = dirname(__DIR__);
foreach (['OldTree', 'OldHarness', 'Board', 'Situations', 'Park', 'Dump', 'FirstMove', 'Resume'] as $class) {
    require __DIR__ . "/update/{$class}.php";
}

putenv('HARNESS_TRACE=' . (getenv('HARNESS_TRACE') ?: '0'));
$schema = getenv('HARNESS_DB_SCHEMA') ?: 'bga_harness_bang_upd';
putenv("HARNESS_DB_SCHEMA={$schema}");
$tree = OldTree::unpack($root);
$arguments = array_slice($argv, 1);
$command = $arguments[0] ?? '';

if ($command === '--park-one') {
    OldHarness::boot($root, $tree);
    exit(Park::one($tree, $arguments[1]) ? 0 : 1);
}
if ($command === '--first-move') {
    OldHarness::boot($root, $tree);
    FirstMove::write($tree, $arguments[1], $arguments[2], $arguments[3]);
    exit(0);
}
if ($command === '--resume-one') {
    require $root . '/tools/harness/bootstrap.php';
    // The bot's moves and the old page's carry no client version
    define('BGA_ANY_CLIENT', true);
    // A failed assertion outside a test run needs PHPUnit's configuration to say what differs
    (new \PHPUnit\TextUI\Configuration\Builder())->build([]);
    $name = $arguments[1];
    exit(Resume::one($root, $name, "{$schema}_" . str_replace('-', '_', $name), $arguments[2] === 'to-the-end') ? 0 : 1);
}
$parkOnly = $command === '--park';
$pattern = ($parkOnly ? $arguments[1] ?? '' : $command);
if (str_starts_with($pattern, '-')) {
    fwrite(STDERR, "composer update-test [-- [--park] [<regex>]]\n");
    exit(2);
}

// Constants only: the list of situations is built from them
require $tree . '/modules/constants.inc.php';
$all = array_keys(Situations::all());
$names = array_values(preg_grep("~{$pattern}~", $all));
if ($names === []) {
    fwrite(STDERR, "No situation matches {$pattern}\n");
    exit(2);
}

/**
 * @param array<string, list<string>> $jobs name => arguments of this script
 * @return list<string> the names that failed
 */
function runAll(array $jobs): array
{
    $running = [];
    $failed = [];
    while ($jobs !== [] || $running !== []) {
        while ($jobs !== [] && count($running) < WORKERS) {
            $name = array_key_first($jobs);
            $output = tmpfile();
            $process = proc_open([PHP_BINARY, __FILE__, ...$jobs[$name]], [1 => $output, 2 => $output], $pipes);
            $running[$name] = [$process, $output, microtime(true)];
            unset($jobs[$name]);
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
            printf("%-32s %3ds  %s\n", $name, microtime(true) - $started, trim(stream_get_contents($output)));
            if ($status['exitcode'] !== 0) {
                $failed[] = $name;
            }
        }
    }

    return $failed;
}

$parked = fn(string $name): bool => is_file(Park::dump($name) . '.json');
$waiting = array_values(array_filter($names, fn(string $name) => !$parked($name)));
printf("%d situations, %d already parked\n", count($names), count($names) - count($waiting));
$missing = runAll(array_combine($waiting, array_map(fn(string $name) => ['--park-one', $name], $waiting)));
if ($parkOnly || $missing !== []) {
    echo $missing === []
        ? "\nAll " . count($names) . " parked\n"
        : "\nNot parked: " . implode(', ', $missing) . "\n";
}
if ($parkOnly) {
    exit($missing === [] ? 0 : 1);
}

// The first table of each situation, whatever its players, is played to the end of its game
$toTheEnd = [];
foreach ($all as $name) {
    $toTheEnd[preg_replace('/-\d+p$/', '', $name)] ??= $name;
}
$jobs = [];
foreach (array_diff($names, $missing) as $name) {
    $jobs[$name] = ['--resume-one', $name, in_array($name, $toTheEnd, true) ? 'to-the-end' : 'a-while'];
}
echo "\n";
$failed = runAll($jobs);

foreach ($failed as $name) {
    echo "\n{$name}: " . Park::dump($name) . "\n    HARNESS_KEEP_DB=1 HARNESS_TRACE=1 composer update-test -- '^{$name}$'";
}
printf("\n%d of %d tables went on\n", count($jobs) - count($failed), count($names));
exit($failed === [] && $missing === [] ? 0 : 1);
