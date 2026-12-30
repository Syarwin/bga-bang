<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\BlueCard;
use Bga\Games\Bang\Models\Player;

class Jail extends BlueCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_JAIL;
    $this->name = clienttranslate('Jail');
    $this->text = clienttranslate(
      "Equip any player with this. At the start of that players turn reveal top card from the deck. If it's not heart that player is skipped. Either way, the jail is discarded."
    );
    $this->symbols = [
      [
        SYMBOL_DRAW_HEART,
        clienttranslate('Discard the Jail, play normally. Else discard the Jail and skip your turn.'),
      ],
    ];
    $this->copies = [
      BASE_GAME => ['JS', '4H', '10S'],
      HIGH_NOON => [],
      DODGE_CITY => [],
    ];
  }

  public function getPlayOptions(Player $player)
  {
    if (!Rules::isCanPlayBlueGreenCards()) {
      return null;
    }
    // Can be played on anyone except the sheriff
    $players = Players::getLivingPlayers()->filter(function ($player) {
      return $player->getRole() != SHERIFF && !$player->hasCardCopyInPlay($this);
    });
    return [
      'target_types' => [TARGET_PLAYER],
      'targets' => $players->getIds(),
    ];
  }

  public function play(Player $player, array $args): void
  {
    Cards::equip($this->id, $args['player']);
  }

  public function startOfTurn($player)
  {
    $player->addFlipAtom($this);
  }

  public function resolveFlipped($card, $player)
  {
    $isIgnoreCardsInPlay = Rules::isIgnoreCardsInPlay();
    $player->discardCard($card, true); // Discard a flipped card
    if (!$isIgnoreCardsInPlay) $player->discardCard($this, true); // Discard Jail itself

    $suitOverrideInfo = Rules::getSuitOverrideInfo($card, 'H');
    $args = ['player' => $player];
    if ($suitOverrideInfo['flipSuccessful'] || Rules::isIgnoreCardsInPlay()) {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('${player_name} can make his turn${flipEventMsg}'),
        clienttranslate('${player_name} can make his turn because of ${event_name}'),
        $args
      );
    } else {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('${player_name} is skipped${flipEventMsg}'),
        clienttranslate('${player_name} is skipped because of ${event_name}'),
        $args
      );
      Stack::clearAllLeaveLast();
    }
  }
}
