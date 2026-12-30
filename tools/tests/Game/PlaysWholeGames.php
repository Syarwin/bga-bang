<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Game;
use BgaTools\Harness\Harness;

/**
 * Plays a table on by itself. Every player rests: does the least the game lets them, always the same way, from what
 * the state offers them. With `$isShooting` they also play each BANG! they can, at the first player in range. With
 * `$isFighting` they play every card they can, at the first target, and react to what is played at them.
 */
trait PlaysWholeGames
{
    use PlaysTheGame;

    /** @return int the number of moves it took */
    protected function playToTheEnd(bool $isShooting = false, bool $isFighting = false, int $maxMoves = 2000): int
    {
        for ($moves = 0; $moves < $maxMoves; $moves++) {
            if ($this->h->stateId() === ST_GAME_END) {
                return $moves;
            }
            $this->rest($isShooting, $isFighting);
        }
        $this->fail("The game is still in {$this->state()} after {$maxMoves} moves");
    }

    protected function rest(bool $isShooting = false, bool $isFighting = false): void
    {
        $seat = $this->activeSeat();
        $args = $this->argsOf($seat);
        $offered = $args['_private'] ?? [];
        match ($state = $this->state()) {
            'playCard' => $this->playOrEndTurn($seat, $offered['cards'], $isShooting, $isFighting),
            'react' => $isFighting ? $this->reactOrPass($seat, $offered['cards'], $offered['cards'][0]['amount'] ?? 0) : $this->pass($seat),
            'reactBeer' => $isFighting ? $this->reactOrPass($seat, $offered['cards'], $args['n']) : $this->pass($seat),
            'bloodBrothers', 'ranch' => $this->pass($seat),
            'drawCard' => $this->actAs($seat, 'actDraw', ['selected' => (string) array_slice($offered['options'], $isFighting ? 0 : -1)[0]]),
            'selectCard' => $this->select($seat, ...self::firstIds($args['cards'] ?: $offered['cards'], $args['amountToPick'])),
            'discardExcess' => $this->discardExcess($seat, ...self::firstIds($offered, $args['amount'])),
            'preEliminate' => $this->actAs($seat, 'actDefautDiscardExcess'),
            'vicePenalty' => $this->actAs($seat, 'actDefautDiscardVicePenalty'),
            'chooseAndDiscardBlueCard' => $this->actAs($seat, 'actDiscardBlue', ['card' => $offered['cards'][0]['id']]),
            'brawlChoose' => $this->actAs($seat, 'actBrawl', ['optionType' => LOCATION_INPLAY, 'optionArg' => $args['cards'][0]['id']]),
            'hardLiquor' => $this->actAs($seat, 'actDeclineHardLiquor'),
            'peyote' => $this->actAs($seat, 'actPeyoteGuess', ['isRed' => true]),
            default => throw new \LogicException("Nobody knows how to rest in {$state}"),
        };
    }

    /**
     * The state's args as the player's client gets them. {@see Harness::loadPage()} has them too, but with `getAllDatas()`,
     * which takes twice as long as the move itself.
     */
    private function argsOf(int $seat): array
    {
        $pId = $this->playerId($seat);
        $args = $this->h->read(fn(Game $game) => json_encode(
            Harness::argsFor($game->gamestate->getCurrentMainState()->getArgs(), $pId, isActive: true),
            JSON_THROW_ON_ERROR,
        ), $pId);

        return json_decode($args, true) ?? [];
    }

    /** @param list<array{id: int, options: array}> $cards */
    private function playOrEndTurn(int $seat, array $cards, bool $isShooting, bool $isFighting): void
    {
        // What Law Of The West asks for goes first
        usort($cards, fn(array $a, array $b) => ($b['mustPlay'] ?? false) <=> ($a['mustPlay'] ?? false));
        foreach ($cards as $card) {
            $isShot = $isShooting && ($card['type'] ?? null) === CARD_BANG && $card['options']['targets'] !== [];
            if ($isShot || ($isFighting && $this->hasTarget($seat, $card)) || ($card['mustPlay'] ?? false)) {
                $this->playAtTheFirstTarget($seat, $card);

                return;
            }
        }
        $this->endTurn($seat);
    }

    /** @param list<array{id: int}> $cards */
    private function reactOrPass(int $seat, array $cards, int $amount): void
    {
        $ids = self::firstIds($cards, $amount);
        $ids === [] ? $this->pass($seat) : $this->react($seat, ...$ids);
    }

    /** @param array{id: int, options: array} $card */
    private function hasTarget(int $seat, array $card): bool
    {
        $types = $card['options']['target_types'] ?? [];
        if (in_array(TARGET_NONE, $types, true)) {
            return true;
        }
        $others = array_diff(array_map($this->seatOf(...), $card['options']['targets'] ?? []), [$seat]);

        return in_array(TARGET_PLAYER, $types, true)
            ? $others !== []
            : array_any($others, fn(int $target) => $this->hand($target) !== [] || $this->cardsInPlay($target) !== []);
    }

    /** @param array{id: int, options: array} $card */
    private function playAtTheFirstTarget(int $seat, array $card): void
    {
        $types = $card['options']['target_types'];
        $another = $card['options']['additional_cards'][0] ?? null;
        if (in_array(TARGET_NONE, $types, true)) {
            $this->play($seat, $card['id'], another: $another);

            return;
        }
        // The Sniper offers some BANG! only together with another one
        $second = $card['options']['with_another_card'] ?? null;
        $secondCard = $second['strict'] ?? false ? $second['cards'][0]['id'] : null;
        $targets = array_map($this->seatOf(...), array_values($card['options']['targets']));
        // Themselves only when there is nobody else
        usort($targets, fn(int $a, int $b) => ($a === $seat) <=> ($b === $seat));
        foreach ($targets as $target) {
            if (in_array(TARGET_PLAYER, $types, true) || $this->hand($target) !== []) {
                $this->play($seat, $card['id'], target: $target, secondCard: $secondCard, another: $another);

                return;
            }
            if ($this->cardsInPlay($target) !== []) {
                $this->play($seat, $card['id'], targetCard: $this->cardsInPlay($target)[0], another: $another);

                return;
            }
        }
        throw new \LogicException("Card {$card['id']} has no target, but seat {$seat} must play it");
    }

    protected function activeSeat(): int
    {
        return $this->seatOf($this->h->activePlayerId());
    }

    private function seatOf(int $playerId): int
    {
        return $playerId - self::FIRST_PLAYER + 1;
    }

    /**
     * @param list<array{id: int}> $cards
     * @return list<int>
     */
    private static function firstIds(array $cards, int $amount): array
    {
        return array_column(array_slice($cards, 0, $amount), 'id');
    }
}
