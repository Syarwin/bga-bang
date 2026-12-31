<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class Dynamite extends \Bga\Games\Bang\Models\BlueCard
{
  public function __construct($id = null, $copy = '')
  {
    parent::__construct($id, $copy);
    $this->type = CARD_DYNAMITE;
    $this->name = clienttranslate('Dynamite');
    $this->text = clienttranslate(
      "At the start of your turn reveal top card from the deck. If it's Spades 2-9, you lose 3 life points. Else pass the Dynamite to the player on your left."
    );
    $this->symbols = [[SYMBOL_DYNAMITE, clienttranslate('Lose 3 life points. Else pass the Dynamite on your left.')]];
    $this->copies = [
      BASE_GAME => ['2H'],
      HIGH_NOON => [],
      DODGE_CITY => ['10C'],
    ];
  }

  public function getUIData(): array
  {
    $data = parent::getUIData();
    if (GameOptions::isDodgeCity()) {
      $data['text'] = unreleased(
        "At the start of your turn reveal top card from the deck. If it's Spades 2-9, you lose 3 life points. Else pass the Dynamite to the first player on your left who has no Dynamite."
      );
    }
    return $data;
  }

  /*
   * When activated at the start of turn, flip a card and resolve effect
   */
  public function startOfTurn($player)
  {
    if ($player->areCardsInPlayActive()) {
      $player->addFlipAtom($this);
    }
  }

  public function resolveFlipped($card, $player)
  {
    $player->discardCard($card, true); // Discard a flipped card

    $copyValue = $card->getCopyValue();
    $suitOverrideInfo = Rules::getSuitOverrideInfo($card, 'S');
    // Between 2 & 9 of spades ? => kaboom
    if ($suitOverrideInfo['flipSuccessful'] && is_numeric($copyValue) && intval($copyValue) < 10) {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('Dynamite explodes${flipEventMsg}'),
        clienttranslate('Dynamite explodes because of ${event_name}')
      );
      $player->discardCard($this, true); // Discard Dynamite itself
      $player->loseLife(3);
    } else {
      $next = $this->getNextHolder($player);
      if ($next === null) {
        Notifications::tell(unreleased('${card_name} stays in front of ${player_name}'), ['card' => $this, 'player' => $player]);
        return;
      }
      Cards::equip($this->id, $next->getId());
      Notifications::moveCard($this, $player, $next);
    }
  }

  private function getNextHolder(Player $player): ?Player
  {
    foreach (Players::getLivingPlayersStartingWith($player, false, $player->getId()) as $next) {
      if (!$next->hasCardCopyInPlay($this)) {
        return $next;
      }
    }
    return null;
  }

  public function play(Player $player, array $args): void
  {
    Cards::equip($this->id, $player->getId());
  }
}
