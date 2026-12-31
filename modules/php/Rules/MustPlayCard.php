<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;

/** The card Law Of The West makes its owner play */
final class MustPlayCard
{
  public static function check(AbstractCard $card, Player $player)
  {
    $mustPlayCardId = Globals::getMustPlayCardId();
    if ($mustPlayCardId === 0) {
      return;
    }
    if ($card->getId() === $mustPlayCardId) {
      Globals::setMustPlayCardId(0);
      Globals::setIsMustPlayCard(false);
      return;
    }

    if (Globals::getIsMustPlayCard()) {
      $cardType = $card->getType();
      $mustPlayCardType = Cards::get($mustPlayCardId)->getType();
      if ($player->isCharacter(CALAMITY_JANET)) {
        if ($cardType === CARD_MISSED) {
          $cardType = CARD_BANG;
        }
        if ($mustPlayCardType === CARD_MISSED) {
          $mustPlayCardType = CARD_BANG;
        }
      }
      if ($cardType === $mustPlayCardType) {
        throw new \Bga\GameFramework\UserException(
          clienttranslate(
            'You must play the highlighted card first because of the Law Of The West event'
          )
        );
      }
    }

    self::reconsider($player);
  }

  /** What the player does now can make the highlighted card playable, or take that away */
  public static function reconsider(Player $player): void
  {
    if (Globals::getMustPlayCardId() === 0 || $player->getId() !== Rules::getCurrentPlayerId()) {
      return;
    }
    $event = EventCards::getActive();
    if ($event && $event->getEffect() === EFFECT_BEFORE_EACH_PLAY_CARD) {
      Stack::insertOnTop(Stack::newSimpleAtom(ST_RESOLVE_BEFORE_PLAY_CARD_EFFECT, $player));
    }
  }
}
