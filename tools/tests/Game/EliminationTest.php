<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rewards, penalties and the ways a game ends, as the rulebook describes them. Seat 1 is the Sheriff, seats 2 and 3 are
 * Outlaws and seat 4 is the Renegade; a fifth player is a Deputy.
 */
final class EliminationTest extends TestCase
{
    use PlaysTheGame;

    // ── The reward for an Outlaw ─────────────────────────────────────────────

    public function testTheSheriffDrawsThreeCardsForAnOutlaw(): void
    {
        $this->table();

        $this->shoot(2);

        $this->assertCount(1 + 3, $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public function testAnOutlawDrawsThreeCardsForAnotherOutlaw(): void
    {
        $this->table();
        $this->endTurn(1);
        $this->emptyHand(2);

        $this->shoot(3, by: 2);

        $this->assertCount(3, $this->hand(2));
    }

    public function testNobodyIsRewardedForTheRenegade(): void
    {
        $this->table();
        $this->inPlay(1, CARD_WINCHESTER);

        $this->shoot(4);

        $this->assertCount(1, $this->hand(1));
    }

    public function testNobodyIsRewardedForAnOutlawKilledByTheDynamite(): void
    {
        $this->table();
        $this->inPlay(2, CARD_DYNAMITE);
        $this->hp(2, 3);
        $this->stackDeck(['5S']);
        $held = count($this->hand(1));

        $this->endTurn(1);

        $this->assertTrue($this->isOut(2));
        $this->assertCount($held, $this->hand(1));
        $this->assertState('playCard', seat: 3);
    }

    public function testADeputysDeathBringsAnOutlawNoRewardAndNoPenalty(): void
    {
        $this->table(players: 5, roles: [3 => DEPUTY]);
        $this->endTurn(1);
        $this->emptyHand(2);

        $this->shoot(3, by: 2);

        $this->assertTrue($this->isOut(3));
        $this->assertCount(0, $this->hand(2));
        $this->assertState('playCard', seat: 4);
    }

    // ── The Sheriff who kills a Deputy ───────────────────────────────────────

    public function testTheSheriffWhoKillsADeputyLosesEveryCardAndSoHisTurnEnds(): void
    {
        $this->table(players: 5, roles: [2 => DEPUTY]);
        $this->inPlay(1, CARD_BARREL);

        $this->shoot(2);
        $this->assertState('vicePenalty', seat: 1);
        $this->actAs(1, 'actDefautDiscardVicePenalty');

        $this->assertHand(1);
        $this->assertSame([], $this->cardsInPlay(1));
        $this->assertState('playCard', seat: 3);
    }

    public function testADeadDeputysAbilityDoesNotOutliveThem(): void
    {
        $this->table(players: 5, roles: [2 => DEPUTY], characters: [2 => BART_CASSIDY]);

        $this->shoot(2);
        $this->actAs(1, 'actDefautDiscardVicePenalty');

        $this->assertHand(2);
        $this->assertState('playCard', seat: 3);
    }

    public function testADrawLeftOnTheStackByADeadDeputyIsSkipped(): void
    {
        $this->table(players: 5, roles: [2 => DEPUTY], characters: [2 => BART_CASSIDY]);
        $this->shoot(2);
        $validate = $this->h->afterRequest;
        $this->h->afterRequest = null;
        $this->h->arrange(fn() => Stack::insertAfter(Stack::newAtom(ST_TRIGGER_ABILITY, [
            'pId' => $this->playerId(2),
            'amount' => 1,
        ])));
        $this->h->afterRequest = $validate;

        $this->actAs(1, 'actDefautDiscardVicePenalty');

        $this->assertHand(2);
        $this->assertState('playCard', seat: 3);
    }

    public function testVultureSamTakesTheDeputysCardsAndTheSheriffStillLosesHisOwn(): void
    {
        $this->table(players: 5, roles: [2 => DEPUTY], characters: [3 => VULTURE_SAM]);
        $cards = $this->give(2, CARD_SALOON, CARD_STAGECOACH);

        $this->shoot(2);
        $this->actAs(1, 'actDefautDiscardVicePenalty');

        $this->assertSame([], array_diff($cards, $this->hand(3)));
        $this->assertHand(1);
    }

    public function testVultureSamGetsTheOutlawsCardsAndTheReward(): void
    {
        $this->table(characters: [1 => VULTURE_SAM]);
        $cards = $this->give(2, CARD_SALOON, CARD_STAGECOACH);

        $this->shoot(2);

        $this->assertCount(1 + 2 + 3, $this->hand(1));
        $this->assertSame([], array_diff($cards, $this->hand(1)));
    }

    // ── Pedro Ramirez next ───────────────────────────────────────────────────

    public function testTheCardTheDyingPlayerDiscardsLastIsTheOnePedroRamirezCanDraw(): void
    {
        $this->table(characters: [3 => PEDRO_RAMIREZ]);
        [$saloon, $duel] = $this->give(2, CARD_SALOON, CARD_DUEL);
        [$scope] = $this->inPlay(2, CARD_SCOPE);
        $this->shoot(2);
        $this->assertState('preEliminate', seat: 2);

        $this->actAs(2, 'actDiscardEliminate', ['cards' => "{$scope};{$duel};{$saloon}"]);
        $this->endTurn(1);
        $this->actAs(3, 'actDraw', ['selected' => LOCATION_DISCARD]);

        $this->assertContains($saloon, $this->hand(3));
    }

    public function testNoOrderIsAskedForASingleCard(): void
    {
        $this->table(characters: [3 => PEDRO_RAMIREZ]);
        $this->give(2, CARD_SALOON);

        $this->shoot(2);

        $this->assertTrue($this->isOut(2));
        $this->assertState('playCard', seat: 1);
    }

    /** BGA reports 163480 and 152272 */
    public function testADyingSheriffIsNotAskedForADiscardOrder(): void
    {
        $this->table(characters: [2 => PEDRO_RAMIREZ]);
        $this->hp(1, 1);
        [$duel] = $this->give(1, CARD_DUEL);
        $this->give(1, CARD_SALOON);
        [$bang] = $this->give(2, CARD_BANG);
        $this->play(1, $duel, target: 2);
        $this->react(2, $bang);

        $this->pass(1);

        $this->assertWinners(2, 3);
    }

    public function testTheLastOutlawIsNotAskedForADiscardOrder(): void
    {
        $this->table(players: 5, roles: [5 => DEPUTY], characters: [5 => PEDRO_RAMIREZ]);
        $this->eliminate(3);
        $this->eliminate(4);
        $this->give(2, CARD_SALOON, CARD_DUEL);
        $this->inPlay(1, CARD_WINCHESTER);

        $this->shoot(2);

        $this->assertWinners(1, 5);
    }

    // ── The end of the game ──────────────────────────────────────────────────

    public function testTheOutlawsWinWhenTheSheriffIsKilled(): void
    {
        $this->table();
        $this->endTurn(1);
        $this->hp(1, 1);

        $this->shoot(1, by: 2);

        $this->assertWinners(2, 3);
    }

    public function testTheOutlawsWinEvenWhenNoneOfThemIsLeft(): void
    {
        $this->table(players: 5, roles: [5 => DEPUTY]);
        $this->eliminate(2);
        $this->eliminate(3);
        $this->endTurn(1);
        $this->emptyHand(4);
        $this->hp(1, 1);
        $this->inPlay(4, CARD_WINCHESTER);

        $this->shoot(1, by: 4);

        $this->assertWinners(2, 3);
    }

    public function testTheRenegadeWinsAloneAsTheLastOneStanding(): void
    {
        $this->table();
        $this->eliminate(2);
        $this->eliminate(3);
        $this->endTurn(1);
        $this->emptyHand(4);
        $this->hp(1, 1);

        $this->shoot(1, by: 4);

        $this->assertWinners(4);
    }

    public function testTheSheriffAndEvenADeadDeputyWinWhenOutlawsAndRenegadeAreGone(): void
    {
        $this->table(players: 5, roles: [5 => DEPUTY]);
        $this->eliminate(3);
        $this->eliminate(4);
        $this->eliminate(5);

        $this->shoot(2);

        $this->assertWinners(1, 5);
    }

    // ── Two deaths from one card ─────────────────────────────────────────────

    public function testTheSheriffDrawsThreeCardsForEachOutlawHisGatlingKills(): void
    {
        $this->table();

        $this->gatling([2, 3]);

        $this->assertCount(1 + 6, $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public function testTheGameEndsWhenAGatlingKillsTheLastTwoEnemies(): void
    {
        $this->table();
        $this->eliminate(2);

        $this->gatling([3, 4]);

        $this->assertWinners(1);
    }

    public function testTheOutlawsWinWhenAGatlingKillsTheSheriff(): void
    {
        $this->table();
        foreach ([1, 2, 3] as $seat) {
            $this->endTurn($seat);
        }
        [$gatling] = $this->give(4, CARD_GATLING, CARD_BEER);
        $this->hp(1, 1);
        $this->play(4, $gatling);
        $this->passInTurn();

        $this->assertWinners(2, 3);
    }

    #[DataProvider('ordersOfADeputyAndAnOutlaw')]
    public function testAGatlingThatKillsADeputyAndAnOutlaw(int $deputy, int $outlaw, int $cardsKept): void
    {
        $this->table(players: 5, roles: [$deputy => DEPUTY, $outlaw => OUTLAW]);

        $this->gatling([2, 3]);
        if ($this->state() === 'vicePenalty') {
            $this->actAs(1, 'actDefautDiscardVicePenalty');
            $this->passInTurn();
        }

        $this->assertTrue($this->isOut(2));
        $this->assertTrue($this->isOut(3));
        $this->assertCount($cardsKept, $this->hand(1));
        // With no card left the turn ends by itself
        $this->assertState('playCard', seat: $cardsKept === 0 ? 4 : 1);
    }

    public static function ordersOfADeputyAndAnOutlaw(): array
    {
        return [
            'the Outlaw first: the reward is lost with the rest' => [3, 2, 0],
            'the Deputy first: the reward comes after the penalty' => [2, 3, 3],
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * The Sheriff keeps a Missed!; nobody else has a card.
     *
     * @param array<int, int> $roles
     * @param array<int, int> $characters
     */
    private function table(int $players = 4, array $roles = [], array $characters = []): void
    {
        $characters += [1 => WILLY_THE_KID];
        foreach ([SID_KETCHUM, SLAB_THE_KILLER, CALAMITY_JANET, ROSE_DOOLAN, BLACK_JACK] as $i => $plain) {
            if ($i < $players && !in_array($plain, $characters, true)) {
                $characters[$i + 1] ??= $plain;
            }
        }
        $this->newGame($players, characters: $characters, roles: [1 => SHERIFF] + $roles);
        foreach (range(1, $players) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** A BANG! at a neighbour, or at anyone with a weapon in play, who has no answer and one life point left. */
    private function shoot(int $target, int $by = 1): void
    {
        [$bang] = $this->give($by, CARD_BANG);
        $this->hp($target, 1);
        $this->play($by, $bang, target: $target);
        $this->passInTurn();
    }

    /** @param list<int> $dying seats left with one life point; everyone else shot at has a full life */
    private function gatling(array $dying): void
    {
        [$gatling] = $this->give(1, CARD_GATLING);
        foreach ($dying as $seat) {
            $this->hp($seat, 1);
        }
        $this->play(1, $gatling);
        $this->passInTurn();
    }

    /** Whoever is shot at takes the hit; a player with no card does so by themselves. */
    private function passInTurn(): void
    {
        while (in_array($this->state(), ['react', 'reactBeer'], true)) {
            $this->pass($this->h->activePlayerId() - self::FIRST_PLAYER + 1);
        }
    }

    private function isOut(int $seat): bool
    {
        return $this->player($seat, fn($player) => $player->isEliminated());
    }

    private function assertWinners(int ...$seats): void
    {
        $this->assertState('gameEnd');
        $scores = [];
        foreach (range(1, $this->h->read(fn() => Players::count())) as $seat) {
            $scores[$seat] = $this->player($seat, fn($player) => $player->getUiData()['score']);
        }
        $this->assertSame(array_values($seats), array_keys(array_filter($scores)));
    }
}
