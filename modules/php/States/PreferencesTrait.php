<?php
namespace Bga\Games\Bang\States;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Notifications;

trait PreferencesTrait
{
  /*
   * changePreference: changes some preferences for specific player
   */
  public function changePreference($pref, $value, $silent)
  {
    $player = Players::getCurrent();
    switch ($pref) {
      case OPTION_GENERAL_STORE_LAST_CARD:
        $player->setGeneralStorePref($value);
        if (!$silent) {
          Notifications::showMessage((int) $player->getId(), toTranslate('Preference is successfully updated'));
        }
        break;
      default:
        throw new \BgaVisibleSystemException(
          "Class PreferencesTrait: unexpected preference '$pref' with value '$value'"
        );
    }
  }
}
