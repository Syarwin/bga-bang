<?php
declare(strict_types=1);

namespace BgaTools\Update;

/**
 * What the old code is parked in: a table per entry, its database dumped the first time it rests where `at` says.
 * Needs the old tree's constants.
 */
final class Situations
{
    /** A table that has a history: nothing mid-game is parked before this many moves. */
    private const HISTORY = 15;

    /** By its events option: the sub-options that put Ghost Town and Dead Man in. */
    private const WITH_GHOSTS = [
        \OPTION_HIGH_NOON_ONLY => [\OPTION_HIGH_NOON_EXPANSION => \OPTION_HIGH_NOON_WITH_GHOST_TOWN],
        \OPTION_FISTFUL_OF_CARDS_ONLY => [\OPTION_FISTFUL_OF_CARDS_EXPANSION => \OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN],
        \OPTION_HIGH_NOON_AND_FOC => [\OPTION_HIGH_NOON_AND_FOC_EXPANSION => \OPTION_BOTH_EVENTS_WITH_GHOSTS],
    ];

    /**
     * `event`: the first card revealed. `characters`: offered to the first seats and taken (the table then chooses its
     * characters). `setup` arranges the new table, `each` runs before every move.
     *
     * @return array<string, array{players: int, options: array<int, int>, at: \Closure(Board, int): bool,
     *     characters: list<int>, setup: ?\Closure(Board): void, each: ?\Closure(Board, int): void}>
     */
    public static function all(): array
    {
        $base = \OPTION_BASE_GAME;
        $noon = \OPTION_HIGH_NOON_ONLY;
        $fistful = \OPTION_FISTFUL_OF_CARDS_ONLY;
        $both = \OPTION_HIGH_NOON_AND_FOC;
        $or = \OPTION_HIGH_NOON_OR_FOC;
        $random = \CHARACTERS_RANDOM;
        $choose = \CHARACTERS_CHOOSE;

        $all = [];
        $add = function (string $name, int $players, int $events, \Closure $at, array $more = []) use (&$all, $random, $choose): void {
            $characters = $more['characters'] ?? [];
            $choice = $characters === [] ? ($more['choice'] ?? (count($all) % 2 === 0 ? $random : $choose)) : $choose;
            $event = $more['event'] ?? null;
            $setup = $more['setup'] ?? null;
            $all["{$name}-{$players}p"] = [
                'players' => $players,
                'options' => [\OPTION_CHOOSE_CHARACTERS => $choice, \OPTION_EXPANSIONS => $events] + (self::WITH_GHOSTS[$events] ?? []),
                'at' => $at,
                'characters' => $characters,
                'setup' => function (Board $board) use ($characters, $event, $setup): void {
                    foreach ($characters as $i => $character) {
                        $board->offer($i + 1, $character);
                    }
                    if ($event !== null) {
                        $board->nextEvent($event);
                    }
                    if ($setup !== null) {
                        $setup($board);
                    }
                },
                'each' => $more['each'] ?? null,
            ];
        };

        /** A player state, mid-game, with whatever else it takes. */
        $in = fn(int $state, ?\Closure $and = null) => fn(Board $b, int $moves) => $b->state() === $state
            && ($state === \ST_CHOOSE_CHARACTER || $moves >= self::HISTORY)
            && ($and === null || $and($b));

        foreach ([4 => [$base, $or], 7 => [$both, $noon]] as $players => [$one, $two]) {
            $add('choose-nobody', $players, $one, fn(Board $b) => $b->state() === \ST_CHOOSE_CHARACTER
                && $b->multiactive() === $players, ['choice' => $choose]);
            $add('choose-some', $players, $two, fn(Board $b) => $b->state() === \ST_CHOOSE_CHARACTER
                && $b->multiactive() < $players && $b->multiactive() > 1, ['choice' => $choose]);
        }

        foreach ([4 => [$base, $fistful], 7 => [$noon, $or]] as $players => [$one, $two]) {
            foreach (['jesse' => [\JESSE_JONES, $one], 'pedro' => [\PEDRO_RAMIREZ, $two]] as $name => [$character, $events]) {
                $add("draw-{$name}", $players, $events, $in(\ST_ACTIVE_DRAW_CARD, fn(Board $b) => $b->active('player_character') === $character),
                    ['characters' => [$character]]);
            }
        }

        foreach ([4 => [$base, $noon, $fistful], 7 => [$or, $base, $both]] as $players => [$one, $two, $three]) {
            $add('play-fresh', $players, $one, $in(\ST_PLAY_CARD, fn(Board $b) => $b->bangsLeft() === 1 && !$b->variable('isMustPlayCard')));
            $add('play-after-bang', $players, $two, $in(\ST_PLAY_CARD, fn(Board $b) => $b->bangsLeft() === 0));
            $add('play-law-of-the-west', $players, $three, $in(\ST_PLAY_CARD, fn(Board $b) => $b->variable('isMustPlayCard') === true
                && $b->variable('mustPlayCardId') > 0), ['event' => \CARD_LAW_OF_THE_WEST]);
        }

        $attack = fn(int ...$sources) => fn(Board $b) => ($b->ctx()['type'] ?? \REACT_TYPE_ATTACK) === \REACT_TYPE_ATTACK && in_array($b->source(), $sources, true);
        $secondMissed = fn(Board $b) => array_any(
            $b->atoms(\ST_REACT),
            fn(array $atom) => ($atom['missedNeeded'] ?? 0) === 1 && ($atom['used'] ?? []) !== [] && ($atom['pId'] ?? 0) === $b->activeId()
                && $b->count('player', '`player_id` = ' . (int) $atom['attacker'] . ' AND `player_character` = ' . \SLAB_THE_KILLER) === 1,
        );
        foreach ([4 => [$noon, $or], 7 => [$base, $fistful]] as $players => [$one, $two]) {
            $add('react-bang', $players, $one, $in(\ST_REACT, $attack(\CARD_BANG)));
            $add('react-slab-second-missed', $players, $base, $in(\ST_REACT, $secondMissed), ['characters' => [\SLAB_THE_KILLER]]);
            $add('react-to-all', $players, $two, $in(\ST_REACT, fn(Board $b) => $attack(\CARD_GATLING, \CARD_INDIANS)($b)
                && count($b->atoms(\ST_REACT)) > 1));
            $add('react-duel', $players, $one, $in(\ST_REACT, fn(Board $b) => ($b->ctx()['type'] ?? null) === \REACT_TYPE_DUEL));
            $add('react-russian-roulette', $players, $fistful,
                $in(\ST_REACT, fn(Board $b) => ($b->ctx()['type'] ?? null) === \REACT_TYPE_RUSSIAN_ROULETTE),
                ['event' => \CARD_RUSSIAN_ROULETTE]);
        }

        foreach ([4 => $base, 7 => $both] as $players => $events) {
            $add('react-beer', $players, $events, $in(\ST_REACT_BEER, fn(Board $b) => $b->handHas($b->activeId(), \CARD_BEER)));
        }

        $halfWay = fn(int $players) => fn(Board $b) => $b->source() === \CARD_GENERAL_STORE
            && ($left = $b->count('card', "`card_location` = 'selection'")) >= 2
            && $left < $b->count('player', '`player_eliminated` = 0')
            && $b->count('player', '`player_eliminated` = 0') >= min($players, 4);
        $character = fn(int $id) => fn(Board $b) => ($b->ctx()['src']['characterId'] ?? null) === $id;
        foreach ([4 => [$or, $noon, $base], 7 => [$fistful, $both, $noon]] as $players => [$one, $two, $three]) {
            $add('select-general-store', $players, $one, $in(\ST_SELECT_CARD, $halfWay($players)),
                $players === 7 ? ['setup' => fn(Board $b) => $b->autoPickGeneralStore()] : []);
            $add('select-kit-carlson', $players, $two, $in(\ST_SELECT_CARD, $character(\KIT_CARLSON)), ['characters' => [\KIT_CARLSON]]);
            $add('select-lucky-duke', $players, $three, $in(\ST_SELECT_CARD, fn(Board $b) => $b->ctx()['toResolveFlipped'] === true), ['characters' => [\LUCKY_DUKE]]);
        }

        foreach ([4 => [$base, $fistful], 7 => [$or, $both]] as $players => [$one, $two]) {
            $add('discard', $players, $one, $in(\ST_DISCARD_EXCESS, fn(Board $b) => $b->event() !== \CARD_ABANDONED_MINE));
            $add('discard-abandoned-mine', $players, $two,
                $in(\ST_DISCARD_EXCESS, fn(Board $b) => $b->event() === \CARD_ABANDONED_MINE), ['event' => \CARD_ABANDONED_MINE]);
        }

        foreach ([4 => $noon, 7 => $base] as $players => $events) {
            $add('dying-discard', $players, $events, $in(\ST_PRE_ELIMINATE), ['characters' => [\PEDRO_RAMIREZ]]);
        }
        // A table of four has no Deputy
        foreach ([5 => $base, 7 => $or] as $players => $events) {
            $add('vice-penalty', $players, $events, $in(\ST_VICE_PENALTY));
        }

        $eventStates = [
            'daltons' => [\ST_CHOOSE_AND_DISCARD_BLUE_CARD, \CARD_DALTONS, $noon, $both],
            'blood-brothers' => [\ST_BLOOD_BROTHERS, \CARD_BLOOD_BROTHERS, $fistful, $both],
            'hard-liquor' => [\ST_HARD_LIQUOR, \CARD_HARD_LIQUOR, $both, $fistful],
            'ranch' => [\ST_RANCH, \CARD_RANCH, $fistful, $both],
            'peyote' => [\ST_PEYOTE, \CARD_PEYOTE, $both, $fistful],
        ];
        foreach ($eventStates as $name => [$state, $card, $four, $seven]) {
            foreach ([4 => $four, 7 => $seven] as $players => $events) {
                $add($name, $players, $events, $in($state), ['event' => $card]);
            }
        }

        $ghostTown = function (Board $b): void {
            if ($b->count('player', '`player_eliminated` = 1 OR `player_unconscious` > 0') > 0) {
                $b->nextEvent(\CARD_GHOST_TOWN);
            }
        };
        foreach ([4 => [$base, $noon], 7 => [$or, $both]] as $players => [$one, $two]) {
            $add('dead-player', $players, $one, $in(\ST_PLAY_CARD, fn(Board $b) => $b->count('player', '`player_eliminated` = 1') > 0));
            $add('ghost-town', $players, $two,
                $in(\ST_PLAY_CARD, fn(Board $b) => $b->active('player_unconscious') === \LIVING_DEAD), ['each' => $ghostTown]);
            $add('quitter', $players, $one, $in(\ST_PLAY_CARD, fn(Board $b) => $b->count('player', '`player_zombie` = 1') === 1), [
                'each' => function (Board $b, int $moves): void {
                    if ($moves >= self::HISTORY && $b->state() === \ST_PLAY_CARD) {
                        $b->quitSomebodyWaiting();
                    }
                },
            ]);
        }

        $add('play', 5, $both, $in(\ST_PLAY_CARD));
        $add('play', 6, $noon, $in(\ST_PLAY_CARD));
        $add('react', 5, $fistful, $in(\ST_REACT));
        $add('react', 6, $or, $in(\ST_REACT));

        return $all;
    }
}
