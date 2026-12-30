<?php
declare(strict_types=1);

namespace Bga\Games\Bang\StateTraits;

use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Bang\Cards\Events\RussianRoulette;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Managers\Rules;

trait ReactsTrait
{
  abstract public function getArgs(): array;

  abstract private function checkReaction(array $ids): void;

  abstract private function resolveReaction(Player $player, ?array $ids): void;

  public function onEnteringState(): void
  {
    $player = Players::getActive();
    $args = $this->getArgs();
    $options = $args['_private']['active'];
    $noBarrel = empty($options['cards']);
    $noSpecialAbility = !isset($options['character']) || is_null($options['character']);
    $noCardsInHand = $player->getHand()->empty();
    $isRussianRoulette = ($args['type'] ?? null) === REACT_TYPE_RUSSIAN_ROULETTE;
    if ($isRussianRoulette) {
      RussianRoulette::queueNextRound();
    }
    // Auto pass
    if ($noBarrel && $noSpecialAbility && $noCardsInHand) {
      if ($isRussianRoulette) {
        $this->doEndRussianRoulette();
      } else {
        $this->doReact(null);
      }
      return;
    }

    $activeEvent = EventCards::getActive();
    // This is according to High Noon FAQ Q02. During Sermon players automatically lose a life point in Duel if opponent plays a BANG! card
    if ($activeEvent &&
      $activeEvent->isBangStrictlyForbidden() &&
      Rules::getCurrentPlayerId() === $player->getId() &&
      ($args['src']['type'] ?? null) === CARD_DUEL) {
      Notifications::tell(
        clienttranslate('${player_name} automatically loses in a Duel because of The Sermon event card rules'),
        ['player' => $player]
      );
      $this->doReact(null);
    }
  }

  #[PossibleAction]
  public function actPass(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->doReact(null);
  }

  #[PossibleAction]
  public function actReact(string $cards = '', int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $ids = $this->game->parseIds($cards);
    $this->checkReaction($ids);
    $this->doReact($ids);
  }

  private function doReact(?array $ids): void
  {
    $atom = Stack::top();
    $this->resolveReaction(Players::get($atom['pId']), $ids);
    Stack::finishState();
  }

  private function doEndRussianRoulette(): void
  {
    $player = Players::getActive();
    $player->loseLife(2);
    Stack::removeAllAtomsWithState(ST_REACT);
    Stack::resolve();
  }
}
