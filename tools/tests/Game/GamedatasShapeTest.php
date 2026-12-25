<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\EventCards;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The shape of `getAllDatas()` against committed snapshots: every key and the types its values take, never the values.
 * An open page of the deployed client reads these keys: one renamed, dropped or retyped shows up as a diff.
 *
 * In a shape, a list or a table keyed by ids is one `*` row merged from all of its rows; a key only some rows have ends
 * in `?`; `|` lists the scalar types a value takes beside an object, and `[]` is an array that was always empty.
 * `players` is split into the viewer's `own` row and the `others`, who show less.
 *
 * `UPDATE_SNAPSHOTS=1` writes the snapshots afresh: review the diff before staging it.
 */
final class GamedatasShapeTest extends TestCase
{
    use PlaysWholeGames;

    private const SPECTATOR = 9999;

    private const EVENTS = [OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC];

    private const GHOSTS = self::EVENTS + [OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS];

    #[DataProvider('games')]
    public function testThePageKeepsItsShape(string $game, array $optionSets): void
    {
        $shapes = ['player' => [], 'spectator' => []];
        $look = function () use (&$shapes): void {
            foreach (range(1, 4) as $seat) {
                $shapes['player'][] = $this->shapeFor($this->playerId($seat));
            }
            $shapes['spectator'][] = $this->shapeFor(self::SPECTATOR);
        };
        foreach ($optionSets as $options) {
            $this->chooseCharacters($options);
            $look();
            $this->h->dropTable();

            $this->newGame(options: $options);
            $look();
            $this->inPlay(3, CARD_BARREL, CARD_VOLCANIC);
            if ($options !== []) {
                $this->showEvents($look);
            }
            $this->killSeatTwo();
            $look();
            $this->playToTheEnd(isShooting: $options === []);
            $look();
            $this->h->dropTable();
        }

        foreach ($shapes as $viewer => $seen) {
            $this->assertMatchesSnapshot("gamedatas-{$game}-{$viewer}", self::merge($seen));
        }
    }

    public static function games(): array
    {
        return [
            'base game' => ['base', [[]]],
            'events' => ['events', [self::EVENTS, self::GHOSTS]],
        ];
    }

    // ── Situations ───────────────────────────────────────────────────────────

    /** @param array<int, int> $options */
    private function chooseCharacters(array $options): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($this->h);
        $this->h->createTable(array_map($this->playerId(...), range(1, 4)), [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE] + $options);
        $this->assertSame('chooseCharacter', $this->state());
    }

    /** An active event and one to come, each with and without a suit it changes, then none to come. */
    private function showEvents(callable $look): void
    {
        $this->event(CARD_BLESSING);
        $look();
        $this->event(CARD_HANGOVER);
        $this->h->arrange(function (): void {
            $blessing = EventCards::getSelectQuery()->where('type', CARD_BLESSING)->getSingle();
            EventCards::insertOnTop($blessing->getId(), LOCATION_EVENTS_DECK);
        });
        $look();
        $someToCome = $this->h->saveTable();
        $this->h->arrange(fn() => EventCards::moveAllInLocationKeepState(LOCATION_EVENTS_DECK, LOCATION_EVENTS_DISCARD));
        $look();
        $this->h->restoreTable($someToCome, 1);
    }

    private function killSeatTwo(): void
    {
        $this->emptyHand(1);
        $this->emptyHand(2);
        $this->hp(2, 1);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        $this->play(1, $bang, target: 2);
        $this->assertHp(2, 0);
    }

    // ── Shapes ───────────────────────────────────────────────────────────────

    private function shapeFor(int $viewer): array
    {
        $gamedatas = $this->h->loadPage($viewer)['gamedatas'];
        $isOwn = fn(int $pId): bool => $pId === $viewer;
        $gamedatas['players'] = [
            'own' => array_filter($gamedatas['players'], $isOwn, ARRAY_FILTER_USE_KEY),
            'others' => array_filter($gamedatas['players'], fn(int $pId) => !$isOwn($pId), ARRAY_FILTER_USE_KEY),
        ];

        return self::shape($gamedatas);
    }

    private function assertMatchesSnapshot(string $name, array $shape): void
    {
        $json = json_encode($shape, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $file = __DIR__ . "/Snapshots/{$name}.json";
        if (getenv('UPDATE_SNAPSHOTS') === '1') {
            file_put_contents($file, $json);
        }
        $this->assertFileExists($file, 'no snapshot yet: run with UPDATE_SNAPSHOTS=1');
        $this->assertSame(file_get_contents($file), $json, "{$name} changed shape; if on purpose, run with UPDATE_SNAPSHOTS=1");
    }

    /** A value's shape: a scalar's type name, an object's keys sorted, a list or a table keyed by ids merged under `*`. */
    private static function shape(mixed $value): string|array
    {
        if (!is_array($value)) {
            return get_debug_type($value);
        }
        if ($value === []) {
            return '[]';
        }
        if (array_filter(array_keys($value), 'is_string') === []) {
            return ['*' => self::merge(array_map(self::shape(...), array_values($value)))];
        }
        ksort($value);

        return array_map(self::shape(...), $value);
    }

    /**
     * Shapes merged into one: objects key by key (a key some lack marked `?`), scalar types joined with `|`.
     *
     * @param list<string|array> $shapes
     */
    private static function merge(array $shapes): string|array
    {
        $scalars = [];
        $objects = [];
        foreach ($shapes as $shape) {
            if (is_string($shape)) {
                array_push($scalars, ...explode('|', $shape));
            } else {
                array_push($scalars, ...(isset($shape['|']) ? explode('|', $shape['|']) : []));
                unset($shape['|']);
                $objects[] = $shape;
            }
        }
        $scalars = array_unique($scalars);
        if ($objects !== []) {
            $scalars = array_diff($scalars, ['[]']);
        }
        sort($scalars);
        if ($objects === []) {
            return implode('|', $scalars);
        }

        $keys = [];
        foreach ($objects as $object) {
            foreach (array_keys($object) as $key) {
                $keys[rtrim($key, '?')] = true;
            }
        }
        ksort($keys);

        $merged = $scalars === [] ? [] : ['|' => implode('|', $scalars)];
        foreach (array_keys($keys) as $key) {
            $values = [];
            $isOptional = false;
            foreach ($objects as $object) {
                $isOptional = $isOptional || !array_key_exists($key, $object);
                $value = $object[$key] ?? $object["{$key}?"] ?? null;
                if ($value !== null) {
                    $values[] = $value;
                }
            }
            $merged[$isOptional ? "{$key}?" : $key] = self::merge($values);
        }

        return $merged;
    }
}
