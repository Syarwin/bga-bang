<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\GameFramework\Actions\Types\StringParam;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Core\Snapshots;

trait DrawCardsTrait
{
  /************************
   **** drawCard state ****
   ***********************/
  // Only happens for specific character that can draw in hand of other player for instance
  public function argDrawCard()
  {
    $player = Players::getActive();
    return [
      '_private' => [
        'active' => $player->argDrawCard(),
      ],
    ];
  }

  public function actDraw(#[StringParam(alphanum: true)] string $selected, int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->checkOffered([$selected], $this->argDrawCard()['_private']['active']['options']);
    Players::getActive()->useAbility(['selected' => $selected]);
    Stack::finishState();
  }
}
