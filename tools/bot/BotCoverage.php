<?php
declare(strict_types=1);

namespace BgaTools\Bot;

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\File;

/**
 * `composer bot-coverage`: a bot run on this computer with code coverage on
 * `modules/php`, in `tools/bot-runs/coverage/<run>/`: `html/`, the full report;
 * `coverage.php`, the raw data; `never-run.txt`, what the bot never reached.
 *
 * A card class that is a constructor alone runs as soon as the card is in a
 * deck, so code coverage can't tell which cards were used: a game that has such
 * cards logs them ({@see BotTestCase::logged()}, `cards`).
 *
 * Uses pcov when it is loaded, Xdebug otherwise (much slower).
 */
final class BotCoverage
{
    public static function dir(string $run): string
    {
        return BotRuns::dir() . "/coverage/{$run}";
    }

    /** `pcov` or `xdebug`, null when neither is loaded. */
    public static function driver(): ?string
    {
        return match (true) {
            extension_loaded('pcov')   => 'pcov',
            extension_loaded('xdebug') => 'xdebug',
            default                    => null,
        };
    }

    /**
     * What ParaTest needs to write `$run`'s reports. pcov's workers are told where
     * the code is: left to guess, pcov picks the repository's `src/`.
     *
     * @return list<string>
     */
    public static function paratestArgs(string $run): array
    {
        $args = ['--coverage-html', self::dir($run) . '/html', '--coverage-php', self::dir($run) . '/coverage.php'];
        if (self::driver() === 'pcov') {
            $args[] = "--passthru-php='-d' 'pcov.directory=" . BotRuns::root() . "/modules/php'";
        }

        return $args;
    }

    /**
     * @param iterable<array<string, mixed>> $games log entries
     * @return ?list<string> the cards no game used, null when the games don't log cards
     */
    public static function unusedCards(iterable $games): ?array
    {
        $used = null;
        foreach ($games as $game) {
            foreach ($game['cards'] ?? [] as $card => $times) {
                $used[$card] = ($used[$card] ?? 0) + $times;
            }
        }
        if ($used === null) {
            return null;
        }
        ksort($used);

        return array_map(strval(...), array_keys($used, 0, true));
    }

    /** Writes `never-run.txt` and returns its path, null when the run wrote no coverage. */
    public static function writeNeverRun(string $run): ?string
    {
        $file = self::dir($run) . '/coverage.php';
        if (!is_file($file)) {
            return null;
        }
        /** @var CodeCoverage $coverage */
        $coverage = require $file;
        $root     = BotRuns::root() . '/modules/php/';

        $methods = [];
        foreach ($coverage->getReport() as $node) {
            if (!$node instanceof File || !str_starts_with($node->pathAsString(), $root)) {
                continue;
            }
            foreach ([...array_values($node->classes()), ...array_values($node->traits())] as $type) {
                foreach ($type->methods as $method) {
                    if ($method->executableLines > 0 && $method->executedLines === 0) {
                        $methods[substr($node->pathAsString(), strlen($root))][] = $method->methodName;
                    }
                }
            }
        }
        ksort($methods);

        $lines = [sprintf('Run %s on code %s', $run, BotRuns::code()), ''];
        $cards = self::unusedCards(BotRuns::each($run));
        if ($cards !== null) {
            array_push($lines, sprintf('Cards never used (%d): %s', count($cards), implode(', ', $cards)), '');
        }
        $lines[] = sprintf('Methods that never ran (%d):', array_sum(array_map('count', $methods)));
        foreach ($methods as $path => $names) {
            $lines[] = "  {$path}: " . implode(', ', $names);
        }
        file_put_contents(self::dir($run) . '/never-run.txt', implode("\n", $lines) . "\n");

        return self::dir($run) . '/never-run.txt';
    }
}
