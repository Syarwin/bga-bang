<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** {@see PlaysTheGame} does what its names say: later tests stand on it. */
final class DriverTest extends TestCase
{
    use PlaysTheGame;

    #[DataProvider('playerCounts')]
    public function testANewGameSeatsTheSheriffFirst(int $players): void
    {
        $this->newGame($players);

        $this->assertState('playCard', seat: 1);
        foreach (range(1, $players) as $seat) {
            $isSheriff = $seat === 1;
            $this->assertSame(self::ROLES[$seat - 1], $this->player($seat, fn($player) => $player->getRole()));
            $this->assertSame(self::PLAIN_CHARACTERS[$seat - 1], $this->player($seat, fn($player) => $player->getCharacter()));
            $bullets = $this->h->read(fn() => Players::getCharacterBullets(self::PLAIN_CHARACTERS[$seat - 1])) + ($isSheriff ? 1 : 0);
            $this->assertHp($seat, $bullets);
            $this->assertCount($bullets + ($isSheriff ? 2 : 0), $this->hand($seat));
        }
    }

    public static function playerCounts(): array
    {
        return ['4 players' => [4], '5 players' => [5], '6 players' => [6], '7 players' => [7]];
    }

    public function testCharactersAndRolesGoToTheSeatsAsked(): void
    {
        $this->newGame(5, characters: [2 => PAUL_REGRET, 4 => SID_KETCHUM], roles: [1 => DEPUTY, 3 => SHERIFF]);

        $seats = range(1, 5);
        $this->assertSame(
            [WILLY_THE_KID, PAUL_REGRET, SLAB_THE_KILLER, SID_KETCHUM, VULTURE_SAM],
            array_map(fn(int $seat) => $this->player($seat, fn($player) => $player->getCharacter()), $seats),
        );
        $this->assertSame(
            [DEPUTY, OUTLAW, SHERIFF, OUTLAW, RENEGADE],
            array_map(fn(int $seat) => $this->player($seat, fn($player) => $player->getRole()), $seats),
        );
        $this->assertState('playCard', seat: 3);
    }

    /** @param array<string, array<int, int>> $asked */
    #[DataProvider('impossibleTables')]
    public function testAnImpossibleTableIsRefused(array $asked): void
    {
        $this->expectException(\LogicException::class);
        $this->newGame(4, ...$asked);
    }

    public static function impossibleTables(): array
    {
        return [
            'no Deputy among 4' => [['roles' => [2 => DEPUTY]]],
            'two Sheriffs' => [['roles' => [1 => SHERIFF, 2 => SHERIFF]]],
            'a character twice' => [['characters' => [1 => PAUL_REGRET, 2 => PAUL_REGRET]]],
            'no seat 5' => [['characters' => [5 => PAUL_REGRET]]],
        ];
    }

    public function testArrangersPutCardsAndLifePointsWhereAsked(): void
    {
        $this->newGame();
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang, $second, $queen] = $this->give(1, CARD_BANG, CARD_BANG, 'QS');
        [$scope, $mustang] = $this->inPlay(2, CARD_SCOPE, CARD_MUSTANG);
        $this->hp(2, 1);

        $this->assertSame([$bang, $second, $queen], $this->hand(1));
        $this->assertSame(['Q', 'S'], $this->h->read(fn() => [Cards::get($queen)->getCopyValue(), Cards::get($queen)->getSuit()]));
        $this->assertHand(2);
        $this->assertEqualsCanonicalizing([$scope, $mustang], $this->cardsInPlay(2));
        $this->assertHp(2, 1);
        $this->assertSame(80, $this->h->read(fn() => Cards::countInLocation('%')));
    }

    public function testACardDealtToAnotherHandCanBeGiven(): void
    {
        $this->newGame(7);
        $type = $this->h->read(fn() => Cards::get($this->hand(3)[0])->getType());
        $copies = $this->h->read(fn() => count(Cards::getCardByType($type)->getCopies()[BASE_GAME]));
        $counts = fn(): array => array_map(fn(int $seat) => count($this->hand($seat)), range(2, 7));
        $before = $counts();

        $ids = $this->give(1, ...array_fill(0, $copies, $type));

        $this->assertCount($copies, array_unique($ids));
        $this->assertSame([], array_diff($ids, $this->hand(1)));
        $this->assertSame($before, $counts());
        $this->expectException(\LogicException::class);
        $this->give(2, $type);
    }

    public function testTheStackedDeckIsDrawnInOrder(): void
    {
        $this->newGame();
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $stacked = $this->stackDeck(['QH', CARD_STAGECOACH, CARD_GATLING, CARD_SALOON]);
        $hp = $this->player(2, fn($player) => $player->getHp());

        $this->play(1, $bang, target: 2);
        $this->assertState('react', seat: 2);
        $this->react(2, $barrel);

        $this->assertLog('Barrel was successful');
        $this->assertHp(2, $hp);
        $this->assertState('playCard', seat: 1);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);
        $this->assertSame(array_slice($stacked, 1, 2), $this->hand(2));
        $this->assertHand(2, CARD_GATLING, CARD_STAGECOACH);
    }

    public function testAnEventIsActiveAndRulesTheTurn(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY]);
        $this->assertTrue($this->h->read(fn() => Rules::isAbilityAvailable()));
        $this->event(CARD_HANGOVER);

        $this->assertSame(CARD_HANGOVER, $this->activeEvent());
        $this->assertFalse($this->h->read(fn() => Rules::isAbilityAvailable()));
        $this->event(CARD_REVEREND);
        $this->assertSame(CARD_REVEREND, $this->activeEvent());
        $this->assertTrue($this->h->read(fn() => Rules::isAbilityAvailable()));
        $this->assertFalse($this->h->read(fn() => Rules::isBeerAvailable()));
    }

    public function testEveryEventCanBeMadeActiveWithBothExpansions(): void
    {
        $this->newGame(options: [
            OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC,
            OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS,
        ]);
        $fresh = $this->h->saveTable();
        foreach (array_keys(EventCards::$classes) as $type) {
            $this->h->restoreTable($fresh, 1);
            $this->event($type);

            $this->assertSame($type, $this->activeEvent());
            $this->assertSame(13, $this->h->read(fn() => EventCards::countInLocation('%')));
        }
    }

    /** @param array<int, int> $options */
    #[DataProvider('eventsNotInTheGame')]
    public function testAnEventTheOptionsLeaveOutIsRefused(array $options, int $type): void
    {
        $this->newGame(options: $options);
        $this->expectException(\LogicException::class);
        $this->event($type);
    }

    public static function eventsNotInTheGame(): array
    {
        return [
            'base game' => [[], CARD_HANGOVER],
            'other expansion' => [[OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY], CARD_RANCH],
            'no Ghost Town' => [[OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC], CARD_GHOST_TOWN],
        ];
    }

    public function testPassingABangLosesALifePoint(): void
    {
        $this->newGame();
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        $this->give(2, CARD_MISSED);
        $hp = $this->player(2, fn($player) => $player->getHp());

        $this->play(1, $bang, target: 2);
        $this->assertLog('Player1 plays BANG! and chooses Player2 as target');
        $this->pass(2);

        $this->assertLog('Player2 loses a life point');
        $this->assertHp(2, $hp - 1);
        $this->assertHand(2, CARD_MISSED);
        $this->assertHand(1, CARD_BEER);
    }

    public function testACardInPlayCanBeTheTarget(): void
    {
        $this->newGame();
        $this->emptyHand(1);
        [$catBalou] = $this->give(1, CARD_CAT_BALOU, CARD_BEER);
        [$scope, $mustang] = $this->inPlay(3, CARD_SCOPE, CARD_MUSTANG);

        $this->play(1, $catBalou, targetCard: $mustang);

        $this->assertSame([$scope], $this->cardsInPlay(3));
        $this->assertHand(1, CARD_BEER);
    }

    public function testTheGeneralStoreIsSelectedFromInTurn(): void
    {
        $this->newGame();
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        [$store] = $this->give(1, CARD_GENERAL_STORE, CARD_BEER);
        $cards = $this->stackDeck([CARD_BANG, CARD_MISSED, CARD_JAIL, CARD_DUEL]);

        $this->play(1, $store);
        foreach ($cards as $i => $id) {
            $this->assertState('selectCard', seat: $i + 1);
            $this->select($i + 1, $id);
        }

        $this->assertHand(1, CARD_BANG, CARD_BEER);
        $this->assertHand(2, CARD_MISSED);
        $this->assertHand(3, CARD_JAIL);
        $this->assertHand(4, CARD_DUEL);
        $this->assertState('playCard', seat: 1);
    }

    public function testSidKetchumUsesHisAbility(): void
    {
        $this->newGame(characters: [1 => SID_KETCHUM]);
        $this->emptyHand(1);
        [$first, $second] = $this->give(1, CARD_MISSED, CARD_DUEL, CARD_BEER);
        $this->hp(1, 2);

        $this->useAbility(1, $first, $second);

        $this->assertHp(1, 3);
        $this->assertHand(1, CARD_BEER);
    }

    public function testADyingPlayerReactsWithABeer(): void
    {
        $this->newGame();
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        [$beer] = $this->give(2, CARD_BEER);
        $this->hp(2, 1);

        $this->play(1, $bang, target: 2);
        $this->pass(2);
        $this->assertState('reactBeer', seat: 2);
        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertHand(2);
        $this->assertState('playCard', seat: 1);
    }

    public function testPassingTheRussianRouletteEndsIt(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->give(1, CARD_MISSED);
        $this->event(CARD_RUSSIAN_ROULETTE);
        $this->h->arrange(function (Game $game): void {
            EventCards::getActive()->resolveEffect(Players::get($this->playerId(1)));
            Stack::resolve();
        });
        $hp = $this->player(1, fn($player) => $player->getHp());

        $this->assertState('react', seat: 1);
        $this->pass(1);

        $this->assertHp(1, $hp - 2);
        $this->assertState('playCard', seat: 1);
    }

    public function testThereIsNoPassWhilePlayingCards(): void
    {
        $this->newGame();
        $this->expectException(\LogicException::class);
        $this->pass(1);
    }
}
