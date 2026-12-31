<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\Cards;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;

/**
 * What must hold of the table after any committed request. Reads only, and the rows themselves: the managers would take
 * hundreds of queries. A commit that adds a table, a global or an invariant adds its rule here.
 *
 * Each failure begins with the id of its rule, which stays the same for good: failures are grouped by it.
 */
final class Validate
{
    /** Tables are parked in these: an id or a name never changes. */
    public const STATES = [
        ST_PRE_CHOOSE_CHARACTER => 'preChooseCharacter',
        ST_CHOOSE_CHARACTER => 'chooseCharacter',
        ST_CHARACTER_SETUP => 'characterSetup',
        ST_NEXT_PLAYER => 'nextPlayer',
        ST_START_OF_TURN => 'startOfTurn',
        ST_NEW_EVENT => 'newEvent',
        ST_RESOLVE_START_OF_TURN_EVENT_EFFECT => 'resolveEventStartOfTurnEffect',
        ST_PRE_PHASE_ONE => 'prePhaseOne',
        ST_RESOLVE_BEFORE_PHASE_ONE_EVENT_EFFECT => 'resolveEventBeforePhaseOneEffect',
        ST_RESOLVE_BEFORE_PLAY_CARD_EFFECT => 'resolveBeforePlayCardEffect',
        ST_RESOLVE_END_OF_TURN_EVENTS => 'resolveEndOfTurnEventEffects',
        ST_PHASE_ONE_SETUP => 'phaseOneSetup',
        ST_PHASE_ONE_DRAW_CARDS => 'phaseOneDrawCards',
        ST_ACTIVE_DRAW_CARD => 'drawCard',
        ST_PLAY_CARD => 'playCard',
        ST_REACT => 'react',
        ST_REACT_BEER => 'reactBeer',
        ST_SELECT_CARD => 'selectCard',
        ST_RESOLVE_FLIPPED => 'resolveFlipped',
        ST_FLIP_CARD => 'flipCard',
        ST_TRIGGER_ABILITY => 'triggerAbility',
        ST_DRAW_FOR_CARD => 'drawForCard',
        ST_BRAWL_CHOOSE => 'brawlChoose',
        ST_VERA_CHOOSE => 'veraChoose',
        ST_SHARE_CARDS => 'shareCards',
        ST_DISCARD_EXCESS => 'discardExcess',
        ST_PRE_ELIMINATE_DISCARD => 'preEliminateDiscard',
        ST_PRE_ELIMINATE => 'preEliminate',
        ST_ELIMINATE => 'eliminate',
        ST_VICE_PENALTY => 'vicePenalty',
        ST_CHOOSE_AND_DISCARD_BLUE_CARD => 'chooseAndDiscardBlueCard',
        ST_DISCARD_BLUE_CARD => 'discardBlueCard',
        ST_BLOOD_BROTHERS => 'bloodBrothers',
        ST_HARD_LIQUOR => 'hardLiquor',
        ST_RANCH => 'ranch',
        ST_PEYOTE => 'peyote',
        ST_END_OF_TURN => 'endOfTurn',
        ST_RESOLVE_STACK => 'resolveStack',
        ST_STUDIO_GAME_OVER => 'studioGameOver',
        ST_GAME_END => 'gameEnd',
    ];

    /** Dealt to as many players as there are, from the first one on. */
    private const ROLES = [SHERIFF, OUTLAW, OUTLAW, RENEGADE, DEPUTY, OUTLAW, DEPUTY];

    /** States in which somebody on their last legs is dealt with. */
    private const DYING = [ST_REACT_BEER, ST_PRE_ELIMINATE_DISCARD, ST_ELIMINATE];

    public static function failures(Harness $h): array
    {
        return $h->read(function (Game $game): array {
            $players = [];
            foreach (Db::rows('SELECT * FROM `player`') as $row) {
                $players[(int) $row['player_id']] = $row;
            }
            $globals = array_column(Db::rows("SELECT * FROM `global_variables` WHERE `name` IN ('stack', 'stackCtx', 'greenPlayedThisTurn', 'abilityUses', 'veraCopy')"), 'value', 'name');
            $stack = json_decode($globals['stack'] ?? '[]', true);
            $ctx = json_decode($globals['stackCtx'] ?? '[]', true);
            $cards = Db::rows('SELECT * FROM `card`');
            $stateId = (int) $game->gamestate->getCurrentMainStateId();

            return [
                ...self::state($game),
                ...self::deck($cards),
                ...self::places($cards, $players, $stateId),
                ...self::inPlay($cards),
                ...self::greenCards($cards, json_decode($globals['greenPlayedThisTurn'] ?? '[]', true)),
                ...self::roles($players),
                ...self::lifePoints($players, $stack, $stateId),
                ...self::abilityUses(json_decode($globals['abilityUses'] ?? '[]', true)),
                ...self::copiedAbility(json_decode($globals['veraCopy'] ?? '[]', true), $players),
                ...self::eliminated($cards, $players, $stack, $ctx, $stateId),
                ...self::flow($game, $players, $stack, $ctx, $stateId),
                ...self::snapshots(),
            ];
        });
    }

    private static function isOver(int $stateId): bool
    {
        return $stateId === ST_GAME_END || $stateId === ST_STUDIO_GAME_OVER;
    }

    private static function snapshots(): array
    {
        $kept = (int) Db::value('SELECT COUNT(*) FROM `bang_snapshot`');

        return $kept > Snapshots::KEPT ? ["U1: {$kept} snapshots are kept"] : [];
    }

    private static function state(Game $game): array
    {
        $state = $game->gamestate->getCurrentMainState();

        return $state->type === StateType::GAME ? ["S1: the table rests in {$state->name}, where nobody can act"] : [];
    }

    private static function deck(array $cards): array
    {
        $expected = [];
        $expansions = [BASE_GAME, ...GameOptions::getExpansions()];
        foreach (array_keys(Cards::$classes) as $type) {
            $copies = Cards::getCardByType($type)->getCopies();
            foreach ($expansions as $expansion) {
                foreach ($copies[$expansion] ?? [] as $copy) {
                    $expected[] = "{$type} {$copy}";
                }
            }
        }
        $actual = array_map(fn(array $card) => "{$card['type']} {$card['value']}{$card['color']}", $cards);
        sort($expected);
        sort($actual);
        if ($actual === $expected) {
            return [];
        }
        $count = array_count_values($actual);
        $wanted = array_count_values($expected);
        $wrong = [];
        foreach (array_keys($count + $wanted) as $card) {
            if (($count[$card] ?? 0) !== ($wanted[$card] ?? 0)) {
                $wrong[] = sprintf('%d of %s instead of %d', $count[$card] ?? 0, $card, $wanted[$card] ?? 0);
            }
        }

        return ['C1: not the cards of the box (type, value and suit): ' . implode(', ', $wrong)];
    }

    private static function places(array $cards, array $players, int $stateId): array
    {
        $known = [LOCATION_DECK, LOCATION_DISCARD, LOCATION_SELECTION, LOCATION_FLIPPED];
        foreach (array_keys($players) as $pId) {
            array_push($known, LOCATION_HAND . "_{$pId}", LOCATION_INPLAY . "_{$pId}");
        }
        $failures = [];
        $count = array_fill_keys($known, 0);
        foreach ($cards as $card) {
            if (!isset($count[$card['card_location']])) {
                $failures[] = "C2: card {$card['card_id']} is in unknown '{$card['card_location']}'";
                continue;
            }
            $count[$card['card_location']]++;
        }
        if ($count[LOCATION_FLIPPED] !== 0) {
            $failures[] = "C3: {$count[LOCATION_FLIPPED]} flipped cards left in " . self::name($stateId);
        }
        if (!self::isOver($stateId) && ($count[LOCATION_SELECTION] !== 0) !== ($stateId === ST_SELECT_CARD)) {
            $failures[] = "C4: {$count[LOCATION_SELECTION]} cards to select from in " . self::name($stateId);
        }

        return $failures;
    }

    private static function inPlay(array $cards): array
    {
        $failures = [];
        $types = [];
        foreach ($cards as $card) {
            if (str_starts_with($card['card_location'], LOCATION_INPLAY . '_')) {
                $types[$card['card_location']][] = (int) $card['type'];
            }
        }
        foreach ($types as $place => $here) {
            if (count(array_unique($here)) !== count($here)) {
                $failures[] = "C5: two cards of a type in {$place}: " . implode(', ', $here);
            }
            $weapons = array_filter($here, fn(int $type) => Cards::getCardByType($type)->isWeapon());
            if (count($weapons) > 1) {
                $failures[] = "C6: more than one weapon in {$place}: " . implode(', ', $weapons);
            }
        }

        return $failures;
    }

    private static function greenCards(array $cards, array $playedThisTurn): array
    {
        $green = array_filter($cards, fn(array $card) => Cards::getCardByType((int) $card['type'])->getColor() === GREEN);
        $others = array_diff($playedThisTurn, array_column($green, 'card_id'));

        return $others === [] ? [] : ['C7: put in play as green cards, but they are not: ' . implode(', ', $others)];
    }

    private static function roles(array $players): array
    {
        $roles = array_map('intval', array_column($players, 'player_role'));
        $expected = array_slice(self::ROLES, 0, count($players));
        sort($roles);
        sort($expected);

        return $roles === $expected ? [] : ['P1: roles ' . implode(', ', $roles) . ' instead of ' . implode(', ', $expected)];
    }

    private static function lifePoints(array $players, array $stack, int $stateId): array
    {
        $failures = [];
        foreach ($players as $pId => $row) {
            if ((int) $row['player_character_chosen'] === 0) {
                continue;
            }
            $hp = (int) $row['player_hp'];
            if ($hp > (int) $row['player_bullets']) {
                $failures[] = "P2: player {$pId} has {$hp} life points of {$row['player_bullets']}";
            }
            // Ghost Town brings them back with none
            if ($hp > 0 || self::isOver($stateId) || self::isDead($row) || (int) $row['player_unconscious'] === LIVING_DEAD) {
                continue;
            }
            $isBeingDealtWith = array_filter($stack, fn(array $atom) => ($atom['pId'] ?? null) === $pId && in_array($atom['state'], self::DYING, true)) !== [];
            if (!$isBeingDealtWith) {
                $failures[] = "P3: player {$pId} lives on with {$hp} life points";
            }
        }

        return $failures;
    }

    /** Only abilities of one's own turn are limited */
    private static function abilityUses(array $uses): array
    {
        $current = (int) Db::value('SELECT `player_id` FROM `rules` ORDER BY `id` DESC LIMIT 1');
        $others = array_diff(array_keys($uses), [$current]);

        return $others === [] ? [] : ["P6: abilities counted in the turn of player {$current}: of " . implode(', ', $others)];
    }

    /** $copy: player id => character */
    private static function copiedAbility(array $copy, array $players): array
    {
        $failures = [];
        foreach ($copy as $pId => $character) {
            if ((int) $players[$pId]['player_character'] !== VERA_CUSTER || self::isDead($players[$pId])) {
                $failures[] = "P7: player {$pId} has a copied ability, but is not Vera Custer or out of the game";
            }
            $others = array_diff_key($players, [$pId => true]);
            if (!in_array($character, array_map('intval', array_column($others, 'player_character')), true)) {
                $failures[] = "P7: player {$pId} has the ability of character {$character}, who was never in the game";
            }
        }

        return $failures;
    }

    private static function eliminated(array $cards, array $players, array $stack, array $ctx, int $stateId): array
    {
        $failures = [];
        foreach (array_keys(array_filter($players, self::isDead(...))) as $pId) {
            $places = [LOCATION_HAND . "_{$pId}", LOCATION_INPLAY . "_{$pId}"];
            $left = array_filter($cards, fn(array $card) => in_array($card['card_location'], $places, true));
            if ($left !== []) {
                $failures[] = "P4: eliminated player {$pId} has " . count($left) . ' cards';
            }
            foreach ($stack as $atom) {
                // The Sheriff's penalty is still part of the Deputy's elimination
                $isPenalty = $stateId === ST_VICE_PENALTY && $atom['uid'] === $ctx['uid'];
                if (($atom['pId'] ?? null) === $pId && !$isPenalty) {
                    $failures[] = "P5: eliminated player {$pId} still has " . self::name($atom['state']) . ' to come';
                }
            }
        }

        return $failures;
    }

    private static function flow(Game $game, array $players, array $stack, array $ctx, int $stateId): array
    {
        // The first turn makes the Stack
        if (self::isOver($stateId) || $stateId === ST_CHOOSE_CHARACTER) {
            return [];
        }
        if ($stack === []) {
            return ['F1: the Stack is empty in ' . self::name($stateId)];
        }
        $failures = [];
        // A card played at several players makes one atom for each, all with the same uid
        $atoms = array_map(fn(array $atom) => $atom['uid'] . ' of ' . ($atom['pId'] ?? 'nobody'), $stack);
        if (count(array_unique($atoms)) !== count($atoms)) {
            $failures[] = 'F2: an atom is twice on the Stack: ' . implode(', ', array_diff_key($atoms, array_unique($atoms)));
        }
        foreach ($stack as $atom) {
            if (!isset(self::STATES[$atom['state']])) {
                $failures[] = "F3: an atom leads to unknown state {$atom['state']}";
            }
        }
        if (!in_array($ctx['uid'] ?? null, array_column($stack, 'uid'), true)) {
            $failures[] = 'F4: the current atom is not on the Stack: ' . json_encode($ctx);
        }
        $active = (int) $game->getActivePlayerId();
        $expected = $stateId === ST_VICE_PENALTY
            ? array_find_key($players, fn(array $row) => (int) $row['player_role'] === SHERIFF)
            : (isset($ctx['pId']) ? (int) $ctx['pId'] : null);
        if ($active !== $expected) {
            $failures[] = "F5: player {$active} is active in " . self::name($stateId) . ', not ' . ($expected ?? 'nobody');
        }

        return $failures;
    }

    private static function isDead(array $player): bool
    {
        return (int) $player['player_eliminated'] === 1 || (int) $player['player_unconscious'] === DEAD_GHOST;
    }

    private static function name(int $stateId): string
    {
        return self::STATES[$stateId] ?? "state {$stateId}";
    }
}
