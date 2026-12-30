<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\AbstractEventCard;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;

/**
 * Drives the real game. Players are named by their seat, from 1 in turn order; a card by its type (`CARD_BANG`) or by
 * its value and suit (`'QH'`), and always a real one of the 80.
 */
trait PlaysTheGame
{
    /** Player id of seat 1; the others follow. */
    private const FIRST_PLAYER = 2001;

    /** By number of players, as {@see Players::setupNewGame()} slices them. */
    private const ROLES = [SHERIFF, OUTLAW, OUTLAW, RENEGADE, DEPUTY, OUTLAW, DEPUTY];

    /** Nobody who draws cards or flips them in their own way. */
    private const PLAIN_CHARACTERS = [
        SID_KETCHUM, WILLY_THE_KID, SLAB_THE_KILLER, VULTURE_SAM, CALAMITY_JANET, ROSE_DOOLAN, BART_CASSIDY,
    ];

    protected Harness $h;

    /** What `getBgaEnvironment()` answers at the next table. */
    private string $environment = 'prod';

    /** @var array<int, true> cards a test has put somewhere: {@see findCard()} leaves them there */
    private array $placed = [];

    /** @var list<array{player: ?int, type: string, log: string, args: array}> what the last action sent */
    private array $sent = [];

    protected function tearDown(): void
    {
        if (isset($this->h)) {
            $this->h->dropTable();
            $this->h->release();
            unset($this->h);
        }
    }

    // ── Setting up ───────────────────────────────────────────────────────────

    /**
     * A table in the Sheriff's first turn: at playCard, or at the choice their character has in phase one.
     *
     * @param array<int, int> $options    option id => value
     * @param array<int, int> $characters seat => character; the other seats get plain ones
     * @param array<int, int> $roles      seat => role; the other seats share what is left, the Sheriff first
     */
    protected function newGame(int $players = 4, array $options = [], array $characters = [], array $roles = [], int $seed = 1): void
    {
        $seats = range(1, $players);
        $roles = self::fillSeats($seats, $roles, array_slice(self::ROLES, 0, $players), 'role');
        $everyCharacter = [...self::PLAIN_CHARACTERS, ...array_diff(range(PAUL_REGRET, LUCKY_DUKE), self::PLAIN_CHARACTERS)];
        $characters = self::fillSeats($seats, $characters, $everyCharacter, 'character');

        $this->placed = [];
        $this->sent = [];
        $this->h = $this->openHarness();
        // The choice of characters comes before any card is dealt: roles and characters can still change there
        $this->h->createTable(array_map($this->playerId(...), $seats), [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE] + $options, $seed);
        $this->h->arrange(function (Game $game) use ($seats, $roles, $characters, $everyCharacter): void {
            $notInPlay = array_values(array_diff($everyCharacter, $characters));
            foreach ($seats as $i => $seat) {
                Players::DB()->update([
                    'player_role' => $roles[$seat],
                    'player_character' => $characters[$seat],
                    'player_alt_character' => $notInPlay[$i],
                ], $this->playerId($seat));
            }
            $game->gamestate->changeActivePlayer($this->playerId(array_search(SHERIFF, $roles, true)));
            foreach ($seats as $seat) {
                $game->gamestate->setPlayerNonMultiactive($this->playerId($seat), ST_CHARACTER_SETUP);
            }
        });
    }

    /** The harness a new table is set up on; the local client's arranger has its own (tools/bga-client). */
    protected function openHarness(): Harness
    {
        $h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang', $this->environment);
        Watch::over($h);

        return $h;
    }

    /**
     * @param list<int>       $seats
     * @param array<int, int> $wanted    seat => value
     * @param list<int>       $available in the order the other seats take them
     * @return array<int, int> seat => value
     */
    private static function fillSeats(array $seats, array $wanted, array $available, string $what): array
    {
        foreach ($wanted as $seat => $value) {
            $key = array_search($value, $available, true);
            if ($key === false || !in_array($seat, $seats, true)) {
                throw new \LogicException("Seat {$seat} cannot have {$what} {$value} at this table");
            }
            unset($available[$key]);
        }
        foreach ($seats as $seat) {
            $wanted[$seat] ??= array_shift($available);
        }

        return $wanted;
    }

    // ── Arranging ────────────────────────────────────────────────────────────

    /** @return list<int> the ids of the cards added to the hand, in the order asked */
    protected function give(int $seat, int|string ...$cards): array
    {
        return $this->place($cards, function (int $id) use ($seat): void {
            $hand = [LOCATION_HAND, $this->playerId($seat)];
            Cards::move($id, $hand, null, Cards::getExtremePosition(true, $hand) + 1);
        });
    }

    /** @return list<int> the ids of the cards now in front of the player, in the order asked */
    protected function inPlay(int $seat, int|string ...$cards): array
    {
        return $this->place($cards, fn(int $id) => Cards::equip($id, $this->playerId($seat)));
    }

    protected function emptyHand(int $seat): void
    {
        $this->h->arrange(fn() => Cards::discardMany(Players::get($this->playerId($seat))->getHand()));
    }

    protected function hp(int $seat, int $hp): void
    {
        $this->h->arrange(function () use ($seat, $hp): void {
            $bullets = Players::get($this->playerId($seat))->getBullets();
            if ($hp < 1 || $hp > $bullets) {
                throw new \LogicException("Seat {$seat} has 1 to {$bullets} life points, not {$hp}");
            }
            Players::DB()->update(['player_hp' => $hp], $this->playerId($seat));
        });
    }

    /** Leaves the player out of the game, with no card and without anything an elimination sets off. */
    protected function eliminate(int $seat): void
    {
        $this->emptyHand($seat);
        $this->h->arrange(function () use ($seat): void {
            Players::DB()->update(['player_eliminated' => 1, 'player_unconscious' => DEAD_GHOST, 'player_hp' => 0], $this->playerId($seat));
        });
    }

    /**
     * @param list<int|string> $cards the next cards drawn or flipped, first one first
     * @return list<int> their ids
     */
    protected function stackDeck(array $cards): array
    {
        return array_reverse($this->place(array_reverse($cards), fn(int $id) => Cards::putOnDeck($id)));
    }

    /**
     * @return list<int> the ids of the cards put on the discard pile, in the order asked: the last one is on top
     */
    protected function discard(int|string ...$cards): array
    {
        return $this->place($cards, fn(int $id) => Cards::discard($id));
    }

    /**
     * From the Sheriff's turn, goes once round a table of four to have the card revealed as the next event.
     *
     * @param ?callable(): void $before arranges the table just before the reveal
     */
    protected function reveal(int $type, ?callable $before = null): void
    {
        $this->event($type);
        $this->h->arrange(function (): void {
            EventCards::insertOnTop(EventCards::getActive()->getId(), LOCATION_EVENTS_DECK);
        });
        foreach (range(1, 3) as $seat) {
            $this->endTurn($seat);
        }
        if ($before !== null) {
            $before();
        }
        $this->endTurn(4);
    }

    /**
     * Makes a card the active event, and gives the current turn its rules. What the card does on being revealed or at an
     * earlier moment of the turn doesn't happen: the next turn has it all, except what comes with the reveal.
     */
    protected function event(int $type): void
    {
        $this->h->arrange(function () use ($type): void {
            $card = EventCards::getSelectQuery()->where('type', $type)->getSingle() ?? $this->swapEventIn($type);
            EventCards::insertOnTop($card->getId(), LOCATION_EVENTS_DISCARD);
            Rules::setNewTurnRules(Players::get(Rules::getCurrentPlayerId()), EventCards::getActive());
        });
    }

    /** With both expansions only some of their cards are in the game: this one takes the place of another. */
    private function swapEventIn(int $type): AbstractEventCard
    {
        $wanted = EventCards::getCardByType($type);
        $isPossible = count(GameOptions::getEventExpansions()) === 2 && (!$wanted->isResurrectionEffect() || GameOptions::isResurrection());
        $other = $isPossible
            ? EventCards::getInLocation(LOCATION_EVENTS_DECK)->filter(fn($card) => (bool) $card->isLastCard() === (bool) $wanted->isLastCard())->first()
            : null;
        if (!$other) {
            throw new \LogicException("Event {$type} is not in the game with this table's options");
        }
        EventCards::DB()->update(['type' => $type], $other->getId());

        return EventCards::get($other->getId());
    }

    /**
     * @param array<int|string>   $cards
     * @param callable(int): void $move
     * @return list<int>
     */
    private function place(array $cards, callable $move): array
    {
        $ids = [];
        $this->h->arrange(function () use ($cards, $move, &$ids): void {
            foreach ($cards as $wanted) {
                $id = $this->findCard($wanted);
                $this->placed[$id] = true;
                $move($id);
                $ids[] = $id;
            }
        });

        return $ids;
    }

    /**
     * From the deck, else the discard pile, else a hand it was dealt to, which gets another card for it. Never a card
     * the test has placed, unless it has been discarded since.
     */
    private function findCard(int|string $wanted): int
    {
        $isWanted = fn(AbstractCard $card): bool => is_int($wanted)
            ? $card->getType() === $wanted
            : $card->getCopyValue() . $card->getSuit() === $wanted;
        $isFree = fn(AbstractCard $card): bool => !isset($this->placed[$card->getId()]);

        $deck = Cards::getInLocation(LOCATION_DECK)->filter($isFree);
        $card = $deck->filter($isWanted)->first() ?: Cards::getInLocation(LOCATION_DISCARD)->filter($isWanted)->first();
        if ($card) {
            return $card->getId();
        }
        foreach (Players::getAll() as $player) {
            $card = $player->getHand()->filter($isFree)->filter($isWanted)->first();
            if ($card) {
                Cards::move($deck->first()->getId(), [LOCATION_HAND, $player->getId()]);

                return $card->getId();
            }
        }
        throw new \LogicException("No card {$wanted} left to place");
    }

    // ── Actions: one request each, with the parameters the client sends ──────

    /**
     * @param ?int $target       seat of the player clicked
     * @param ?int $targetCard   id of the card in play clicked, instead of a player
     * @param ?int $secondCard   id of the second BANG! (Sniper)
     * @param ?int $another      id of the card discarded together with it ("discard another card" symbol)
     */
    protected function play(int $seat, int $id, ?int $target = null, ?int $targetCard = null, ?int $secondCard = null, ?int $another = null): void
    {
        if ($target !== null && $targetCard !== null) {
            throw new \LogicException('The client sends a player or a card in play, not both');
        }
        $args = ['id' => $id];
        if ($target !== null) {
            $args += ['player' => $this->playerId($target), 'optionType' => 'player'];
        }
        if ($targetCard !== null) {
            $args += ['player' => $this->ownerInPlay($targetCard), 'optionType' => 'inPlay', 'optionArg' => $targetCard];
        }
        if ($secondCard !== null) {
            $args['secondCardId'] = $secondCard;
        }
        if ($another !== null) {
            $args['additionalCardId'] = $another;
        }
        $this->actAs($seat, 'actPlayCard', $args);
    }

    protected function react(int $seat, int ...$ids): void
    {
        $this->actAs($seat, 'actReact', ['cards' => implode(';', $ids)]);
    }

    /** The Pass button of the current state. */
    protected function pass(int $seat): void
    {
        $isRoulette = fn(): bool => $this->h->read(fn() => (Globals::getStackCtx()['type'] ?? null) === REACT_TYPE_RUSSIAN_ROULETTE);
        $this->actAs($seat, match ($this->state()) {
            'react' => $isRoulette() ? 'actPassEndRussianRoulette' : 'actPass',
            'reactBeer' => 'actPass',
            'bloodBrothers' => 'actReactBloodBrothers',
            'ranch' => 'actIgnoreRanch',
            default => throw new \LogicException("No Pass button in {$this->state()}"),
        });
    }

    /** @param int ...$ids the cards Sid Ketchum discards */
    protected function useAbility(int $seat, int ...$ids): void
    {
        $this->actAs($seat, 'actUseAbility', ['cards' => implode(';', $ids)]);
    }

    protected function select(int $seat, int ...$ids): void
    {
        $this->actAs($seat, 'actSelect', ['cards' => implode(';', $ids)]);
    }

    protected function endTurn(int $seat): void
    {
        $this->actAs($seat, 'actEndTurn');
    }

    protected function discardExcess(int $seat, int ...$ids): void
    {
        $this->actAs($seat, 'actDiscardExcess', ['cards' => implode(';', $ids)]);
    }

    /** @param array<string, mixed> $args */
    protected function actAs(int $seat, string $action, array $args = []): void
    {
        $this->sent = [];
        $this->sent = $this->h->act($this->playerId($seat), $action, $args);
    }

    // ── Reading ──────────────────────────────────────────────────────────────

    protected function playerId(int $seat): int
    {
        return self::FIRST_PLAYER + $seat - 1;
    }

    /** What `$fn` returns for the player's model, inside a request that leaves nothing behind. */
    protected function player(int $seat, callable $fn): mixed
    {
        return $this->h->read(fn() => $fn(Players::get($this->playerId($seat))));
    }

    /** @return list<int> */
    protected function hand(int $seat): array
    {
        return $this->player($seat, fn($player) => array_values($player->getHand()->getIds()));
    }

    /** @return list<int> */
    protected function cardsInPlay(int $seat): array
    {
        return $this->player($seat, fn($player) => array_values($player->getCardsInPlay()->getIds()));
    }

    protected function activeEvent(): ?int
    {
        return $this->h->read(fn() => EventCards::getActive()?->jsonSerialize()['type']);
    }

    protected function state(): string
    {
        return $this->h->read(fn(Game $game) => $game->gamestate->getCurrentMainState()->name);
    }

    private function ownerInPlay(int $cardId): int
    {
        return $this->h->read(function () use ($cardId): int {
            foreach (Players::getAll() as $player) {
                if (in_array($cardId, $player->getCardsInPlay()->getIds())) {
                    return $player->getId();
                }
            }
            throw new \LogicException("Card {$cardId} is not in play");
        });
    }

    /** @return array<int, ?array> card id => what the client is offered for it */
    protected function options(int $seat): array
    {
        return array_column($this->player($seat, fn($player) => $player->getHandOptions())['cards'], 'options', 'id');
    }

    /** @return list<int> player ids */
    protected function offeredTargets(int $seat, int $id): array
    {
        return array_values($this->options($seat)[$id]['targets']);
    }

    /** @return list<int> */
    protected function discardPile(): array
    {
        return $this->h->read(fn() => array_values(Cards::getInLocation(LOCATION_DISCARD)->getIds()));
    }

    /** @return list<int> */
    protected function selection(): array
    {
        return $this->h->read(fn() => array_values(Cards::getSelection()->getIds()));
    }

    /** @return list<int> ids of the cards the last action named to the whole table as drawn */
    protected function cardsShownToEverybody(): array
    {
        $ids = [];
        foreach ($this->sent as $notification) {
            if ($notification['player'] === null && $notification['type'] === 'cardsGained') {
                $cards = json_decode(json_encode($notification['args']['cards'] ?? []), true);
                array_push($ids, ...array_column($cards, 'id'));
            }
        }

        return $ids;
    }

    // ── Asserting ────────────────────────────────────────────────────────────

    protected function assertState(string $name, ?int $seat = null): void
    {
        $this->assertSame($name, $this->state());
        if ($seat !== null) {
            $active = $this->h->read(fn(Game $game) => array_map('intval', $game->gamestate->getActivePlayerList()));
            $this->assertContains($this->playerId($seat), $active, "Seat {$seat} is not active in {$name}");
        }
    }

    protected function assertHp(int $seat, int $hp): void
    {
        $this->assertSame($hp, $this->player($seat, fn($player) => $player->getHp()), "Life points of seat {$seat}");
    }

    protected function assertNotOffered(int $seat, int $id): void
    {
        $this->assertArrayNotHasKey($id, $this->options($seat));
    }

    /** @param int ...$types every card in the hand, in any order */
    protected function assertHand(int $seat, int ...$types): void
    {
        $hand = $this->player($seat, fn($player) => array_values($player->getHand()->map(fn($card) => $card->getType())->toArray()));
        $this->assertEqualsCanonicalizing($types, $hand, "Hand of seat {$seat}");
    }

    /** The last action wrote `$text` to somebody's log, in English and with its arguments filled in. */
    protected function assertLog(string $text): void
    {
        $lines = array_filter(array_map(self::logLine(...), $this->sent), fn(string $line) => $line !== '');
        $this->assertStringContainsString($text, implode("\n", $lines));
    }

    /** @param class-string<\Throwable> $exception */
    protected function assertRefused(callable $action, string $exception = \BgaSystemException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e);

            return;
        }
        $this->fail('The action was accepted');
    }

    /** @param array{log: string, args: array} $notification */
    private static function logLine(array $notification): string
    {
        return preg_replace_callback(
            '/\$\{(\w+)}/',
            function (array $match) use ($notification): string {
                $value = $notification['args'][$match[1]] ?? null;

                return is_scalar($value) ? (string) $value : $match[0];
            },
            $notification['log'],
        );
    }
}
