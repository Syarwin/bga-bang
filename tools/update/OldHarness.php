<?php
declare(strict_types=1);

namespace BgaTools\Update;

use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;

/**
 * The old tree in this process, on today's harness. Once per process, and never beside today's code: both define the
 * same constants.
 */
final class OldHarness
{
    public static function boot(string $root, string $tree): void
    {
        require $root . '/vendor/autoload.php';
        require $root . '/tools/harness/framework.php';
        require __DIR__ . '/legacy.php';

        // The old files require their constants relative to the game's folder
        chdir($tree);
        require_once $tree . '/modules/constants.inc.php';
        require_once $tree . '/bang.game.php';
        require_once $tree . '/bang.action.php';
        require __DIR__ . '/OldGame.php';

        // Its `${var}` strings and the like are how it is, not news
        error_reporting(E_ALL & ~E_DEPRECATED);
        Db::connect(
            getenv('HARNESS_DB_HOST') ?: '127.0.0.1',
            (int) (getenv('HARNESS_DB_PORT') ?: 3307),
            getenv('HARNESS_DB_USER') ?: 'root',
            getenv('HARNESS_DB_PASSWORD') ?: 'root',
        );
    }

    public static function open(string $tree): Harness
    {
        $h = new Harness($tree, 'BANG');
        $h->cacheSetups = false;
        $h->keepNotifications = false;

        return $h;
    }

    /**
     * A request through `action_bang`, as the old client's `ajaxcall` makes it.
     *
     * @param array<string, mixed> $args
     */
    public static function act(Harness $h, int $playerId, string $action, array $args): void
    {
        $params = array_map(fn(mixed $value) => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, $args);
        $h->arrange(function (object $game) use ($action, $params): void {
            Db::query('UPDATE `global` SET `global_value` = `global_value` + 1 WHERE `global_id` = 3');
            $endpoint = new \action_bang();
            $endpoint->game = $game;
            $endpoint->params = $params;
            $endpoint->$action();
        }, $playerId);
    }
}
