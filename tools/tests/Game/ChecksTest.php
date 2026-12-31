<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Game;
use BgaTools\Harness\Db;
use BgaTools\Tests\Game\Checks\Payloads;
use BgaTools\Tests\Game\Checks\Validate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** {@see Validate} and {@see Payloads}, which run after every request of the other tests, do catch what they are for. */
final class ChecksTest extends TestCase
{
    use PlaysTheGame;

    public function testNoStateHasLostItsIdOrName(): void
    {
        $this->newGame();
        $states = $this->h->read(fn(Game $game) => array_map(fn($state) => $state->name, $game->gamestate->states()));
        $expected = Validate::STATES;
        ksort($states);
        ksort($expected);

        $this->assertSame($expected, $states);
    }

    /**
     * The Sheriff, in seat 1, is at playCard.
     */
    #[DataProvider('brokenTables')]
    public function testABrokenTableIsNoticed(array $rules, string ...$sql): void
    {
        $this->newGame();
        $this->assertSame([], Validate::failures($this->h));
        foreach ($sql as $statement) {
            Db::query($statement);
        }

        $this->assertSame($rules, self::rules(Validate::failures($this->h)));
    }

    public static function brokenTables(): array
    {
        $stack = fn(string $change): string => "UPDATE `global_variables` SET `value` = {$change} WHERE `name` = 'stack'";
        $equip = fn(int ...$types): string => "UPDATE `card` SET `card_location` = 'inPlay_2002' WHERE `type` IN (" . implode(', ', $types) . ')';

        return [
            'in a game state' => [['S1'], 'UPDATE `global` SET `global_value` = ' . ST_NEXT_PLAYER . ' WHERE `global_id` = 1'],
            'a card lost' => [['C1'], "DELETE FROM `card` WHERE `card_location` = 'deck' LIMIT 1"],
            'too many snapshots' => [['U1'], "INSERT INTO `bang_snapshot` (`data`) SELECT '' FROM `card` `a`, `card` `b` LIMIT 301"],
            'a card of another suit' => [['C1'], "UPDATE `card` SET `color` = 'H' WHERE `color` = 'S' LIMIT 1"],
            'a hand of nobody' => [['C2'], "UPDATE `card` SET `card_location` = 'hand' WHERE `card_location` = 'deck' LIMIT 1"],
            'a card left flipped' => [['C3'], "UPDATE `card` SET `card_location` = 'flipped' WHERE `card_location` = 'deck' LIMIT 1"],
            'a card left to select' => [['C4'], "UPDATE `card` SET `card_location` = 'selection' WHERE `card_location` = 'deck' LIMIT 1"],
            'two Barrels' => [['C5'], $equip(CARD_BARREL)],
            'two weapons' => [['C6'], $equip(CARD_REMINGTON, CARD_WINCHESTER)],
            'a blue card that waits a turn' => [
                ['C7'],
                "UPDATE `global_variables` SET `value` = (SELECT JSON_ARRAY(MIN(`card_id`)) FROM `card` WHERE `type` = " . CARD_BARREL . ") WHERE `name` = 'greenPlayedThisTurn'",
            ],
            'two Sheriffs' => [['P1'], 'UPDATE `player` SET `player_role` = ' . SHERIFF . ' WHERE `player_id` = 2002'],
            'too many life points' => [['P2'], 'UPDATE `player` SET `player_hp` = `player_bullets` + 1 WHERE `player_id` = 2002'],
            'alive with no life points' => [['P3'], 'UPDATE `player` SET `player_hp` = 0 WHERE `player_id` = 2002'],
            'cards of the dead' => [['P4'], 'UPDATE `player` SET `player_eliminated` = 1 WHERE `player_id` = 2002'],
            'cards of a possible ghost' => [['P4'], 'UPDATE `player` SET `player_unconscious` = ' . DEAD_GHOST . ' WHERE `player_id` = 2002'],
            'a turn of the dead' => [
                ['P5'],
                "UPDATE `card` SET `card_location` = 'discard' WHERE `card_location` = 'hand_2001'",
                'UPDATE `player` SET `player_eliminated` = 1 WHERE `player_id` = 2001',
            ],
            'an ability used in the turn of another' => [['P6'], "UPDATE `global_variables` SET `value` = '{\"2002\":1}' WHERE `name` = 'abilityUses'"],
            'an empty Stack' => [['F1'], $stack("'[]'")],
            'an atom twice' => [['F2'], $stack("JSON_ARRAY_APPEND(`value`, '$', JSON_EXTRACT(`value`, '$[0]'))")],
            'an atom to nowhere' => [['F3'], $stack("JSON_SET(`value`, '$[1].state', 98)")],
            'the current atom gone' => [['F4'], $stack("JSON_REMOVE(`value`, '$[0]')")],
            'the wrong player active' => [['F5'], 'UPDATE `global` SET `global_value` = 2002 WHERE `global_id` = 2'],
        ];
    }

    #[DataProvider('notifications')]
    public function testABadNotificationIsNoticed(array $rules, string $type, string $log, array $args): void
    {
        $sent = ['player' => null, 'type' => $type, 'log' => $log, 'args' => $args];

        $this->assertSame($rules, self::rules(Payloads::failures([$sent])));
    }

    public static function notifications(): array
    {
        return [
            'fine' => [[], 'cardPlayed', '${player_name} plays a card', ['player_name' => 'A', 'msgYou' => '${You} play a card']],
            'a type nobody knows' => [['N1'], 'cardPlaid', '', []],
            'a log with a hole' => [['N2'], 'debug', '${player_name} plays ${card_name}', ['player_name' => 'A']],
            'a hole for the player only' => [['N2'], 'debug', 'A plays a card', ['msgYou' => '${You} play ${card_name}']],
            'a line inside a line' => [
                [],
                'debug',
                '${log_line} (${ability_name} ability)',
                ['log_line' => ['log' => '${player_name} draws', 'args' => ['player_name' => 'A', 'msgYou' => '${You} draw']], 'ability_name' => 'B'],
            ],
            'a hole in the line inside' => [['N2'], 'debug', '${log_line}', ['log_line' => ['log' => '${player_name} draws', 'args' => []]]],
            'a text nobody sees' => [[], 'debug', '', ['msgYou' => '${You} play ${card_name}']],
            'a state' => [[], 'gameStateChange', '', ['args' => ['msgActive' => '${you} may react to ${src_name}', 'src_name' => 'BANG!']]],
            'a state with a hole' => [['N2'], 'gameStateChange', '', ['args' => ['msgInactive' => '${actplayer} may react to ${src_name}']]],
            'too much' => [['N3'], 'debug', '', ['x' => str_repeat('x', Payloads::REQUEST_LIMIT)]],
        ];
    }

    /** Returns the ids of the rules broken */
    private static function rules(array $failures): array
    {
        return array_values(array_unique(array_map(fn(string $failure) => strstr($failure, ':', true), $failures)));
    }
}
