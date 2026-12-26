<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\Zombie;

class DrawCard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_ACTIVE_DRAW_CARD,
      type: StateType::ACTIVE_PLAYER,
      name: 'drawCard',
      description: clienttranslate('${actplayer} must choose where to draw the first card from'),
      descriptionMyTurn: clienttranslate('${you} must choose where to draw the first card from'),
    );
  }

  // Only happens for specific character that can draw in hand of other player for instance
  public function getArgs(): array
  {
    $player = Players::getActive();
    return [
      '_private' => [
        'active' => $player->argDrawCard(),
      ],
    ];
  }

  #[PossibleAction]
  public function actDraw(#[StringParam(alphanum: true)] string $selected, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->game->checkOffered([$selected], $this->getArgs()['_private']['active']['options']);
    Players::getActive()->useAbility(['selected' => $selected]);
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
