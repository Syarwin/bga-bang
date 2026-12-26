<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Tests\Game\Checks\Validate;
use PHPUnit\Framework\TestCase;

/** What the Studio undo stores, and what it puts back. */
final class SnapshotsTest extends TestCase
{
    use PlaysTheGame;

    protected function setUp(): void
    {
        $this->environment = 'studio';
    }

    public function testARestoreBringsBackEveryRow(): void
    {
        $this->newGame(4, [OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC]);
        $this->take();
        $before = $this->picture();
        $this->h->afterRequest = null;

        $this->h->arrange(function (Game $game): void {
            foreach (Players::get($this->playerId(2))->getHand() as $card) {
                Cards::equip($card->getId(), $this->playerId(1));
            }
            EventCards::next();
            Players::DB()->update(['player_hp' => 1, 'player_eliminated' => 1, 'player_unconscious' => 1], $this->playerId(2));
            Globals::setRoundNumber(7);
            Globals::setVendettaWasUsed(true);
            Rules::amendRules([RULE_BANGS_AMOUNT_LEFT => 0]);
            Stack::insertOnTop(Stack::newAtom(ST_PLAY_CARD, ['pId' => $this->playerId(3)]));
            $game->bga->playerScore->set($this->playerId(1), 1, null);
            $game->bga->playerScoreAux->set($this->playerId(1), 1, null);
            $game->gamestate->changeActivePlayer($this->playerId(3));
        });
        $this->assertNotSame($before, $this->picture());

        $this->assertSame(1, $this->restore());

        $this->assertSame($before, $this->picture());
        $this->assertSame([], Validate::failures($this->h));
        $this->assertSame(0, $this->snapshots());
    }

    public function testSeveralStepsGoBackAtOnce(): void
    {
        $this->newGame();
        $this->take();
        $before = $this->picture();
        $this->h->arrange(fn() => Globals::setRoundNumber(2));
        $this->take();
        $this->h->arrange(fn() => Globals::setRoundNumber(3));

        $this->assertSame(2, $this->restore(5));

        $this->assertSame($before, $this->picture());
        $this->assertSame(0, $this->restore());
    }

    public function testOneStepGoesBackToTheNewestSnapshot(): void
    {
        $this->newGame();
        $this->take();
        $this->h->arrange(fn() => Globals::setRoundNumber(2));
        $this->take();
        $this->h->arrange(fn() => Globals::setRoundNumber(3));

        $this->assertSame(1, $this->restore());

        $this->assertSame(2, $this->h->read(fn() => Globals::getRoundNumber()));
        $this->assertSame(1, $this->snapshots());
    }

    /** A table loaded into Studio from another server has its players under new ids. */
    public function testPlayersAreFoundAgainBySeat(): void
    {
        $this->newGame();
        $this->inPlay(2, CARD_BARREL);
        $this->take();
        $before = $this->picture();
        $this->h->afterRequest = null;
        Db::query('UPDATE `player` SET `player_id` = `player_id` + 5000');
        Db::query('UPDATE `global` SET `global_value` = `global_value` + 5000 WHERE `global_id` = 2');

        $this->restore();

        $expected = preg_replace('/(?<![0-9a-f])200([1-4])(?![0-9a-f])/', '700$1', json_encode($before));
        $this->assertSame(json_decode($expected, true), $this->picture());
    }

    public function testOnlyTheNewestSnapshotsAreKept(): void
    {
        $this->newGame();
        $this->h->arrange(function (): void {
            for ($i = 0; $i < Snapshots::KEPT + 3; $i++) {
                Snapshots::take();
            }
        });

        $this->assertSame(Snapshots::KEPT, $this->snapshots());
    }

    public function testNothingIsStoredOutsideStudio(): void
    {
        $this->environment = 'prod';
        $this->newGame();

        $this->take();

        $this->assertSame(0, $this->snapshots());
    }

    public function testATableWithoutTheNewTablePlaysOnAndTheUpgradeAddsIt(): void
    {
        $this->newGame();
        $this->h->afterRequest = null;
        Db::query('DROP TABLE `bang_snapshot`');
        $this->take();

        $this->h->arrange(fn(Game $game) => $game->upgradeTableDb(0));
        $this->h->arrange(fn(Game $game) => $game->upgradeTableDb(0));
        $this->take();

        $this->assertSame(1, $this->snapshots());
    }

    public function testEveryColumnOfTheSchemaIsStoredOrIsASettingOfThePlayer(): void
    {
        $dbmodel = file_get_contents(dirname(__DIR__, 3) . '/dbmodel.sql');
        preg_match_all('/ALTER TABLE `player` ADD `(\w+)`/', $dbmodel, $columns);
        preg_match_all('/CREATE TABLE IF NOT EXISTS `(\w+)`/', $dbmodel, $tables);

        $this->assertSame([], array_diff($columns[1], Snapshots::PLAYER_COLUMNS, Snapshots::PLAYER_SETTINGS));
        // The log is only written, and the undo keeps it
        $this->assertSame([], array_diff($tables[1], Snapshots::TABLES, ['log', 'bang_snapshot']));
    }

    private function take(): void
    {
        $this->h->arrange(fn() => Snapshots::take());
    }

    private function restore(int $steps = 1): int
    {
        $taken = 0;
        $this->h->arrange(function () use ($steps, &$taken): void {
            $taken = Snapshots::restore($steps);
        });

        return $taken;
    }

    private function snapshots(): int
    {
        return (int) Db::value('SELECT COUNT(*) FROM `bang_snapshot`');
    }

    /** @return array<string, array> every row but what an undo leaves alone */
    private function picture(): array
    {
        return DbState::capture(['bang_snapshot', 'log', 'gamelog', 'harness_sent', 'stats'], ['global' => ['3']]);
    }
}
