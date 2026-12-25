<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Log;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;

class LuckyDuke extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = LUCKY_DUKE;
    $this->character_name = clienttranslate('Lucky Duke');
    $this->text = [
      clienttranslate(
        'Each time he is required to "draw!", he flips the top two cards from the deck, and chooses the result he prefers.'
      ),
      clienttranslate('Discard both cards afterwards.'),
    ];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function flip($src, $missedNeeded = null)
  {
    if (Rules::isAbilityAvailable()) {
      $cards = Cards::drawForLocation(LOCATION_SELECTION, 2);
      foreach ($cards as $card) {
        Notifications::flipCard($this, $card, $src);
      }

      Log::addAction('selection', ['players' => [$this->id], 'src' => $src->getName()]);
      parent::addResolveFlippedAtom($src);
      $this->prepareSelection($src, [$this->getId()], true, 1, true);
    } else {
      parent::flip($src);
    }
  }
}
