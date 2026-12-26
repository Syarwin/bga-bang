<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\GameFramework\Actions\CheckAction;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Notifications;

trait PreferencesTrait
{
  /*
   * actChangePref: changes some preferences for specific player
   */
  #[CheckAction(false)]
  public function actChangePref(int $pref, int $value, bool $silent = false, int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    $player = Players::getCurrent();
    switch ($pref) {
      case OPTION_GENERAL_STORE_LAST_CARD:
        $player->setGeneralStorePref($value);
        if (!$silent) {
          Notifications::showMessage((int) $player->getId(), clienttranslate('Preference is successfully updated'));
        }
        break;
      default:
        throw new \Bga\GameFramework\VisibleSystemException(
          "Class PreferencesTrait: unexpected preference '$pref' with value '$value'"
        );
    }
  }
}
