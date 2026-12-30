<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which cards and expansions a table has with Dodge City on, off, or without the option. */
final class DodgeCityOptionTest extends TestCase
{
    use PlaysTheGame;

    /** The publisher's card list, doc/RULES_DODGE_CITY.md §2 */
    private const ADDED_CARDS = [
        CARD_BARREL => ['AC'],
        CARD_DYNAMITE => ['10C'],
        CARD_MUSTANG => ['5H'],
        CARD_REMINGTON => ['6D'],
        CARD_REV_CARABINE => ['5S'],
        CARD_MISSED => ['8D'],
        CARD_BANG => ['8S', '5C', '6C', 'KC'],
        CARD_BEER => ['6H', '6S'],
        CARD_CAT_BALOU => ['8C'],
        CARD_GENERAL_STORE => ['AS'],
        CARD_INDIANS => ['5D'],
        CARD_PANIC => ['JH'],
        CARD_BINOCULAR => ['10D'],
        CARD_HIDEOUT => ['KD'],
        CARD_SOMBRERO => ['7C'],
        CARD_TEN_GALLON_HAT => ['JD'],
        CARD_IRON_PLATE => ['AD', 'QS'],
        CARD_CANTEEN => ['7H'],
        CARD_PONY_EXPRESS => ['QD'],
        CARD_PUNCH => ['10S'],
        CARD_KNIFE => ['8H'],
        CARD_DERRINGER => ['7S'],
        CARD_PEPPERBOX => ['AH'],
        CARD_BUFFALO_RIFLE => ['QC'],
        CARD_HOWITZER => ['9S'],
        CARD_DODGE => ['7D', 'KH'],
        CARD_BIBLE => ['10H'],
        CARD_WHISKY => ['QD'],
        CARD_TEQUILA => ['9C'],
        CARD_SPRINGFIELD => ['KS'],
        CARD_RAG_TIME => ['9H'],
        CARD_CONESTOGA => ['9D'],
        CARD_CAN_CAN => ['JC'],
    ];

    public function testDodgeCityAddsItsCards(): void
    {
        $this->newGame();
        $base = $this->cardsOfTheTable();
        $this->h->dropTable();
        $this->h->release();
        $this->newGame(options: [OPTION_DODGE_CITY => 1]);

        $added = $base;
        foreach (self::ADDED_CARDS as $type => $copies) {
            foreach ($copies as $copy) {
                $added[] = "{$type} {$copy}";
            }
        }
        sort($added);
        $this->assertCount(80, $base);
        $this->assertCount(119, $added);
        $this->assertSame($added, $this->cardsOfTheTable());
    }

    /**
     * @param array<int, int> $options
     * @param list<int>       $expansions
     */
    #[DataProvider('eventOptions')]
    public function testDodgeCityGoesWithAnyEvents(array $options, array $expansions, int $events): void
    {
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options);

        $this->assertSame([...$expansions, DODGE_CITY], $this->expansions());
        $this->assertSame($events > 0, $this->h->read(fn() => GameOptions::isEvents()));
        $this->assertCount($events, $this->h->read(fn() => EventCards::getSelectQuery()->get()->getIds()));
    }

    public static function eventOptions(): array
    {
        return [
            'no events' => [[], [], 0],
            'High Noon' => [[OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY], [HIGH_NOON], 12],
            'Fistful' => [[OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY], [FISTFUL_OF_CARDS], 14],
            'both' => [[OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC], [HIGH_NOON, FISTFUL_OF_CARDS], 13],
        ];
    }

    public function testOneOfTwoEventExpansionsIsStillChosenOnce(): void
    {
        $this->newGame(options: [OPTION_DODGE_CITY => 1, OPTION_EXPANSIONS => OPTION_HIGH_NOON_OR_FOC]);

        $inTheDeck = $this->h->read(fn() => EventCards::getExpansionsInGame());
        $this->assertCount(1, $inTheDeck);
        $this->assertSame([...$inTheDeck, DODGE_CITY], $this->expansions());
    }

    /** @param array<int, int> $options */
    #[DataProvider('withoutDodgeCity')]
    public function testWithoutItNothingChanges(array $options): void
    {
        $this->newGame(options: $options);

        $this->assertSame([], $this->expansions());
        $this->assertCount(80, $this->cardsOfTheTable());
    }

    public static function withoutDodgeCity(): array
    {
        return ['a table without the option' => [[]], 'off' => [[OPTION_DODGE_CITY => 0]]];
    }

    /** @return list<int> */
    private function expansions(): array
    {
        return $this->h->loadPage($this->playerId(1))['gamedatas']['expansions'];
    }

    /** @return list<string> type, value and suit */
    private function cardsOfTheTable(): array
    {
        $cards = $this->h->read(fn() => array_values(
            Cards::getSelectQuery()->get()->map(fn($card) => "{$card->getType()} {$card->getCopyValue()}{$card->getSuit()}")->toArray(),
        ));
        sort($cards);

        return $cards;
    }
}
