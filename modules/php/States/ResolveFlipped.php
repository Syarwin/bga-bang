<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\SourceCard;

class ResolveFlipped extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_RESOLVE_FLIPPED, type: StateType::GAME, name: 'resolveFlipped');
  }

  public function onEnteringState(): void
  {
    $startingAtom = Stack::top();
    $player = Players::get($startingAtom['pId']);
    $srcCard = $startingAtom['src']['id'] === $startingAtom['pId'] ? $player : SourceCard::of($startingAtom['src']);
    $flippedCards = Cards::getInLocation(LOCATION_FLIPPED);
    if ($flippedCards->count() == 1) {
      $srcCard->resolveFlipped($flippedCards->first(), $player);
    } else {
      // Shouldn't ever happen. There should be just 1 card flipped
      throw new \Bga\GameFramework\VisibleSystemException("There's {$flippedCards->count()} card in LOCATION_FLIPPED");
    }

    $flippedCards = Cards::getInLocation(LOCATION_FLIPPED);
    foreach ($flippedCards as $card) {
      Cards::discard($card);
      // Lucky Duke's client has drawn the card he turned down over the one he chose
      if ($player->getCharacter() === LUCKY_DUKE) {
        Notifications::discardedCard($player, $card, true);
      }
    }
    Stack::finishState();
  }
}
