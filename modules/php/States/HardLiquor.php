<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Rules\Zombie;

class HardLiquor extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_HARD_LIQUOR,
      type: StateType::ACTIVE_PLAYER,
      name: 'hardLiquor',
      description: clienttranslate('${actplayer} may skip his drawing phase 1 to regain 1 life point'),
      descriptionMyTurn: clienttranslate('${you} may skip his drawing phase 1 to regain 1 life point'),
    );
  }

  public function getArgs(): array
  {
    return [
      'options' => [
        clienttranslate('Skip drawing phase and regain 1 life point'), clienttranslate('Draw cards normally')
      ],
    ];
  }

  #[PossibleAction]
  public function actHardLiquorGainHP(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    Players::getActive()->gainLife();
    Rules::amendRules([RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 0]);
    Stack::finishState();
  }

  #[PossibleAction]
  public function actDeclineHardLiquor(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    Rules::amendRules($player->getPhaseOneRules($player->defaultCardsToDraw()));
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
