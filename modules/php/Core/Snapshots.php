<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Core;

use Bga\Games\Bang\Game;
use Bga\Games\Bang\Helpers\QueryBuilder;

/*
 * The table as it was before each player action, for the Studio undo. Players are stored as seats:
 * a table loaded from another server comes with other ids.
 */
class Snapshots
{
  public const KEPT = 300;

  public const TABLES = ['card', 'events', 'rules', 'global_variables'];

  public const PLAYER_COLUMNS = [
    'player_unconscious',
    'player_role',
    'player_character',
    'player_alt_character',
    'player_character_chosen',
    'player_bullets',
    'player_activate',
    'player_hp',
    'player_eliminated',
    'player_is_multiactive',
  ];

  /** The player's own settings, not moves of the game */
  public const PLAYER_SETTINGS = ['player_autopick_general_store', 'player_agreed_to_disclaimer'];

  private const SEAT = 'seat:';
  private const TEXT_SEAT = 'text-seat:';

  public static function take(): void
  {
    if (Game::getBgaEnvironment() !== 'studio') {
      return;
    }
    $data = json_encode(self::capture(), JSON_THROW_ON_ERROR);
    try {
      Game::get()->DbQuery("INSERT INTO `bang_snapshot` (`data`) VALUES ('" . Game::escapeStringForDB($data) . "')");
    } catch (\Throwable $e) {
      // A running table whose upgrade did not create the table must go on playing
      if (Game::get()->getUniqueValueFromDB("SHOW TABLES LIKE 'bang_snapshot'") === null) {
        return;
      }
      throw $e;
    }
    $oldestKept = Game::get()->DbGetLastId() - self::KEPT;
    Game::get()->DbQuery("DELETE FROM `bang_snapshot` WHERE `snapshot_id` <= {$oldestKept}");
  }

  /**
   * Puts the table back to what it was $steps actions ago, or as far as the snapshots go
   * @return int how many actions were taken back
   */
  public static function restore(int $steps = 1): int
  {
    $limit = max(0, $steps);
    $rows = Game::get()->getObjectListFromDB(
      "SELECT `snapshot_id`, `data` FROM `bang_snapshot` ORDER BY `snapshot_id` DESC LIMIT {$limit}"
    );
    if (empty($rows)) {
      return 0;
    }
    $oldest = end($rows);

    $ids = [];
    $seats = [];
    foreach (Game::get()->getObjectListFromDB('SELECT `player_id`, `player_no` FROM `player`') as $player) {
      $ids[$player['player_no']] = (int) $player['player_id'];
      $seats[self::SEAT . $player['player_no']] = (int) $player['player_id'];
      $seats[self::TEXT_SEAT . $player['player_no']] = (string) $player['player_id'];
    }
    $data = self::remap(json_decode($oldest['data'], true, 512, JSON_THROW_ON_ERROR), [], $seats);

    foreach (self::TABLES as $table) {
      self::replaceRows($table, $data['tables'][$table]);
    }
    $multiactive = [];
    foreach ($data['players'] as $number => $player) {
      $id = $ids[$number];
      // The scores are BGA counters, not columns to write
      Game::get()->bga->playerScore->set($id, (int) $player['score'], null);
      Game::get()->bga->playerScoreAux->set($id, (int) $player['scoreAux'], null);
      unset($player['score'], $player['scoreAux']);
      $values = [];
      foreach ($player as $column => $value) {
        $values[] = "`{$column}` = " . self::sqlValue($value);
      }
      Game::get()->DbQuery('UPDATE `player` SET ' . implode(', ', $values) . " WHERE `player_id` = {$id}");
      if ((int) $player['player_is_multiactive'] === 1) {
        $multiactive[] = $id;
      }
    }
    Game::get()->reloadPlayersBasicInfos();
    Globals::forget();
    QueryBuilder::forget();
    Game::get()->DbQuery("DELETE FROM `bang_snapshot` WHERE `snapshot_id` >= {$oldest['snapshot_id']}");

    self::restoreState((int) $data['state'], (int) $data['active'], $multiactive);

    return count($rows);
  }

  private static function capture(): array
  {
    $game = Game::get();
    $columns = implode('`, `', self::PLAYER_COLUMNS);
    $ofNumbers = [];
    $ofTexts = [];
    $players = [];
    foreach ($game->getObjectListFromDB("SELECT `player_id`, `player_no`, `{$columns}` FROM `player`") as $row) {
      $id = (int) $row['player_id'];
      $ofNumbers[$id] = self::SEAT . $row['player_no'];
      $ofTexts[$id] = self::TEXT_SEAT . $row['player_no'];
      $players[$row['player_no']] = array_intersect_key($row, array_flip(self::PLAYER_COLUMNS)) + [
        'score' => $game->bga->playerScore->get($id),
        'scoreAux' => $game->bga->playerScoreAux->get($id),
      ];
    }
    $tables = [];
    foreach (self::TABLES as $table) {
      $tables[$table] = $game->getObjectListFromDB("SELECT * FROM `{$table}`");
    }

    return self::remap(
      [
        'players' => $players,
        'tables' => $tables,
        'state' => $game->gamestate->getCurrentMainStateId(),
        'active' => (int) $game->getActivePlayerId(),
      ],
      $ofNumbers,
      $ofTexts
    );
  }

  /**
   * Player ids become seats or the other way round. A number and a text keep their own type: $ofNumbers is for
   * the ids stored as numbers, $ofTexts for those stored as texts.
   */
  private static function remap(array $data, array $ofNumbers, array $ofTexts): array
  {
    $translate = fn(mixed $value): mixed => self::translate($value, $ofNumbers, $ofTexts);
    foreach ($data['tables']['card'] as &$card) {
      $card['card_location'] = $translate($card['card_location']);
    }
    unset($card);
    foreach ($data['tables']['rules'] as &$rule) {
      $rule['player_id'] = $translate($rule['player_id']);
    }
    unset($rule);
    foreach ($data['tables']['global_variables'] as &$global) {
      $global['value'] = json_encode($translate(json_decode($global['value'], true)), JSON_THROW_ON_ERROR);
    }
    unset($global);
    $data['active'] = $translate($data['active']);

    return $data;
  }

  /** Replaces every player, as a value or an array key however deep, `hand_<player>` locations included */
  private static function translate(mixed $data, array $ofNumbers, array $ofTexts): mixed
  {
    if (is_array($data)) {
      $result = [];
      foreach ($data as $key => $value) {
        $map = is_int($key) ? $ofNumbers : $ofTexts;
        $result[$map[$key] ?? $key] = self::translate($value, $ofNumbers, $ofTexts);
      }
      return $result;
    }
    if (is_int($data)) {
      return $ofNumbers[$data] ?? $data;
    }
    if (!is_string($data)) {
      return $data;
    }
    $zones = LOCATION_HAND . '|' . LOCATION_INPLAY;
    if (preg_match("/^({$zones})_(.+)$/", $data, $match) && isset($ofTexts[$match[2]])) {
      return $match[1] . '_' . $ofTexts[$match[2]];
    }
    return $ofTexts[$data] ?? $data;
  }

  private static function replaceRows(string $table, array $rows): void
  {
    Game::get()->DbQuery("DELETE FROM `{$table}`");
    foreach (array_chunk($rows, 100) as $chunk) {
      $columns = implode('`, `', array_keys($chunk[0]));
      $values = array_map(fn($row) => '(' . implode(', ', array_map(self::sqlValue(...), $row)) . ')', $chunk);
      Game::get()->DbQuery("INSERT INTO `{$table}` (`{$columns}`) VALUES " . implode(', ', $values));
    }
  }

  private static function sqlValue(mixed $value): string
  {
    return $value === null ? 'NULL' : "'" . Game::escapeStringForDB((string) $value) . "'";
  }

  /** @param int[] $multiactive */
  private static function restoreState(int $state, int $active, array $multiactive): void
  {
    $gamestate = Game::get()->gamestate;
    // The active player cannot be changed from inside a player state
    $gamestate->jumpToState(ST_RESOLVE_STACK);
    $gamestate->changeActivePlayer($active);
    $gamestate->jumpToState($state);
    if ($state === ST_CHOOSE_CHARACTER) {
      // Entering the state makes everybody active
      $gamestate->setPlayersMultiactive($multiactive, ST_CHARACTER_SETUP, true);
    }
  }
}
