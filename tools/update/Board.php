<?php
declare(strict_types=1);

namespace BgaTools\Update;

use BgaTools\Harness\Db;

/**
 * A table of the old schema read and arranged with plain SQL: the schema is frozen, so none of this rots. Only for the
 * process that runs old code, whose constants it uses.
 */
final class Board
{
    private const FIRST_PLAYER = 2001;

    /** @return list<int> */
    public static function seats(int $players): array
    {
        return range(self::FIRST_PLAYER, self::FIRST_PLAYER + $players - 1);
    }

    public function state(): int
    {
        return $this->framework(1);
    }

    public function activeId(): int
    {
        return $this->framework(2);
    }

    /** A column of the active player's row. */
    public function active(string $column): int
    {
        return (int) Db::value("SELECT `{$column}` FROM `player` WHERE `player_id` = {$this->activeId()}");
    }

    public function count(string $table, string $where): int
    {
        return (int) Db::value("SELECT COUNT(*) FROM `{$table}` WHERE {$where}");
    }

    public function multiactive(): int
    {
        return $this->count('player', '`player_is_multiactive` = 1');
    }

    /** A variable of the old `Core/Globals`, null while the game has not used it. */
    public function variable(string $name): mixed
    {
        $value = Db::value('SELECT `value` FROM `global_variables` WHERE `name` = ' . Db::quote($name));

        return $value === null ? null : json_decode($value, true);
    }

    /** The Stack atom being resolved. */
    public function ctx(): array
    {
        return $this->variable('stackCtx') ?? [];
    }

    /** @return list<array> */
    public function atoms(int $state): array
    {
        return array_values(array_filter($this->variable('stack') ?? [], fn(array $atom) => $atom['state'] === $state));
    }

    /** The type of the card that started what is being resolved. */
    public function source(): ?int
    {
        $type = $this->ctx()['src']['type'] ?? null;

        return $type === null ? null : (int) $type;
    }

    public function handHas(int $playerId, int $type): bool
    {
        return $this->count('card', "`card_location` = 'hand_{$playerId}' AND `type` = {$type}") > 0;
    }

    public function event(): ?int
    {
        $type = Db::value("SELECT `type` FROM `events` WHERE `card_location` = 'eventDiscard' ORDER BY `card_state` DESC LIMIT 1");

        return $type === null ? null : (int) $type;
    }

    public function bangsLeft(): int
    {
        return (int) Db::value('SELECT `bangs_amount_left` FROM `rules` ORDER BY `id` DESC LIMIT 1');
    }

    /** The card turns up at the next reveal. */
    public function nextEvent(int $type): void
    {
        $top = Db::rows("SELECT `card_id`, `type` FROM `events` WHERE `card_location` = 'eventDeck' ORDER BY `card_state` DESC LIMIT 1");
        if ($top === [] || (int) $top[0]['type'] === $type || $this->event() === $type) {
            return;
        }
        Db::query("UPDATE `events` SET `type` = {$top[0]['type']} WHERE `type` = {$type}");
        Db::query("UPDATE `events` SET `type` = {$type} WHERE `card_id` = {$top[0]['card_id']}");
    }

    /** Before the choice of characters: the seat is offered this one, whoever held it gets what the seat had. */
    public function offer(int $seat, int $character): void
    {
        $id = self::FIRST_PLAYER + $seat - 1;
        $had = (int) Db::value("SELECT `player_character` FROM `player` WHERE `player_id` = {$id}");
        foreach (['player_character', 'player_alt_character'] as $column) {
            Db::query("UPDATE `player` SET `{$column}` = {$had} WHERE `{$column}` = {$character}");
        }
        Db::query("UPDATE `player` SET `player_character` = {$character} WHERE `player_id` = {$id}");
    }

    public function autoPickGeneralStore(): void
    {
        Db::query('UPDATE `player` SET `player_autopick_general_store` = 1');
    }

    /** As BGA marks a player who has left. */
    public function quitSomebodyWaiting(): void
    {
        if ($this->count('player', '`player_zombie` = 1') === 0) {
            Db::query("UPDATE `player` SET `player_zombie` = 1
                WHERE `player_id` <> {$this->activeId()} AND `player_eliminated` = 0 AND `player_role` <> " . \SHERIFF . '
                ORDER BY `player_id` LIMIT 1');
        }
    }

    private function framework(int $id): int
    {
        return (int) Db::value("SELECT `global_value` FROM `global` WHERE `global_id` = {$id}");
    }
}
