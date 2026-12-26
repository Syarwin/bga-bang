<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Core\Snapshots;

trait ReactTrait
{

  public function stReact()
  {
    $player = Players::getActive();
    $args = $this->isReactBeerState() ? $this->argReactBeer() : $this->argReact();
    $options = $args['_private']['active'];
    $noBarrel = empty($options['cards']);
    $noSpecialAbility = !isset($options['character']) || is_null($options['character']);
    $noCardsInHand = $player->getHand()->empty();
    // Auto pass
    if ($noBarrel && $noSpecialAbility && $noCardsInHand) {
      if (isset($args['type']) && $args['type'] === REACT_TYPE_RUSSIAN_ROULETTE) {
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

  public function actPass(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->doReact(null);
  }

  public function argReact()
  {
    $ctx = Stack::getCtx();
    $player = Players::getActive();
    if ($ctx['state'] === ST_REACT) {
      $card = Cards::getCardByType($ctx['src']['type']);

      /** @var AbstractCard $card */
      $ctx['_private']['active'] = $card->getReactionOptions($player);
      return $ctx;
    } else {
      return null; // This might happen when we shifted ST_REACT out of Stack but BGA for some reasons still wants args for it
    }
  }

  public function actReact(string $cards = '', int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $ids = $this->parseIds($cards);
    $this->checkReaction($ids);
    $this->doReact($ids);
  }

  /**
   * @param int[] $ids
   */
  private function checkReaction(array $ids): void
  {
    if ($this->isReactBeerState()) {
      $args = $this->argReactBeer();
      $beerIds = array_map(fn($card) => $card->getId(), $args['_private']['active']['cards']);
      $this->checkOffered($ids, $beerIds, 1, $args['n']);
      return;
    }

    $amounts = array_column($this->argReact()['_private']['active']['cards'] ?? [], 'amount', 'id');
    $chosenAmounts = array_values(array_intersect_key($amounts, array_flip($ids)));
    // The client lets a Barrel (amount 1) go along with a Missed! when two are needed
    $this->checkOffered($ids, array_keys($amounts), 1, max([1, ...$chosenAmounts]));
  }

  private function isReactBeerState(): bool
  {
    return $this->gamestate->getCurrentMainStateId() === ST_REACT_BEER;
  }

  private function doReact(?array $ids): void
  {
    $atom = Stack::top();
    $player = Players::get($atom['pId']);
    if ($this->isReactBeerState()) {
      $this->doReactBeer($ids);
    } else {
      $player->react($ids);
    }
    Stack::finishState();
  }

  public function actUseAbility(string $cards = '', int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $this->checkOffered([$player->getCharacter()], [$this->offeredOptions()['character'] ?? '']);
    if ($player->getCharacter() === SID_KETCHUM) {
      $ids = $this->parseIds($cards);
      $this->checkOffered($ids, $player->getHand()->getIds(), 2, 2);
      $player->useAbility($ids);
      if ($this->gamestate->getCurrentMainStateId() === ST_REACT) {
        // The attack is still to be answered: finishing the state would drop it
        Stack::resolve();
        return;
      }
    } else {
      $player->useAbility();
    }
    Stack::finishState();
  }

  private function offeredOptions(): array
  {
    $args = match ($this->gamestate->getCurrentMainStateId()) {
      ST_PLAY_CARD => $this->argPlayCards(),
      ST_REACT => $this->argReact(),
      ST_REACT_BEER => $this->argReactBeer(),
      default => [],
    };
    return $args['_private']['active'] ?? [];
  }

  public function actPassEndRussianRoulette(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->checkOffered([REACT_TYPE_RUSSIAN_ROULETTE], [$this->argReact()['type'] ?? '']);
    $this->doEndRussianRoulette();
  }

  private function doEndRussianRoulette(): void
  {
    $player = Players::getActive();
    $player->loseLife(2);
    Stack::removeAllAtomsWithState(ST_REACT);
    Stack::resolve();
  }
}
