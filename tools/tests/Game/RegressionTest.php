<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Managers\Players;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Bugs that players or BGA reported, each fixed before there were tests. */
final class RegressionTest extends TestCase
{
    use PlaysTheGame;

    /** Report 45896: a late "End turn" took the place of the pick, and its player got no card. */
    public function testTheTurnCannotEndWhileItsPlayerPicksFromTheGeneralStore(): void
    {
        $cards = $this->openTheGeneralStore();

        $this->assertRefused(fn() => $this->endTurn(1));

        $this->assertState('selectCard', seat: 1);
        $this->select(1, $cards[0]);
        $this->assertHand(1, CARD_BANG, CARD_BEER);
        $this->assertState('selectCard', seat: 2);
    }

    /** Report 45896: a pick sent twice was applied to the next player too, who got the card of the first. */
    public function testACardPickedFromTheGeneralStoreCannotBePickedAgain(): void
    {
        $cards = $this->openTheGeneralStore();
        $this->select(1, $cards[0]);

        $this->assertRefused(fn() => $this->select(1, $cards[0]));
        $this->assertRefused(fn() => $this->select(2, $cards[0]), VisibleSystemException::class);

        $this->assertHand(1, CARD_BANG, CARD_BEER);
        $this->assertHand(2);
        $this->assertState('selectCard', seat: 2);
    }

    /** 5e58370: "Stack engine is empty". */
    public function testAPlayerCanQuitBeforeChoosingACharacter(): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($this->h);
        $this->h->createTable(array_map($this->playerId(...), range(1, 4)), [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE]);
        $offered = $this->player(2, fn($player) => $player->getBothCharacters());

        $this->h->zombie($this->playerId(2));

        $this->assertSame(ST_CHOOSE_CHARACTER, $this->h->stateId());
        foreach ([1, 3, 4] as $seat) {
            $character = $this->player($seat, fn($player) => $player->getCharacter());
            $this->actAs($seat, 'actChooseCharacter', ['character' => $character]);
        }
        $this->assertNotSame(ST_CHOOSE_CHARACTER, $this->h->stateId());
        $this->assertSame($offered[0], $this->player(2, fn($player) => $player->getCharacter()));
    }

    /** af8032d: "Can't manage zombie player in this game state". */
    public function testTheSheriffCanQuitDuringTheVicePenalty(): void
    {
        $this->newGame(5);
        $this->emptyHand(1);
        $this->emptyHand(5);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        $this->inPlay(1, CARD_BARREL);
        $this->hp(5, 1);
        $this->play(1, $bang, target: 5);
        $this->assertState('vicePenalty', seat: 1);

        $this->h->zombie($this->playerId(1));

        $this->assertHand(1);
        $this->assertSame([], $this->cardsInPlay(1));
        $this->assertNotSame(ST_VICE_PENALTY, $this->h->stateId());
    }

    /** Report 253799: the last opponent of the Sheriff had quit, and the game went on without them. */
    public function testTheGameEndsWhenTheLastOpponentHasQuit(): void
    {
        $this->newGame();
        $this->eliminate(2);
        $this->eliminate(3);
        $this->h->arrange(fn() => Players::DB()->update(['player_zombie' => 1], $this->playerId(4)));
        $this->emptyHand(1);
        $this->give(1, CARD_BEER);

        $this->endTurn(1);

        $this->assertState('gameEnd');
        $this->assertSame([1, 0, 0, 0], array_map(fn(int $seat) => $this->player($seat, fn($player) => $player->getUiData()['score']), range(1, 4)));
    }

    /** af8032d: the extra turn was given again and again to the player who had left it. */
    public function testAPlayerCanQuitDuringTheExtraTurnOfVendetta(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->emptyHand(1);
        $this->give(1, CARD_BEER);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);
        $this->event(CARD_VENDETTA);
        $this->h->arrange(fn() => Globals::setVendettaWasUsed(true));

        $this->h->zombie($this->playerId(2));

        $this->assertState('playCard', seat: 3);
        $this->assertFalse($this->h->read(fn() => Globals::getVendettaWasUsed()));
    }

    /** af8032d: "Cannot draw a card in an empty hand". */
    #[DataProvider('cardsPlayedAtAHand')]
    public function testAnEmptyHandCannotBeChosen(int $type): void
    {
        $this->newGame();
        $this->emptyHand(2);
        [$card] = $this->give(1, $type);

        $this->assertRefused(fn() => $this->play(1, $card, target: 2), UserException::class);

        $this->assertContains($card, $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public static function cardsPlayedAtAHand(): array
    {
        return ['Panic!' => [CARD_PANIC], 'Cat Balou' => [CARD_CAT_BALOU]];
    }

    /** Found by the bot: the game was at 106 percent. */
    public function testLifePointsLostBelowZeroDoNotCountForTheProgression(): void
    {
        $this->newGame(characters: [2 => SID_KETCHUM]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->stackDeck(['2S']);
        $this->give(1, CARD_MISSED);
        $this->give(2, CARD_MISSED, CARD_MISSED, CARD_BANG, CARD_BANG, CARD_DUEL, CARD_JAIL);
        $this->inPlay(2, CARD_DYNAMITE);
        $this->hp(2, 1);

        $this->endTurn(1);

        $this->assertState('reactBeer', seat: 2);
        $bullets = array_map(fn(int $seat) => $this->player($seat, fn($player) => $player->getBullets()), range(1, 4));
        $this->assertEquals($bullets[1] / array_sum($bullets) * 100, $this->h->read(fn($game) => $game->getGameProgression()));
    }

    /** @return list<int> the cards to pick from; seat 1, whose turn it is, is first, with a Beer in hand, the others with nothing */
    private function openTheGeneralStore(): array
    {
        $this->newGame();
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        [$store] = $this->give(1, CARD_GENERAL_STORE, CARD_BEER);
        $cards = $this->stackDeck([CARD_BANG, CARD_MISSED, CARD_JAIL, CARD_DUEL]);
        $this->play(1, $store);
        $this->assertState('selectCard', seat: 1);

        return $cards;
    }
}
