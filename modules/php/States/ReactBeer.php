<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\ReactsTrait;
use Bga\Games\Bang\StateTraits\UsesAbilityTrait;

class ReactBeer extends GameState
{
  use ReactsTrait;
  use UsesAbilityTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_REACT_BEER,
      type: StateType::ACTIVE_PLAYER,
      name: 'reactBeer',
      // TODO: Specify Sid Ketchum's ability here and in the case of The Reverend event it should reflect the options correctly
      description: clienttranslate('${actplayer} may play ${n} beer to survive'),
      descriptionMyTurn: clienttranslate('${you} may play ${n} beer to survive'),
    );
  }

  /**
   * BEER saving mode
   */
  public function getArgs(): array
  {
    $player = Players::getActive();

    $needed = (int) ceil((1 - $player->getHp()) / $player->getBeerLifePoints());
    //  TODO auto kill if not enough cards
    //    if (count($hand) >= $needed) {
    return [
      'n' => $needed,
      '_private' => [
        'active' => $player->getBeerOptions(),
      ],
    ];
  }

  private function checkReaction(array $ids): void
  {
    $args = $this->getArgs();
    $beerIds = array_map(fn($card) => $card->getId(), $args['_private']['active']['cards']);
    $this->game->checkOffered($ids, $beerIds, 1, $args['n']);
  }

  private function resolveReaction(Player $player, ?array $ids): void
  {
    // Play the beer cards picked by player
    if (empty($ids)) {
      $player->addAtomAfterCardResolution(ST_PRE_ELIMINATE_DISCARD, 'eliminate');
    } else {
      foreach (Cards::getMany($ids) as $card) {
        $player->playCard($card, []);
        $player->onHandCardUsedToReact($card);
      }
      $player->addRevivalAtomOrEliminate();
    }
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
