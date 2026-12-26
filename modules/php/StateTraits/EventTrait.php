<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\GameFramework\Actions\CheckAction;
use Bga\Games\Bang\Managers\Players;

trait EventTrait
{
  #[CheckAction(false)]
  public function actAgreedToDisclaimer(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Players::getCurrent()->agreeToDisclaimer();
  }
}