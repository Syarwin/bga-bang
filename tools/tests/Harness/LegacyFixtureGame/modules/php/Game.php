<?php
declare(strict_types=1);

namespace BgaTools\LegacyFixtureGame;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Table;

/** A made-up game on `states.inc.php`: one method per behaviour LegacyMachineTest checks. */
class Game extends Table
{
    use States\TurnTrait;

    public function __construct()
    {
        parent::__construct();
        $this->initGameStateLabels(['fixtureOption' => 100, 'noDefault' => 101, 'neverSet' => 50]);
    }

    public function put(string $name, mixed $value): void
    {
        self::DbQuery("REPLACE INTO `fixture` (`name`, `value`) VALUES ('{$name}', '" . self::escapeStringForDB(json_encode($value)) . "')");
    }

    public function get(string $name): mixed
    {
        return json_decode(self::getUniqueValueFromDB("SELECT `value` FROM `fixture` WHERE `name` = '{$name}'") ?? 'null', true);
    }

    private function trace(string $line): void
    {
        $this->put('trace', [...$this->get('trace') ?? [], $line]);
    }

    protected function setupNewGame($players, $options = [])
    {
        $colors = $this->getGameinfos()['player_colors'];
        foreach ($players as $id => $player) {
            $color = array_shift($colors);
            self::DbQuery("INSERT INTO `player` (`player_id`, `player_name`, `player_color`) VALUES ({$id}, '{$player['player_name']}', '{$color}')");
        }
        $this->reloadPlayersBasicInfos();
        $this->activeNextPlayer();
    }

    public function getAllDatas(): array
    {
        return ['me' => (int) $this->getCurrentPlayerId()];
    }

    public function getGameProgression(): int
    {
        return 40;
    }

    public function argSilent(): array
    {
        return ['_no_notify' => true];
    }

    /** Protected: BGA calls the methods named in the arrays from inside. */
    protected function stStart(): void
    {
        $this->trace('before jump');
        $this->gamestate->jumpToState(10);
        $this->trace('after jump');
    }

    public function argAsk(): array
    {
        $this->trace('args');

        return ['n' => 7];
    }

    public function stAsk(): void
    {
        $this->trace('enter ask');
        $this->gamestate->setAllPlayersMultiactive();
    }

    public function actDone(): void
    {
        $this->gamestate->setPlayerNonMultiactive((int) $this->getCurrentPlayerId(), 15);
    }

    public function actTyped(int $n, string $cards = '', ?int $playerId = null): void
    {
        $this->put('typed', [$n, $cards, $playerId]);
    }

    public function stHandOver(): void
    {
        $this->activeNextPlayer();
        $this->gamestate->nextState('turn');
    }

    /** In no state's `possibleactions`. */
    #[CheckAction(false)]
    public function actAnytime(): void
    {
        $this->put('anytime', (int) $this->getCurrentPlayerId());
    }

    public function zombieTurn($state, $activePlayer): void
    {
        $this->put('zombie', [$state['name'], $activePlayer, $this->getCurrentPlayerId(true)]);
        $this->gamestate->jumpToState(99);
    }
}
