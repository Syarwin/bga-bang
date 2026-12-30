<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Brawl: "force all the other players to discard a card, either from his hand or from play, chosen by you (you can choose
 * differently for each player)" (DC p.2 Ex. 3). Seat 1 plays it together with a Jail and keeps a Missed!.
 */
final class DodgeCityBrawlTest extends TestCase
{
    use PlaysTheGame;

    // ── The choice ───────────────────────────────────────────────────────────

    public function testEachOtherPlayerDiscardsACardChosenByWhoeverPlayedIt(): void
    {
        $this->table();
        [$barrel, $scope] = $this->inPlay(2, CARD_BARREL, CARD_SCOPE);
        [$beer] = $this->give(3, CARD_BEER);
        [$mustang] = $this->inPlay(3, CARD_MUSTANG);
        [$saloon] = $this->give(4, CARD_SALOON);
        [$hideout] = $this->inPlay(4, CARD_HIDEOUT);

        [$brawl, $jail] = $this->brawl();
        $this->assertAsked(2, [$barrel, $scope], handCount: 0);
        $this->choose($scope);
        $this->assertAsked(3, [$mustang], handCount: 1);
        $this->choose();
        $this->assertAsked(4, [$hideout], handCount: 1);
        $this->choose($hideout);

        $this->assertSame([$barrel], $this->cardsInPlay(2));
        $this->assertSame([[], [$mustang]], [$this->hand(3), $this->cardsInPlay(3)]);
        $this->assertSame([[$saloon], []], [$this->hand(4), $this->cardsInPlay(4)]);
        $this->assertHand(1, CARD_MISSED);
        $this->assertSame([], array_diff([$brawl, $jail, $scope, $beer, $hideout], $this->discardPile()));
        $this->assertState('playCard', seat: 1);
    }

    public function testWithNothingToChooseBetweenTheCardGoesByItself(): void
    {
        $this->table();
        $this->give(2, CARD_BEER, CARD_SALOON);
        [$scope] = $this->inPlay(3, CARD_SCOPE);

        $this->brawl();

        $this->assertCount(1, $this->hand(2));
        $this->assertSame([], $this->cardsInPlay(3));
        $this->assertContains($scope, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    /** [H9] */
    public function testAPlayerWithoutCardsIsSkipped(): void
    {
        $this->table();
        [$barrel] = $this->inPlay(2, CARD_BARREL, CARD_SCOPE);
        [$mustang] = $this->inPlay(4, CARD_MUSTANG, CARD_HIDEOUT);

        $this->brawl();
        $this->choose($barrel);

        $this->assertState('brawlChoose', seat: 1);
        $this->choose($mustang);
        $this->assertState('playCard', seat: 1);
    }

    public function testAnEliminatedPlayerIsLeftOut(): void
    {
        $this->table();
        $this->eliminate(2);
        [$barrel] = $this->inPlay(3, CARD_BARREL, CARD_SCOPE);

        $this->brawl();

        $this->assertAsked(3, $this->cardsInPlay(3), handCount: 0);
        $this->choose($barrel);
        $this->assertState('playCard', seat: 1);
    }

    /** "All the other players" */
    public function testItsPlayerKeepsTheirCards(): void
    {
        $this->table();
        [$scope] = $this->inPlay(1, CARD_SCOPE);
        $this->give(2, CARD_BEER);

        $this->brawl();

        $this->assertSame([$scope], $this->cardsInPlay(1));
        $this->assertHand(1, CARD_MISSED);
    }

    public function testDistancesChangeWithTheCardDiscarded(): void
    {
        $this->table();
        [$mustang] = $this->inPlay(2, CARD_MUSTANG, CARD_BARREL);
        $before = $this->distanceTo(2);

        $this->brawl();
        $this->choose($mustang);

        $this->assertSame($before - 1, $this->distanceTo(2));
        $this->assertContains('updateDistances', array_column($this->sent, 'type'));
    }

    // ── What the server refuses ──────────────────────────────────────────────

    public function testItNeedsAnotherCard(): void
    {
        $this->table();
        $this->give(2, CARD_BEER);
        $this->emptyHand(1);
        [$brawl] = $this->give(1, CARD_BRAWL);
        $this->assertNotOffered(1, $brawl);
        [$jail] = $this->give(1, CARD_JAIL);

        $this->assertSame([$jail], $this->options(1)[$brawl]['additional_cards']);
        $this->assertRefused(fn() => $this->play(1, $brawl));
        $this->assertRefused(fn() => $this->play(1, $brawl, another: $brawl));
    }

    public function testItIsNotOfferedWhenNobodyElseHasACard(): void
    {
        $this->table();
        $this->inPlay(1, CARD_SCOPE);
        [$brawl] = $this->give(1, CARD_BRAWL, CARD_JAIL);

        $this->assertNotOffered(1, $brawl);
    }

    public function testOnlyACardOfThatPlayerCanBeChosen(): void
    {
        $this->table();
        [$barrel] = $this->inPlay(2, CARD_BARREL, CARD_SCOPE);
        [$beer] = $this->give(3, CARD_BEER);
        [$mustang] = $this->inPlay(3, CARD_MUSTANG);

        $this->brawl();

        foreach ([$mustang, $beer, 999] as $id) {
            $this->assertRefused(fn() => $this->choose($id));
        }
        $this->assertRefused(fn() => $this->choose());
        $this->assertRefused(fn() => $this->actAs(1, 'actBrawl', ['optionType' => LOCATION_INPLAY]));
        $this->assertRefused(fn() => $this->actAs(1, 'actBrawl', ['optionType' => LOCATION_DECK]));
        $this->assertRefused(fn() => $this->actAs(2, 'actBrawl', ['optionType' => LOCATION_INPLAY, 'optionArg' => $barrel]));
        $this->choose($barrel);
        $this->assertAsked(3, [$mustang], handCount: 1);
    }

    // ── Characters ───────────────────────────────────────────────────────────

    /** Her hand is empty while the card is still being resolved: [H15], [H18] */
    public function testSuzyLafayetteDrawsForHerLastCardOnceTheBrawlIsOver(): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        $this->give(2, CARD_BEER);
        [$barrel] = $this->inPlay(3, CARD_BARREL, CARD_SCOPE);
        [$next] = $this->stackDeck([CARD_BANG]);

        $this->brawl();
        $this->assertSame([], $this->hand(2));
        $this->choose($barrel);

        $this->assertSame([$next], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public function testSuzyLafayettePlaysItWithHerLastTwoCards(): void
    {
        $this->table(first: SUZY_LAFAYETTE);
        $this->emptyHand(1);
        [$barrel] = $this->inPlay(3, CARD_BARREL, CARD_SCOPE);
        [$next] = $this->stackDeck([CARD_BANG]);

        $this->brawl();
        $this->assertSame([], $this->hand(1));
        $this->choose($barrel);

        $this->assertSame([$next], $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public function testATurnWithAnEmptyHandEndsAfterTheLastChoice(): void
    {
        $this->table();
        $this->emptyHand(1);
        [$barrel] = $this->inPlay(3, CARD_BARREL, CARD_SCOPE);

        $this->brawl();
        $this->assertState('brawlChoose', seat: 1);
        $this->choose($barrel);

        $this->assertState('playCard', seat: 2);
    }

    // ── Law Of The West, quitting ────────────────────────────────────────────

    public function testTheHighlightedCardIsStillToBePlayedAfterwards(): void
    {
        $this->table(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->event(CARD_LAW_OF_THE_WEST);
        [$barrel] = $this->inPlay(3, CARD_BARREL, CARD_SCOPE);
        [$brawl, $jail] = $this->give(2, CARD_BRAWL, CARD_JAIL);
        [, $stagecoach] = $this->stackDeck([CARD_MISSED, CARD_STAGECOACH]);
        $this->endTurn(1);

        $this->play(2, $brawl, another: $jail);
        $this->actAs(2, 'actBrawl', ['optionType' => LOCATION_INPLAY, 'optionArg' => $barrel]);

        $this->assertRefused(fn() => $this->endTurn(2), \Bga\GameFramework\UserException::class);
        $this->play(2, $stagecoach);
        $this->endTurn(2);
    }

    #[DataProvider('quitters')]
    public function testWhoeverPlayedItQuits(int $seat, array $roles, string $state): void
    {
        $this->table(roles: $roles);
        if ($seat !== 1) {
            $this->endTurn(1);
        }
        $this->emptyHand($seat);
        [$brawl, $jail] = $this->give($seat, CARD_BRAWL, CARD_JAIL);
        [$barrel, $scope] = $this->inPlay(3, CARD_BARREL, CARD_SCOPE);
        [$mustang, $hideout] = $this->inPlay(4, CARD_MUSTANG, CARD_HIDEOUT);
        $this->give(3, CARD_BEER);
        $this->play($seat, $brawl, another: $jail);
        $this->assertState('brawlChoose', seat: $seat);

        $this->h->zombie($this->playerId($seat));

        $this->assertState($state);
        $this->assertEqualsCanonicalizing([$barrel, $scope], $this->cardsInPlay(3));
        $this->assertEqualsCanonicalizing([$mustang, $hideout], $this->cardsInPlay(4));
    }

    public static function quitters(): array
    {
        return [
            'the Sheriff' => [1, [1 => SHERIFF], 'gameEnd'],
            'an Outlaw' => [2, [1 => SHERIFF, 2 => OUTLAW], 'playCard'],
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $first = VULTURE_SAM, int $second = WILLY_THE_KID, array $options = [], array $roles = []): void
    {
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: [
            1 => $first, 2 => $second, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET,
        ], roles: $roles);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** @return array{int, int} the Brawl and the Jail discarded with it */
    private function brawl(): array
    {
        [$brawl, $jail] = $this->give(1, CARD_BRAWL, CARD_JAIL);
        $this->play(1, $brawl, another: $jail);

        return [$brawl, $jail];
    }

    /** Without a card in play: the hand */
    private function choose(?int $cardId = null): void
    {
        $this->actAs(1, 'actBrawl', $cardId === null ? ['optionType' => 'player'] : ['optionType' => LOCATION_INPLAY, 'optionArg' => $cardId]);
    }

    private function assertAsked(int $victim, array $inPlay, int $handCount): void
    {
        $this->assertState('brawlChoose', seat: 1);
        $args = $this->h->loadPage($this->playerId(1))['args'];
        $this->assertSame($this->playerId($victim), $args['player_id']);
        $this->assertEqualsCanonicalizing($inPlay, array_column($args['cards'], 'id'));
        $this->assertSame($handCount, $args['handCount']);
    }

    private function distanceTo(int $seat): int
    {
        return $this->player(1, fn($player) => $player->getDistances()[$this->playerId($seat)]);
    }
}
