<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame;

use Bga\GameFramework\Table;
use BgaTools\FixtureGame\States\Start;

/**
 * A made-up game for the harness's own tests: each state and action exists to
 * exercise one framework behaviour. What happened is written to the `trace`
 * global ({@see Trace}), so a test reads it back after the request.
 */
class Game extends Table
{
    /** Counts constructions; reset to 0 before every request. */
    public static int $constructed = 0;

    private static self $instance;

    public static function get(): self
    {
        return self::$instance;
    }

    public function __construct()
    {
        parent::__construct();
        self::$instance = $this;
        self::$constructed++;
    }

    protected function setupNewGame($players, $options = [])
    {
        $colors = $this->getGameinfos()['player_colors'];
        foreach ($players as $id => $player) {
            self::DbQuery(sprintf(
                "INSERT INTO `player` (`player_id`, `player_color`, `player_canal`, `player_name`, `player_avatar`) VALUES (%d, '%s', '%s', '%s', '%s')",
                $id,
                array_shift($colors),
                $player['player_canal'],
                self::escapeStringForDB($player['player_name']),
                $player['player_avatar'],
            ));
        }
        $this->reloadPlayersBasicInfos();
        $this->bga->tableStats->init('turns', 0);
        $this->bga->globals->set('option100', $this->bga->tableOptions->get(100));
        $this->bga->globals->set('option101', $this->bga->tableOptions->get(101));
        $this->activeNextPlayer();

        return Start::class;
    }

    /** Protected, as the framework allows: the harness must still reach it. */
    protected function getAllDatas(int $currentPlayerId): array
    {
        return ['me' => $currentPlayerId];
    }

    public function getGameProgression()
    {
        return 0;
    }

    public function debug_setFlag(string $name, int $value): void
    {
        $this->bga->globals->set($name, $value);
    }
}
