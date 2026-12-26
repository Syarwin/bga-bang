<?php
declare(strict_types=1);

namespace BgaTools\Bot;

/**
 * What the bot keeps in `tools/bot-runs/` (gitignored): `runs.jsonl`, one line
 * per game, and `failures/`, one file per failed game. On the farm the server
 * writes both, from {@see entry()}.
 *
 * A seed replays the same game only on the same code, so every game is filed
 * under the code it ran on: the commit, plus a hash of what is not committed.
 *
 * `$game` is always the game's own fields (`['players' => 3]`), whatever they are.
 */
final class BotRuns
{
    private static ?string $code = null;

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** `BOT_RUNS_DIR` moves it: for tests, and to debug a game without logging it. */
    public static function dir(): string
    {
        return getenv('BOT_RUNS_DIR') ?: self::root() . '/tools/bot-runs';
    }

    /**
     * While this file is there, a run on this computer ends early: games stop at
     * their next move and the rest are skipped, so ParaTest still writes its coverage.
     */
    public static function stopFile(): string
    {
        return self::dir() . '/stop';
    }

    public static function stopRequested(): bool
    {
        clearstatcache(true, self::stopFile());

        return is_file(self::stopFile());
    }

    /** `BOT_CODE` names it on the farm, whose clients have no git repository. */
    public static function code(): string
    {
        if (getenv('BOT_CODE')) {
            return getenv('BOT_CODE');
        }
        if (self::$code === null) {
            $git         = 'cd ' . escapeshellarg(self::root()) . ' && git ';
            $commit      = trim((string) shell_exec("{$git}rev-parse --short=10 HEAD"));
            $uncommitted = shell_exec("{$git}diff HEAD") . shell_exec("{$git}ls-files -o --exclude-standard -z | xargs -0 git hash-object 2>/dev/null");
            self::$code  = $uncommitted === '' ? $commit : $commit . '+' . substr(sha1($uncommitted), 0, 8);
        }

        return self::$code;
    }

    /**
     * One game's line. `$failure` is the failure's full text; the line keeps its first line.
     *
     * @param string $name the game's name in the test, which names its failure's file
     * @param array<string, mixed> $game
     * @param array<string, mixed> $played what became of it: moves, round, end, ...
     * @return array<string, mixed>
     */
    public static function entry(string $name, array $game, int $seed, array $played, ?string $failure): array
    {
        return [
            'time'    => date('c'),
            'run'     => getenv('BOT_RUN') ?: null,
            'code'    => self::code(),
            ...$game,
            'seed'    => $seed,
            ...$played,
            'result'  => $failure === null ? 'pass' : 'fail',
            'failure' => $failure === null ? null : strtok($failure, "\n"),
            'file'    => $failure === null ? null : str_replace(self::root() . '/', '', self::failurePath($name)),
        ];
    }

    /** @param array<string, mixed> $entry from {@see entry()} */
    public static function record(string $name, array $entry, ?string $failure): void
    {
        if ($failure !== null) {
            self::ensureDir(dirname(self::failurePath($name)));
            file_put_contents(self::failurePath($name), $failure);
        }
        self::ensureDir(self::dir());
        file_put_contents(
            self::dir() . '/runs.jsonl',
            json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n",
            FILE_APPEND | LOCK_EX,
        );
    }

    /**
     * A line at a time: the log only grows (Robinson's is 111 MB).
     *
     * @return \Generator<int, array<string, mixed>> every game played (of one run, when named), oldest first
     */
    public static function each(?string $run = null): \Generator
    {
        $file = self::dir() . '/runs.jsonl';
        if (!is_file($file)) {
            return;
        }
        $handle = fopen($file, 'rb');
        while (($line = fgets($handle)) !== false) {
            $entry = json_decode($line, true);
            if (is_array($entry) && ($run === null || ($entry['run'] ?? null) === $run)) {
                yield $entry;
            }
        }
        fclose($handle);
    }

    /**
     * The games of {@see each()} in one list, without the counts: where a game logs them, they are most of a line.
     *
     * @return list<array<string, mixed>>
     */
    public static function games(?string $run = null): array
    {
        $games = [];
        foreach (self::each($run) as $entry) {
            unset($entry['cards'], $entry['characters'], $entry['events']);
            $games[] = $entry;
        }

        return $games;
    }

    /** @return list<int> `7`, `3,9`, `1-20`, or a mix (`1-3,7`) */
    public static function parseSeeds(string $spec): array
    {
        $seeds = [];
        foreach (explode(',', $spec) as $part) {
            if (preg_match('/^\s*(\d+)(?:-(\d+))?\s*$/', $part, $m) !== 1 || (int) ($m[2] ?? $m[1]) < (int) $m[1]) {
                throw new \InvalidArgumentException("BOT_SEEDS='{$spec}': write 7, 1-20 or 3,9 (new:20 only through Composer)");
            }
            array_push($seeds, ...range((int) $m[1], (int) ($m[2] ?? $m[1])));
        }

        return $seeds;
    }

    /** @return list<int> the `$count` lowest seeds no game in the log has used, on any code */
    public static function newSeeds(int $count): array
    {
        $played = [];
        foreach (self::each() as $entry) {
            $played[$entry['seed']] = true;
        }
        $seeds = [];
        for ($seed = 1; count($seeds) < $count; $seed++) {
            if (!isset($played[$seed])) {
                $seeds[] = $seed;
            }
        }

        return $seeds;
    }

    /**
     * How to play the game again, alone. The farm reads the variables in front of the command.
     *
     * @param array<string, int> $knobs each knob => 1 when the game was picked for it, else 0
     */
    public static function replayCommand(string $name, int $seed, array $knobs): string
    {
        $env = implode('', array_map(fn(string $knob, int $on) => " {$knob}={$on}", array_keys($knobs), $knobs));

        return "BOT_SEEDS={$seed}{$env} composer bot-farm -- --only " . escapeshellarg('^' . preg_quote($name, '/') . '$');
    }

    private static function failurePath(string $name): string
    {
        return self::dir() . '/failures/' . trim((string) preg_replace('/[^\pL\pN]+/u', '-', $name), '-') . '-' . self::code() . '.txt';
    }

    /** Parallel workers may race to create it. */
    private static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}");
        }
    }
}
