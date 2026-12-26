<?php
/**
 * The old game class with the legacy API it calls on itself. Named `BANG\Game` because the harness builds
 * `<namespace>\Game`. Loaded after `bang.game.php`.
 */
declare(strict_types=1);

namespace BANG;

use BgaTools\Harness\Db;
use BgaTools\Harness\GamestateMachine;
use BgaTools\Harness\Harness;

class OldGamestate extends \Bga\GameFramework\GamestateMachine
{
    public function state(): array
    {
        $state = $this->getCurrentMainState();

        return ['id' => $state->id, 'name' => $state->name, 'type' => $state->type->value, 'args' => $state->getArgs()];
    }

    public function state_id(): int
    {
        return $this->getCurrentMainStateId();
    }
}

class Game extends \bang
{
    public function __construct()
    {
        parent::__construct();
        $this->gamestate = new OldGamestate($this);
        $this->gamestate->loadStates();
    }

    public function notifyAllPlayers(string $type, string $log, array $args): void
    {
        $this->bga->notify->all($type, $log, $args);
    }

    public function notifyPlayer(int|string $playerId, string $type, string $log, array $args): void
    {
        $this->bga->notify->player((int) $playerId, $type, $log, $args);
    }

    /** Written directly: setup calls it before the players are in the table. */
    public function initStat(string $kind, string $name, int|float $value, int|string|null $playerId = null): void
    {
        $type = Harness::current()->statId($kind, $name);
        $player = $playerId === null ? 'NULL' : (int) $playerId;
        Db::query("INSERT INTO `stats` (`stats_type`, `stats_player_id`, `stats_value`) VALUES ({$type}, {$player}, {$value})");
    }

    public function setStat(int|float $value, string $name, int|string|null $playerId = null): void
    {
        $playerId === null
            ? $this->bga->tableStats->set($name, $value)
            : $this->bga->playerStats->set($name, $value, (int) $playerId);
    }

    public function incStat(int|float $delta, string $name, int|string|null $playerId = null): void
    {
        $playerId === null
            ? $this->bga->tableStats->inc($name, $delta)
            : $this->bga->playerStats->inc($name, $delta, (int) $playerId);
    }
}
