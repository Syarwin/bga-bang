<?php
declare(strict_types=1);

namespace BgaTools\Client;

/**
 * One capture of BGA's client, `tools/bga-client/cache/<release>/`, written by
 * capture.mjs (see there for its layout). Its `capture.json` stamp says which
 * Studio table it came from: the client checks every private packet against
 * that table id, so the local table keeps it.
 */
final class Capture
{
    private function __construct(
        public readonly string $dir,
        public readonly string $release,
        public readonly int $tableId,
        /** The game the capture's table was of: its name is replaced by ours in the page ({@see Shell}) */
        public readonly string $game,
    ) {}

    /** `$release`, or the newest capture in `$cacheDir` (release names sort by date). */
    public static function load(string $cacheDir, ?string $release = null): self
    {
        if ($release === null) {
            $stamps = glob("{$cacheDir}/[0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9]/capture.json") ?: [];
            rsort($stamps);
            $release = isset($stamps[0]) ? basename(dirname($stamps[0])) : throw new \RuntimeException(
                "No capture in {$cacheDir}: run `npm run capture` in tools/bga-client",
            );
        }
        $dir   = "{$cacheDir}/{$release}";
        $stamp = json_decode((string) @file_get_contents("{$dir}/capture.json"), true)
            ?? throw new \RuntimeException("No capture.json in {$dir}");

        preg_match('#/\d+/(\w+)\?table=#', (string) ($stamp['frameUrl'] ?? ''), $m);

        return new self($dir, $release, (int) $stamp['tableId'], $m[1] ?? throw new \RuntimeException("No game name in {$dir}/capture.json's frameUrl"));
    }
}
