<?php
declare(strict_types=1);

namespace BgaTools\Client;

use BgaTools\Harness\Db;

/**
 * The table's packets (`harness_sent`; `gamelog` for the log so far) as the notification packets BGA's client takes
 * in `notifqueue.onNotification()`: one per row, on the table's channel or
 * on the recipient's own.
 *
 * A move's packets carry its `move_id`, so the client holds a private packet
 * until the move's public one arrives and then interleaves them (by each
 * private notification's `synchro`). A move with no public packet would be
 * held forever: its private packets go out without a `move_id`, straight to
 * the queue.
 *
 * Within a move, private packets go first: the public one flushes the move,
 * and a private packet arriving after it waits for another public packet of
 * that move that never comes.
 */
final class Packets
{
    public function __construct(private readonly int $tableId) {}

    /**
     * Every packet `$playerId` gets after packet `$after`, move by move.
     *
     * @param 'sequence'|'history' $type 'history' only writes to the log, as on a page load
     * @return list<array<string, mixed>>
     */
    public function after(int $playerId, int $after, string $type = 'sequence'): array
    {
        // What was sent, not what the game still has in its log: it may have deleted packets after sending them
        $log  = $type === 'history' ? 'gamelog' : 'harness_sent';
        $rows = Db::rows(sprintf(
            'SELECT g.`gamelog_packet_id` AS id, g.`gamelog_move_id` AS move, g.`gamelog_player` AS player,
                    UNIX_TIMESTAMP(g.`gamelog_time`) AS time, g.`gamelog_notification` AS data,
                    EXISTS (SELECT 1 FROM `%1$s` p WHERE p.`gamelog_move_id` = g.`gamelog_move_id` AND p.`gamelog_private` = 0) AS has_public
             FROM `%1$s` g
             WHERE g.`gamelog_packet_id` > %2$d AND (g.`gamelog_player` IS NULL OR g.`gamelog_player` = %3$d)
             ORDER BY COALESCE(g.`gamelog_move_id`, 0), g.`gamelog_private` DESC, g.`gamelog_packet_id`',
            $log,
            $after,
            $playerId,
        ));

        $clocks = array_fill_keys(Db::column('SELECT `player_id` FROM `player`'), 7776000);

        return array_map(fn(array $row): array => array_filter([
            'channel'     => $row['player'] === null ? $this->tableChannel() : self::playerChannel((int) $row['player']),
            'table_id'    => $this->tableId,
            'packet_id'   => (int) $row['id'],
            'packet_type' => $type,
            'move_id'     => $row['move'] !== null && (int) $row['has_public'] === 1 ? (int) $row['move'] : null,
            'time'        => (int) $row['time'],
            'data'        => self::replayed($type, self::mergePrivate(self::withClocks(json_decode($row['data'], true, flags: JSON_THROW_ON_ERROR), $clocks), $playerId)),
        ], fn($v) => $v !== null), $rows);
    }

    /**
     * BGA's framework adds the players' clocks to each `gameStateChange`, and
     * the client reads them; the harness has no clocks. Every player gets
     * the 90 days of a turn-based table, as on page load.
     *
     * A state's args stay an object when empty: a dojo client hangs `_private`
     * on them and clones them, which an array would not keep it through.
     */
    private static function withClocks(array $notifs, array $clocks): array
    {
        foreach ($notifs as &$n) {
            if ($n['type'] === 'gameStateChange') {
                $n['args']['reflexion'] ??= ['total' => $clocks];
                if (($n['args']['args'] ?? null) === []) {
                    $n['args']['args'] = new \stdClass();
                }
            }
        }

        return $notifs;
    }

    /**
     * `_merge_private`: the viewer gets their own `_private` slice merged into the args, and no one else's
     * (BGA's framework does this before the packet reaches the browser).
     */
    private static function mergePrivate(array $notifs, int $playerId): array
    {
        foreach ($notifs as &$n) {
            if (($n['args']['_merge_private'] ?? false) === true) {
                $slice = $n['args']['_private'][$playerId] ?? [];
                unset($n['args']['_private'], $n['args']['_merge_private']);
                $n['args'] = array_replace($n['args'], $slice);
            }
        }

        return $notifs;
    }

    /**
     * A page load's log, as BGA rebuilds it: of a logged notification's args only those its text
     * names, `i18n`, and those listed in `preserve` are left.
     */
    private static function replayed(string $type, array $notifs): array
    {
        if ($type !== 'history') {
            return $notifs;
        }
        foreach ($notifs as &$n) {
            if (($n['log'] ?? '') === '') {
                continue;
            }
            preg_match_all('/\$\{(\w+)\}/', $n['log'], $named);
            // A game may also keep values under `preserve`: only its texts name args
            $preserved = array_filter($n['args']['preserve'] ?? [], is_string(...));
            $n['args'] = array_intersect_key($n['args'], array_flip([...$named[1], ...$preserved, 'i18n', 'preserve']));
        }

        return $notifs;
    }

    public function last(): int
    {
        return (int) Db::value('SELECT MAX(`gamelog_packet_id`) FROM `harness_sent`');
    }

    /** The newest packet `$playerId` gets: a tab that has it is up to date. */
    public function lastFor(int $playerId): int
    {
        return (int) Db::value(sprintf(
            'SELECT MAX(`gamelog_packet_id`) FROM `harness_sent` WHERE `gamelog_player` IS NULL OR `gamelog_player` = %d',
            $playerId,
        ));
    }

    public function tableChannel(): string
    {
        return "/table/t{$this->tableId}";
    }

    public static function playerChannel(int $playerId): string
    {
        return "/player/p{$playerId}";
    }
}
