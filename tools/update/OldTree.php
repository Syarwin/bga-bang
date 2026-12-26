<?php
declare(strict_types=1);

namespace BgaTools\Update;

/** The code tables are parked with: a commit unpacked into cache/, apart from the working copy. */
final class OldTree
{
    /** What production ran before this plan: version 261201-1701. */
    public const COMMIT = '7c7f14f';

    public const VERSION = 2612011701;

    /** The harness reads `.jsonc` metadata; this commit turned the old PHP files into it, value for value. */
    private const METADATA_COMMIT = '94573af';

    private const METADATA = ['gameinfos', 'gameoptions', 'gamepreferences', 'stats'];

    public static function cache(): string
    {
        return __DIR__ . '/cache';
    }

    public static function unpack(string $root): string
    {
        $tree = self::cache() . '/' . self::COMMIT;
        if (is_dir($tree)) {
            return $tree;
        }
        $partial = "{$tree}.partial";
        self::run('rm -rf ' . escapeshellarg($partial));
        mkdir($partial, 0777, true);

        $git = 'git -C ' . escapeshellarg($root);
        $tar = escapeshellarg("{$partial}.tar");
        self::run("{$git} archive -o {$tar} " . self::COMMIT . " -- . ':(exclude)img' ':(exclude)misc'");
        self::run("tar -x -f {$tar} -C " . escapeshellarg($partial));
        unlink("{$partial}.tar");
        foreach (self::METADATA as $name) {
            self::run("{$git} show " . self::METADATA_COMMIT . ":{$name}.jsonc > " . escapeshellarg("{$partial}/{$name}.jsonc"));
        }
        rename($partial, $tree);

        return $tree;
    }

    private static function run(string $command): void
    {
        passthru($command, $status);
        if ($status !== 0) {
            throw new \RuntimeException("Failed ({$status}): {$command}");
        }
    }
}
