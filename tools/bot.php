<?php
declare(strict_types=1);

/**
 * The random-play bot (RandomPlayTest): plays it on the farm, reads its log.
 *
 *   composer bot-farm                        seed 1, on the farm's computers
 *   BOT_SEEDS=1-20 composer bot-farm         seeds 1 to 20 (also `7`, `3,9`)
 *   BOT_SEEDS=new:20 composer bot-farm       20 seeds the farm has never played
 *   composer bot-farm -- --only '^3p'        extra arguments go to `farm run` (`farm --help`)
 *   composer bot-report                      every game in the log, by code
 *   BOT_SEEDS=1-5 composer bot-coverage      plays here, with code coverage (BotCoverage)
 *
 * The farm is ~/BGA/bga-botfarm. Its server writes each game into tools/bot-runs/
 * (gitignored) as it comes in. No game code here: what differs is in botfarm.json.
 */

use BgaTools\Bot\BotCoverage;
use BgaTools\Bot\BotRuns;
use BgaTools\Bot\Share;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

/** What a game may log as name => how often, and under how many of them over all games a name is listed. */
const COUNTED = ['cards', 'characters', 'events'];
const RARE    = 20;

$args     = array_slice($argv, 1);
$mode     = array_shift($args);
$manifest = json_decode((string) file_get_contents($root . '/botfarm.json'), true, flags: JSON_THROW_ON_ERROR);

try {
    exit(match ($mode) {
        '--farm'     => farm($root, $manifest, $args),
        '--report'   => report(BotRuns::games()),
        '--coverage' => coverage($root, $manifest, $args),
        default      => throw new \InvalidArgumentException('composer bot-farm, bot-report or bot-coverage: see the top of tools/bot.php'),
    });
} catch (\InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

/**
 * `farm run`: the working tree as it is now, the seeds of `BOT_SEEDS`, and those
 * variables of botfarm.json's `env_allowed` that are set here.
 *
 * @param list<string> $args for `farm run`
 */
function farm(string $root, array $manifest, array $args): int
{
    Share::checkAll();
    $farm = dirname($root) . '/bga-botfarm/bin/farm';
    if (!is_file($farm)) {
        throw new \InvalidArgumentException("No farm at {$farm}: bga-botfarm must sit next to this repository");
    }
    $command = [PHP_BINARY, $farm, 'run', $manifest['name'], '--seeds', getenv('BOT_SEEDS') ?: '1'];
    foreach ($manifest['bot']['env_allowed'] as $name) {
        if ((string) getenv($name) !== '') {
            array_push($command, '--env', "{$name}=" . getenv($name));
        }
    }
    passthru(implode(' ', array_map('escapeshellarg', [...$command, ...$args])), $status);

    return $status;
}

/** @param list<string> $args for ParaTest */
function coverage(string $root, array $manifest, array $args): int
{
    if (BotCoverage::driver() === null) {
        throw new \InvalidArgumentException('No coverage driver: load pcov or Xdebug');
    }
    Share::checkAll();
    // `new:N` is resolved here, once: each ParaTest worker builds the test list again, while the log grows
    $seeds  = getenv('BOT_SEEDS') ?: '1';
    $parsed = preg_match('/^new:(\d+)$/', $seeds, $m) === 1 ? BotRuns::newSeeds((int) $m[1]) : BotRuns::parseSeeds($seeds);
    $run    = getenv('BOT_RUN') ?: date('Ymd-His');
    if (is_file(BotRuns::stopFile())) {
        unlink(BotRuns::stopFile()); // left by the stop of an earlier run
    }
    putenv('BOT_SEEDS=' . compactSeeds($parsed));
    putenv("BOT_RUN={$run}");
    putenv('XDEBUG_MODE=' . (BotCoverage::driver() === 'xdebug' ? 'coverage' : 'off'));
    // A schema apart from the tests', so a bot run and `composer test` can share the server
    foreach (['HARNESS_TRACE' => '0', 'HARNESS_DB_SCHEMA' => $manifest['bot']['schema_prefix']] as $name => $default) {
        if (getenv($name) === false) {
            putenv("{$name}={$default}");
        }
    }
    // A new worker every 20 games, unless asked otherwise: a worker's memory only grows
    if (preg_grep('/^(-m|--max-batch-size)(=|$)/', $args) === []) {
        $args = ['--max-batch-size=20', ...$args];
    }

    printf("Run %s on code %s, seeds %s, coverage with %s\n\n", $run, BotRuns::code(), compactSeeds($parsed), BotCoverage::driver());
    passthru(sprintf(
        'cd %s && %s vendor/bin/paratest -c tools/tests/phpunit.xml --functional --group bot %s',
        escapeshellarg($root),
        escapeshellarg(PHP_BINARY),
        implode(' ', array_map('escapeshellarg', [...BotCoverage::paratestArgs($run), ...$args])),
    ), $status);

    echo "\n";
    report(BotRuns::games($run));
    $never = BotCoverage::writeNeverRun($run);
    echo $never === null
        ? "\nNo coverage written: the run stopped before the end\n"
        : sprintf("\nCoverage: %s/html/index.html\nWhat never ran: %s\n", BotCoverage::dir($run), $never);

    return $status;
}

/** @return list<string> a line for each of {@see COUNTED} with something rare on that code */
function rare(string $code): array
{
    $sums = [];
    foreach (BotRuns::each() as $entry) {
        if ((string) $entry['code'] !== $code) {
            continue;
        }
        foreach (COUNTED as $key) {
            foreach ($entry[$key] ?? [] as $name => $times) {
                $sums[$key][$name] = ($sums[$key][$name] ?? 0) + $times;
            }
        }
    }
    $lines = [];
    foreach ($sums as $key => $names) {
        $rare = array_filter($names, fn(int $times) => $times < RARE);
        if ($rare !== []) {
            asort($rare);
            $listed  = implode(', ', array_map(fn(string $name, int $times) => "{$name} {$times}", array_map(strval(...), array_keys($rare)), $rare));
            $lines[] = sprintf('%s under %d: %s', $key, RARE, $listed);
        }
    }

    return $lines;
}

/**
 * Per code, newest last: games, seeds, rounds and end reasons, overall, per kind
 * of game and per knob, then each failure with its file.
 *
 * @param list<array<string, mixed>> $entries
 */
function report(array $entries): int
{
    if ($entries === []) {
        echo "No games in the log.\n";

        return 0;
    }
    $byCode = [];
    foreach ($entries as $entry) {
        $byCode[$entry['code']][] = $entry;
    }
    foreach ($byCode as $code => $games) {
        $failed = array_filter($games, fn(array $e) => $e['result'] === 'fail');
        printf(
            "Code %s%s: %d games, seeds %s, %d failed\n  %s\n",
            $code,
            (string) $code === BotRuns::code() ? ' (current)' : '',
            count($games),
            compactSeeds(array_column($games, 'seed')),
            count($failed),
            summary($games),
        );
        $kinds = [];
        foreach ($games as $entry) {
            $kinds[kind($entry)][] = $entry;
        }
        ksort($kinds, SORT_NATURAL);
        $knobs = [
            "can't lose" => array_filter($games, fn(array $e) => $e['cantLose'] ?? false),
            'branches'   => array_filter($games, fn(array $e) => isset($e['branch'])),
            'a quitter'  => array_filter($games, fn(array $e) => $e['quit'] ?? false),
        ];
        foreach ([...$kinds, ...array_filter($knobs)] as $kind => $of) {
            printf("    %s: %s\n", $kind, summary($of));
        }
        foreach (rare((string) $code) as $line) {
            echo "  {$line}\n";
        }
        foreach ($failed as $entry) {
            printf("  %s\n    %s\n", $entry['failure'], $entry['file']);
        }
    }

    return 0;
}

/** `players 3, variant coop`: the game's own fields, which {@see BotRuns::entry()} puts between the code and the seed. */
function kind(array $entry): string
{
    $keys   = array_keys($entry);
    $from   = array_search('code', $keys, true) + 1;
    $fields = array_slice($entry, $from, array_search('seed', $keys, true) - $from);

    return implode(', ', array_map(fn(string $key, mixed $value) => "{$key} " . (is_scalar($value) ? $value : json_encode($value)), array_keys($fields), $fields));
}

/** @param non-empty-array<array<string, mixed>> $games */
function summary(array $games): string
{
    $moves = array_column($games, 'moves');
    sort($moves);

    return sprintf('%d games, median %d moves; rounds %s; %s', count($games), $moves[intdiv(count($moves), 2)], tally($games, 'round'), tally($games, 'end'));
}

/** `1 ×12, 2 ×40`: how many games have each value of `$key`, numbers in order. */
function tally(array $games, string $key): string
{
    $counts = array_count_values(array_map(fn(array $e) => (string) ($e[$key] ?? '-'), $games));
    ksort($counts, SORT_NATURAL);

    return implode(', ', array_map(fn(int|string $value, int $n) => "{$value} ×{$n}", array_keys($counts), $counts));
}

/** `1-3,7`. @param list<int> $seeds */
function compactSeeds(array $seeds): string
{
    $seeds = array_values(array_unique($seeds));
    sort($seeds);
    $parts = [];
    for ($i = 0; $i < count($seeds); $i = $j) {
        for ($j = $i + 1; $j < count($seeds) && $seeds[$j] === $seeds[$j - 1] + 1; $j++) {
        }
        $parts[] = $j - 1 > $i ? "{$seeds[$i]}-{$seeds[$j - 1]}" : (string) $seeds[$i];
    }

    return implode(',', $parts);
}
