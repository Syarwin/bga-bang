<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\Types\JsonParam;
use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\UserException;
use BgaTools\FixtureGame\Game;
use BgaTools\FixtureGame\Trace;

/** Everyone active; each action exercises one framework behaviour. */
class Ask extends GameState
{
    /** Bumped by actStatic(); back to 0 before every request. */
    public static int $counter = 0;

    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 10, type: StateType::MULTIPLE_ACTIVE_PLAYER);
    }

    public function getArgs(): array
    {
        Trace::add('args');

        return ['n' => 7];
    }

    public function onEnteringState(array $args): void
    {
        Trace::add('enter Ask n=' . $args['n']);
        $this->game->gamestate->setAllPlayersMultiactive();
    }

    #[PossibleAction]
    public function actDone(int $currentPlayerId): void
    {
        $this->game->gamestate->setPlayerNonMultiactive($currentPlayerId, Finish::class);
    }

    #[PossibleAction]
    public function actEveryoneOff(): void
    {
        $this->game->gamestate->setPlayersMultiactive([], Finish::class, true);
    }

    #[PossibleAction]
    public function actFail(): void
    {
        $this->game->bga->globals->set('failed', true);
        $this->game->bga->notify->all('boom', 'Boom');
        throw new UserException('Refused');
    }

    #[PossibleAction]
    public function actStatic(): void
    {
        self::$counter++;
        $this->game->bga->globals->set('counter', self::$counter);
        $this->game->bga->globals->set('constructed', Game::$constructed);
    }

    #[PossibleAction]
    public function actEliminate(int $currentPlayerId): void
    {
        Game::DbQuery("UPDATE `player` SET `player_eliminated` = 1 WHERE `player_id` = {$currentPlayerId}");
        $before = $this->game->loadPlayersBasicInfos()[$currentPlayerId]['player_eliminated'];
        $this->game->reloadPlayersBasicInfos();
        $after = $this->game->loadPlayersBasicInfos()[$currentPlayerId]['player_eliminated'];
        $this->game->bga->globals->set('eliminated', [$before, $after]);
    }

    #[PossibleAction]
    public function actRoll(): void
    {
        $this->game->bga->globals->set('rolls', [bga_rand(1, 6), bga_rand(1, 6)]);
    }

    #[PossibleAction]
    public function actTyped(
        int $n,
        bool $flag,
        #[IntArrayParam] array $ids,
        #[StringParam(enum: ['a', 'b'])] string $letter,
        ?int $optional = null,
    ): void {
        $this->game->bga->globals->set('typed', ['n' => $n, 'flag' => $flag, 'ids' => $ids, 'letter' => $letter, 'optional' => $optional]);
    }

    #[PossibleAction]
    public function actJson(#[JsonParam] array $data): void
    {
        $this->game->bga->globals->set('json', $data);
    }

    /** Out of turn: any player, active or not. */
    #[PossibleAction]
    #[CheckAction(false)]
    public function actAnytime(int $currentPlayerId): void
    {
        $this->game->bga->globals->set('anytime', $currentPlayerId);
    }

    #[PossibleAction]
    public function actHandOver(): string
    {
        return HandOver::class;
    }

    #[PossibleAction]
    public function actWithArgs(int $n, array $args): void
    {
        $this->game->bga->globals->set('withArgs', [$n, $args]);
    }

    public function zombie(int $playerId): void
    {
        $this->game->gamestate->setPlayerNonMultiactive($playerId, Finish::class);
    }

    /** No #[PossibleAction]: a client cannot call it. */
    public function actHidden(): void {}
}
