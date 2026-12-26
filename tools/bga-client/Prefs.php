<?php
declare(strict_types=1);

namespace BgaTools\Client;

use BgaTools\Harness\Jsonc;

/**
 * Each local player's preferences, kept as BGA keeps a user's: across page
 * loads and tables, in `tools/bga-client/cache/prefs.json` (never committed).
 * Game preferences (gamepreferences.jsonc) are keyed by their numeric id,
 * BGA's global ones (`logsSecondColumn`, ...) by their name; a value never
 * set is the page's default.
 */
final class Prefs
{
    public function __construct(private readonly string $file) {}

    /** @return array<int|string, int> */
    public function of(int $playerId): array
    {
        return $this->all()[$playerId] ?? [];
    }

    public function set(int $playerId, int|string $id, int $value): void
    {
        $fh = fopen($this->file, 'c+') ?: throw new \RuntimeException("Cannot open {$this->file}");
        flock($fh, LOCK_EX);
        $all                  = json_decode(stream_get_contents($fh) ?: '[]', true) ?: [];
        $all[$playerId][$id]  = $value;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($all, JSON_PRETTY_PRINT));
        flock($fh, LOCK_UN);
        fclose($fh);
    }

    /** `[playerId => [prefId => value]]`, numeric ids only: what the game reads at setup. */
    public function gamePrefs(array $playerIds): array
    {
        $out = [];
        foreach ($playerIds as $pid) {
            $out[$pid] = array_filter($this->of($pid), fn($id) => is_int($id), ARRAY_FILTER_USE_KEY);
        }

        return $out;
    }

    /** Whether changing game preference `$id` reloads the page (gamepreferences.jsonc `needReload`). */
    public static function needsReload(string $gameDir, int $id): bool
    {
        try {
            return (bool) (Jsonc::game($gameDir, 'gamepreferences')[(string) $id]['needReload'] ?? false);
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function all(): array
    {
        return is_file($this->file) ? (json_decode((string) file_get_contents($this->file), true) ?: []) : [];
    }
}
