<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;

/**
 * What must not be told to whom, at one moment of a table: the cards in the deck and in the others' hands, the roles
 * and the characters nobody has shown yet. An id gives a card away as much as its type does.
 *
 * Every number a payload carries is under a key this class knows: an unknown key fails, so that a new one is put either
 * in {@see self::CARD_IDS} or in {@see self::OTHER_NUMBERS}.
 */
final class Secrets
{
    /** A viewer who isn't at the table. What everybody is sent must be fit for them. */
    public const SPECTATOR = 0;

    /** Keys whose numbers are ids of cards. Apart from them, a card is an object with an id. */
    private const CARD_IDS = ['targetCardId', 'greenNotReady', 'additional_cards'];

    /** `src_id` is a card in play, an event or a player; `used` holds card types and characters. */
    private const OTHER_NUMBERS = [
        'active_player', 'amount', 'amountToPick', 'attacker', 'bangsLeft', 'bullets', 'character', 'characterId', 'color', 'deckCount',
        'distances', 'eliminated', 'eventsDeckCount', 'expansions', 'handCount', 'hp', 'ignore', 'missedNeeded', 'n', 'no', 'notAgreedToDisclaimer',
        'opponent', 'options', 'pId', 'playerTurn', 'player_id', 'player_id2', 'players', 'preferences', 'role', 'roundNumber', 'score',
        'src', 'src_id', 'state', 'target_types', 'targets', 'total', 'type', 'used', 'value', 'who_quits',
    ];

    /**
     * @param array<int, string>                                                               $places  card id => location
     * @param ?int                                                                             $chooser the only player to see the selection
     * @param array<int, array{role: int, isRoleShown: bool, characters: list<int>, isChosen: bool}> $players
     * @param ?int                                                                             $event   type of the active event
     */
    private function __construct(
        private readonly array $places,
        private readonly ?int $chooser,
        private readonly array $players,
        private readonly ?int $event,
    ) {
    }

    public static function of(Harness $h): self
    {
        // A Sheriff who quits ends the game and stays in it
        $isFinished = in_array($h->stateId(), [ST_STUDIO_GAME_OVER, ST_GAME_END], true);

        return $h->read(function () use ($isFinished): self {
            $places = array_column(Db::rows('SELECT `card_id`, `card_location` FROM `card`'), 'card_location', 'card_id');
            $ctx = json_decode((string) Db::value("SELECT `value` FROM `global_variables` WHERE `name` = 'stackCtx'"), true) ?? [];
            // What Lucky Duke chooses from has been flipped in front of everybody
            $isPrivate = ($ctx['isPrivate'] ?? false) && !($ctx['toResolveFlipped'] ?? false);
            $isOver = $isFinished || Players::isEndOfGame();
            $players = [];
            foreach (Db::rows('SELECT * FROM `player`') as $row) {
                $isShown = (int) $row['player_role'] === SHERIFF || (int) $row['player_eliminated'] === 1 || (int) $row['player_unconscious'] !== FULLY_ALIVE;
                $players[(int) $row['player_id']] = [
                    'role' => (int) $row['player_role'],
                    'isRoleShown' => $isShown || $isOver,
                    'characters' => [(int) $row['player_character'], (int) $row['player_alt_character']],
                    'isChosen' => (int) $row['player_character_chosen'] === 1,
                ];
            }

            return new self($places, $isPrivate ? $ctx['pId'] : null, $players, EventCards::getActive()?->jsonSerialize()['type']);
        });
    }

    /**
     * A request may name a card that was hidden before it (now played) or is hidden after it (now taken from in front
     * of somebody), not one that is hidden from the receiver both before and after, but for what General Store lays face
     * up, a card played earlier in the request and {@see self::isShownByTheRules()}. A role stays shown once it was,
     * also when Dead Man brings its player back.
     *
     * @param list<array{player: ?int, type: string, log: string, args: array}> $notifications one request's
     * @return list<string>
     */
    public static function inNotifications(array $notifications, self $before, self $after): array
    {
        $leaks = [];
        $laidOut = [];
        $told = $after->withRolesShownIn($before);
        foreach ($notifications as $i => $n) {
            $args = json_decode(json_encode($n['args'], JSON_THROW_ON_ERROR), true);
            $active = (int) ($args['active_player'] ?? 0);
            if ($n['type'] === 'gameStateChange') {
                $isStore = (int) ($args['id'] ?? 0) === ST_SELECT_CARD && ($args['args']['src'] ?? null) === 'General Store';
                $laidOut += $isStore ? array_column($args['args']['cards'] ?? [], 'id', 'id') : [];
                $args = $args['args'] ?? [];
            } elseif ($n['type'] === 'gameStateMultipleActiveUpdate') {
                // BGA's own list of players
                $args = [];
            } elseif ($n['type'] === 'cardPlayed') {
                $laidOut[$args['card']['id']] = $args['card']['id'];
            }
            $receivers = [$n['player'] ?? self::SPECTATOR => array_diff_key($args, ['_private' => true])];
            foreach ($args['_private'] ?? [] as $pId => $slice) {
                $receivers[$pId === 'active' ? $active : $pId] = $slice;
            }
            foreach ($receivers as $viewer => $payload) {
                $hidden = array_diff_key(array_intersect_key($after->hiddenFrom($viewer), $before->hiddenFrom($viewer)), $laidOut);
                if ($after->isShownByTheRules($viewer, $n['type'], $payload, array_slice($notifications, $i + 1))) {
                    $shown = [...$payload['cards'] ?? [], $payload['card'] ?? [], $payload['nextCard'] ?? []];
                    $hidden = array_diff_key($hidden, array_flip(array_column($shown, 'id')));
                }
                array_push($leaks, ...$told->find($payload, $viewer, $hidden, "{$i} {$n['type']}"));
            }
        }

        return $leaks;
    }

    /**
     * Whether the cards a notification is about are the viewer's to see for a moment, though hidden before and after:
     * - drawn from the discard pile, which lies face up (Abandoned Mine, Pedro Ramirez);
     * - Black Jack shows the second card he draws; with Law Of The West everybody does;
     * - told to one of the two whose hand a card came into or left, and it moved on;
     * - played, discarded or flipped, before the pile was reshuffled or drawn from.
     *
     * @param list<array{player: ?int, type: string, log: string, args: array}> $later the rest of the request
     */
    private function isShownByTheRules(int $viewer, string $type, array $payload, array $later): bool
    {
        if ($type === 'cardsGained') {
            $isShowing = $this->event === CARD_LAW_OF_THE_WEST
                || ($this->players[$payload['player_id']]['characters'][0] ?? null) === BLACK_JACK;

            return $payload['src'] === LOCATION_DISCARD
                || ($payload['src'] === LOCATION_DECK && $payload['amount'] === 1 && $isShowing)
                || in_array($viewer, [$payload['player_id'], $payload['player_id2'] ?? null], true);
        }

        return in_array($type, ['cardPlayed', 'cardLost', 'updateHand', 'flipCard'], true)
            && array_any($later, fn(array $n): bool => $n['type'] === 'reshuffle' || ($n['type'] === 'cardsGained' && $n['args']['src'] === LOCATION_DISCARD));
    }

    /**
     * @param array{gamedatas: array, args: ?array} $page what {@see Harness::loadPage()} gives the viewer
     * @return list<string>
     */
    public function inPage(int $viewer, array $page): array
    {
        return $this->find(['gamedatas' => $page['gamedatas'], 'args' => $page['args']], $viewer, $this->hiddenFrom($viewer), 'page');
    }

    private function withRolesShownIn(self $earlier): self
    {
        $players = $this->players;
        foreach ($players as $pId => &$player) {
            $player['isRoleShown'] = $player['isRoleShown'] || ($earlier->players[$pId]['isRoleShown'] ?? false);
        }

        return new self($this->places, $this->chooser, $players, $this->event);
    }

    /** @return array<int, string> card id => where it is */
    private function hiddenFrom(int $viewer): array
    {
        return array_filter($this->places, fn(string $place): bool => match (true) {
            $place === LOCATION_DECK => true,
            $place === LOCATION_SELECTION => $this->chooser !== null && $this->chooser !== $viewer,
            default => str_starts_with($place, LOCATION_HAND . '_') && $place !== LOCATION_HAND . "_{$viewer}",
        });
    }

    /**
     * @param array<int, string> $hidden card id => where it is
     * @return list<string>
     */
    private function find(array $payload, int $viewer, array $hidden, string $path, string $key = ''): array
    {
        $who = $viewer === self::SPECTATOR ? 'everybody' : "player {$viewer}";
        $leaks = [];
        $cardId = self::cardId($payload);
        if ($cardId !== null && isset($hidden[$cardId])) {
            $leaks[] = "H1: {$path} names card {$cardId} in {$hidden[$cardId]} to {$who}";
        }
        array_push($leaks, ...$this->findPlayer($payload, $viewer, "{$path} tells {$who}"));
        foreach ($payload as $name => $value) {
            // The rows of a list or of a table keyed by ids go by the name of the whole
            $name = is_int($name) ? $key : $name;
            $here = "{$path}.{$name}";
            if (is_array($value)) {
                // `src` is the card somebody played, which everybody saw, wherever it has gone since
                $seen = $name === 'src' ? [$value['id'] ?? 0 => true] : [];
                array_push($leaks, ...$this->find($value, $viewer, array_diff_key($hidden, $seen), $here, $name));
            } elseif (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
                continue;
            } elseif (in_array($name, self::CARD_IDS, true)) {
                if (isset($hidden[(int) $value])) {
                    $leaks[] = "H1: {$here} names card {$value} in {$hidden[(int) $value]} to {$who}";
                }
            } elseif (!in_array($name, self::OTHER_NUMBERS, true) && !($name === 'id' && self::hasKnownId($payload))) {
                $leaks[] = "H4: {$here} is a number under an unknown key: is it a card?";
            }
        }

        return $leaks;
    }

    /** @return list<string> */
    private function findPlayer(array $payload, int $viewer, string $told): array
    {
        $leaks = [];
        $pId = (int) ($payload['player_id'] ?? $payload['id'] ?? 0);
        $player = $this->players[$pId] ?? null;
        $tellsRole = ($payload['role'] ?? null) !== null || isset($payload['role_name']);
        if ($tellsRole && $player !== null && $pId !== $viewer && !$player['isRoleShown']) {
            $leaks[] = "H2: {$told} the role of player {$pId}";
        }
        $tellsCharacter = is_int($payload['characterId'] ?? null) || is_string($payload['character'] ?? null);
        if (!$tellsCharacter) {
            return $leaks;
        }
        if ($player !== null && $pId !== $viewer && !$player['isChosen']) {
            $leaks[] = "H3: {$told} the character player {$pId} has not shown yet";
        } elseif (isset($payload['characterId']) && !in_array($payload['characterId'], $this->charactersKnownTo($viewer), true)) {
            $leaks[] = "H3: {$told} of character {$payload['characterId']}, which nobody has shown";
        }

        return $leaks;
    }

    /** @return list<int> */
    private function charactersKnownTo(int $viewer): array
    {
        $known = [];
        foreach ($this->players as $pId => $player) {
            array_push($known, ...($player['isChosen'] ? [$player['characters'][0]] : ($pId === $viewer ? $player['characters'] : [])));
        }

        return $known;
    }

    /** The id of the card an object stands for: whole, or an option to play it. An event has a type too, from 100 on. */
    private static function cardId(array $object): ?int
    {
        $isCard = isset($object['id']) && (isset($object['type']) ? $object['type'] < CARD_BLESSING : array_key_exists('options', $object));

        return $isCard ? (int) $object['id'] : null;
    }

    private static function hasKnownId(array $object): bool
    {
        return self::cardId($object) !== null || isset($object['type']) || isset($object['characterId']) || isset($object['handCount']);
    }
}
