<?php
namespace Bga\Games\Bang\States;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

trait PeyoteTrait
{
  public function argPeyote()
  {
    return [
      'options' => [
        clienttranslate('Red {H}/{D}'), clienttranslate('Black {S}/{C}')
      ],
    ];
  }

  /**
   * @param boolean $guessedRed
   * @return void
   */
  public function actPeyoteGuess($guessedRed)
  {
    $this->checkAction('actPeyoteGuess');
    $flipped = Cards::drawForLocation(LOCATION_FLIPPED, 1)->first();
    $src = EventCards::getActive();
    $player = Players::getCurrent();
    Notifications::flipCard($player, $flipped, $src);
    Cards::discard($flipped);
    $actualRed = in_array($flipped->getSuit(), ['H', 'D']);
    if ($actualRed === $guessedRed) {
      $cards = Cards::dealFromDiscard($player->getId(), 1);
      Notifications::drawCardFromDiscard($player, $cards, true);
    } else {
      Notifications::playerGuessedIncorrectly($player);
      Notifications::discardedCard($player, $flipped);
      Stack::unsuspendNext(ST_PEYOTE);
    }
    Stack::finishState();
  }
}
