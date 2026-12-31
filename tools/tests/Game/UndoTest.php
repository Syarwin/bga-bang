<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Game;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Taking an action back leaves the table as it was before it. Every action of these tests is played, taken back,
 * compared with the table and the pages before it, and played again.
 */
final class UndoTest extends TestCase
{
    use PlaysWholeGames {
        actAs as private actOnce;
    }

    /** action => the situation below that plays it */
    private const SCENARIOS = [
        'actBrawl' => 'chooseCardsForABrawl',
        'actCancelEndTurn' => 'cancelAnEndOfTurn',
        'actChooseCharacter' => 'chooseCharacters',
        'actChooseVeraCharacter' => 'chooseForVera',
        'actDeclineHardLiquor' => 'declineHardLiquor',
        'actDefautDiscardExcess' => 'dieInFrontOfPedroInTheDefaultOrder',
        'actDefautDiscardVicePenalty' => 'killADeputyAndKeepTheDefaultOrder',
        'actDiscardBlue' => 'meetTheDaltons',
        'actDiscardCardsRanch' => 'changeCardsAtTheRanch',
        'actDiscardEliminate' => 'dieInFrontOfPedroInAnOwnOrder',
        'actDiscardExcess' => 'cancelAnEndOfTurn',
        'actDiscardVicePenalty' => 'killADeputyAndDiscardInAnOwnOrder',
        'actDraw' => 'drawFromTheDiscardPile',
        'actEndTurn' => 'cancelAnEndOfTurn',
        'actHardLiquorGainHP' => 'drinkHardLiquor',
        'actIgnoreRanch' => 'ignoreTheRanch',
        'actPass' => 'takeAHit',
        'actPassEndRussianRoulette' => 'loseARussianRoulette',
        'actPeyoteGuess' => 'guessAtThePeyote',
        'actPlayCard' => 'takeAHit',
        'actReact' => 'dodgeABang',
        'actReactBloodBrothers' => 'giveALifeToABloodBrother',
        'actSelect' => 'pickFromTheGeneralStore',
        'actShareCards' => 'shareTheCardsOfTheDead',
        'actUseAbility' => 'healWithSid',
    ];

    private const NO_MOVES = ['actAgreedToDisclaimer', 'actChangePref'];

    /** @var list<string> */
    private array $undone = [];

    private bool $isUndoing = true;

    protected function setUp(): void
    {
        $this->environment = 'studio';
    }

    protected function actAs(int $seat, string $action, array $args = []): void
    {
        if (!$this->isUndoing) {
            $this->actOnce($seat, $action, $args);

            return;
        }
        $before = $this->picture();
        $this->actOnce($seat, $action, $args);
        $this->undo($seat);
        $this->assertSame($before, $this->picture(), "Taking back {$action} of seat {$seat}");
        $this->undone[] = $action;
        $this->actOnce($seat, $action, $args);
    }

    public function testEveryActionHasASituation(): void
    {
        $this->newGame();
        $classes = $this->h->read(fn(Game $game) => array_map(fn($state) => $state::class, $game->gamestate->states()));
        $methods = array_merge(...array_map(fn(string $class) => (new \ReflectionClass($class))->getMethods(), [Game::class, ...$classes]));
        $actions = array_unique(array_filter(
            array_map(fn($method) => $method->name, $methods),
            fn(string $name) => preg_match('/^act[A-Z]/', $name) === 1,
        ));

        $this->assertEqualsCanonicalizing(array_values($actions), [...array_keys(self::SCENARIOS), ...self::NO_MOVES]);
    }

    #[DataProvider('actions')]
    public function testAnActionCanBeTakenBack(string $action): void
    {
        $this->{self::SCENARIOS[$action]}();

        $this->assertContains($action, $this->undone);
    }

    public static function actions(): array
    {
        return array_combine(array_keys(self::SCENARIOS), array_map(fn(string $action) => [$action], array_keys(self::SCENARIOS)));
    }

    #[DataProvider('wholeGames')]
    public function testEveryMoveOfAWholeGameCanBeTakenBack(int $players, array $options): void
    {
        $this->newGame($players, $options);
        $this->h->keepNotifications = false;
        $this->h->requestSeed = 1;

        for ($moves = 0; $moves < 150 && $this->h->stateId() !== ST_STUDIO_GAME_OVER; $moves++) {
            $this->rest(isFighting: true);
        }

        $this->assertNotEmpty($this->undone);
    }

    public static function wholeGames(): array
    {
        return [
            'base game' => [4, []],
            'High Noon with ghosts' => [5, [
                OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY,
                OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN,
            ]],
            'Fistful with Dead Man' => [6, [
                OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY,
                OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN,
            ]],
        ];
    }

    public function testAFinishedStudioGameCanBeTakenBack(): void
    {
        $this->finishTheGame();

        $this->assertState('studioGameOver');
        $this->undo(1);
        $this->assertState('react', seat: 2);
        $this->assertSame(0, $this->player(1, fn($player) => $player->getUiData()['score']));
    }

    public function testTheDeadAreNotActiveWhenTheGameStops(): void
    {
        $this->isUndoing = false;
        $this->newGame();
        foreach ([2, 3, 4] as $seat) {
            $this->emptyHand($seat);
        }
        $this->eliminate(3);
        $this->eliminate(4);
        $this->inPlay(1, CARD_DYNAMITE);
        $this->hp(1, 3);
        $this->emptyHand(1);
        $this->give(1, CARD_MISSED);
        // The Dynamite comes back to the Sheriff and explodes: the player whose turn it is dies
        $this->stackDeck([CARD_STAGECOACH, CARD_SALOON, '5S']);
        $this->endTurn(1);
        $this->emptyHand(2);
        $this->give(2, CARD_MISSED);
        $this->endTurn(2);

        $this->assertState('studioGameOver', seat: 2);
    }

    public function testAFinishedStudioGameCanGoOnToTheResult(): void
    {
        $this->finishTheGame();

        $this->h->debug($this->playerId(1), 'debug_endGame');

        $this->assertSame(ST_GAME_END, $this->h->stateId());
    }

    public function testAPlayerWhoQuitsAStoppedGameEndsIt(): void
    {
        $this->finishTheGame();

        $this->h->zombie($this->h->activePlayerId());

        $this->assertSame(ST_GAME_END, $this->h->stateId());
    }

    public function testThereIsNoDebugUndoOutsideStudio(): void
    {
        $this->environment = 'prod';
        $this->newGame();

        $this->assertRefused(fn() => $this->undo(1));
    }

    private function finishTheGame(): void
    {
        $this->isUndoing = false;
        $this->newGame();
        $this->eliminate(3);
        $this->eliminate(4);
        $this->emptyHand(2);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 1);
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
    }

    // ── One situation for each action ────────────────────────────────────────

    private function takeAHit(): void
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_MISSED);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
    }

    private function dodgeABang(): void
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->play(1, $bang, target: 2);
        $this->react(2, $missed);
    }

    private function cancelAnEndOfTurn(): void
    {
        $this->table();
        $cards = $this->give(1, CARD_SALOON, CARD_STAGECOACH, CARD_DUEL, CARD_PANIC, CARD_JAIL);
        $this->endTurn(1);
        $this->actAs(1, 'actCancelEndTurn');
        $this->endTurn(1);
        $this->discardExcess(1, $cards[0]);
    }

    private function chooseCharacters(): void
    {
        $this->h = new \BgaTools\Harness\Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang', 'studio');
        $this->h->createTable([2001, 2002, 2003, 2004], [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE]);
        foreach ([1, 2, 3] as $seat) {
            $character = $this->player($seat, fn($player) => $player->getBothCharacters()[1]);
            $this->actAs($seat, 'actChooseCharacter', ['character' => $character]);
        }
    }

    private function declineHardLiquor(): void
    {
        $this->hardLiquor();
        $this->actAs(2, 'actDeclineHardLiquor');
    }

    private function drinkHardLiquor(): void
    {
        $this->hardLiquor();
        $this->actAs(2, 'actHardLiquorGainHP');
    }

    private function hardLiquor(): void
    {
        $this->table(event: CARD_HARD_LIQUOR);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 2);
        $this->endTurn(1);
    }

    private function dieInFrontOfPedroInTheDefaultOrder(): void
    {
        $this->dieInFrontOfPedro();
        $this->actAs(2, 'actDefautDiscardExcess');
    }

    private function dieInFrontOfPedroInAnOwnOrder(): void
    {
        [$saloon, $duel] = $this->dieInFrontOfPedro();
        $this->actAs(2, 'actDiscardEliminate', ['cards' => "{$duel};{$saloon}"]);
    }

    /** Returns the cards of the dying seat 2 */
    private function dieInFrontOfPedro(): array
    {
        $this->table(characters: [3 => PEDRO_RAMIREZ]);
        $cards = $this->give(2, CARD_SALOON, CARD_DUEL);
        $this->shoot(2);

        return $cards;
    }

    private function killADeputyAndKeepTheDefaultOrder(): void
    {
        $this->killADeputy();
        $this->actAs(1, 'actDefautDiscardVicePenalty');
    }

    private function killADeputyAndDiscardInAnOwnOrder(): void
    {
        $this->killADeputy();
        $this->actAs(1, 'actDiscardVicePenalty', ['cards' => implode(';', array_reverse($this->hand(1)))]);
    }

    private function killADeputy(): void
    {
        $this->table(players: 5, roles: [2 => DEPUTY]);
        $this->give(1, CARD_SALOON);
        $this->shoot(2);
    }

    private function meetTheDaltons(): void
    {
        $this->table(options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY]);
        $barrel = null;
        $this->reveal(CARD_DALTONS, function () use (&$barrel): void {
            [$barrel] = $this->inPlay(1, CARD_BARREL, CARD_SCOPE);
        });
        $this->actAs(1, 'actDiscardBlue', ['card' => $barrel]);
    }

    private function changeCardsAtTheRanch(): void
    {
        $this->table(event: CARD_RANCH);
        [$saloon] = $this->give(2, CARD_SALOON, CARD_MISSED);
        $this->endTurn(1);
        $this->actAs(2, 'actDiscardCardsRanch', ['cardIds' => (string) $saloon]);
    }

    private function ignoreTheRanch(): void
    {
        $this->table(event: CARD_RANCH);
        $this->endTurn(1);
        $this->pass(2);
    }

    private function drawFromTheDiscardPile(): void
    {
        $this->table(characters: [2 => PEDRO_RAMIREZ]);
        $this->discard(CARD_PANIC);
        $this->endTurn(1);
        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DISCARD]);
    }

    private function loseARussianRoulette(): void
    {
        $this->table(event: null, options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->reveal(CARD_RUSSIAN_ROULETTE, function (): void {
            $this->give(1, CARD_SALOON);
        });
        $this->pass(1);
    }

    private function guessAtThePeyote(): void
    {
        $this->table(event: CARD_PEYOTE);
        $this->stackDeck(['6H', '2S']);
        $this->endTurn(1);
        $this->actAs(2, 'actPeyoteGuess', ['isRed' => true]);
    }

    private function giveALifeToABloodBrother(): void
    {
        $this->table(event: CARD_BLOOD_BROTHERS);
        $this->hp(3, 2);
        $this->endTurn(1);
        $this->actAs(2, 'actReactBloodBrothers', ['playerId' => $this->playerId(3)]);
    }

    private function pickFromTheGeneralStore(): void
    {
        $this->table();
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        $this->play(1, $store);
        $this->select(1, $this->selection()[0]);
    }

    private function chooseCardsForABrawl(): void
    {
        $this->table(options: [OPTION_DODGE_CITY => 1]);
        $this->give(2, CARD_SALOON, CARD_DUEL);
        $this->inPlay(2, CARD_BARREL);
        [$scope] = $this->inPlay(3, CARD_SCOPE, CARD_MUSTANG);
        [$brawl, $jail] = $this->give(1, CARD_BRAWL, CARD_JAIL);
        $this->play(1, $brawl, another: $jail);
        $this->actAs(1, 'actBrawl', ['optionType' => 'player']);
        $this->actAs(1, 'actBrawl', ['optionType' => LOCATION_INPLAY, 'optionArg' => $scope]);
    }

    private function chooseForVera(): void
    {
        $this->table(characters: [2 => VERA_CUSTER], options: [OPTION_DODGE_CITY => 1]);
        $this->endTurn(1);
        $this->actAs(2, 'actChooseVeraCharacter', ['character' => WILLY_THE_KID]);
    }

    private function shareTheCardsOfTheDead(): void
    {
        $this->table(characters: [2 => VERA_CUSTER, 3 => VULTURE_SAM], options: [OPTION_DODGE_CITY => 1]);
        $this->h->arrange(fn() => Globals::setVeraCopy([$this->playerId(2) => VULTURE_SAM]));
        $this->give(4, CARD_SALOON);
        [$barrel] = $this->inPlay(4, CARD_BARREL);
        $this->shoot(4);
        $this->actAs(2, 'actShareCards', ['optionType' => LOCATION_INPLAY, 'optionArg' => $barrel]);
    }

    private function healWithSid(): void
    {
        $this->table(characters: [1 => SID_KETCHUM]);
        $this->hp(1, 2);
        $cards = $this->give(1, CARD_SALOON, CARD_STAGECOACH);
        $this->useAbility(1, ...$cards);
    }

    /**
     * Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself.
     */
    private function table(
        ?int $event = null,
        int $players = 4,
        array $characters = [],
        array $roles = [],
        array $options = [],
    ): void {
        $characters += [1 => WILLY_THE_KID];
        foreach ([SID_KETCHUM, SLAB_THE_KILLER, CALAMITY_JANET, ROSE_DOOLAN, BART_CASSIDY] as $i => $plain) {
            if ($i < $players && !in_array($plain, $characters, true)) {
                $characters[$i + 1] ??= $plain;
            }
        }
        if ($event !== null) {
            $options += [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY];
        }
        $this->newGame($players, $options, $characters, $roles);
        if ($event !== null) {
            $this->event($event);
        }
        foreach (range(1, $players) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    private function shoot(int $target): void
    {
        [$bang] = $this->give(1, CARD_BANG);
        $this->hp($target, 1);
        $this->play(1, $bang, target: $target);
        if ($this->state() === 'react') {
            $this->pass($target);
        }
    }

    private function undo(int $seat): void
    {
        $this->h->debug($this->playerId($seat), 'debug_undo');
    }

    /** Returns the rows and every player's page */
    private function picture(): array
    {
        $rows = DbState::capture(['bang_snapshot', 'log', 'gamelog', 'harness_sent', 'stats'], ['global' => ['3']]);
        $pages = [];
        foreach (Db::column('SELECT `player_id` FROM `player` ORDER BY `player_no`') as $playerId) {
            $page = $this->h->loadPage((int) $playerId);
            unset($page['notifications']);
            $pages[] = json_decode(json_encode($page), true);
        }

        return [$rows, $pages];
    }
}
