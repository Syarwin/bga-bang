<?php
declare(strict_types=1);

namespace BgaTools\Bot;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The bot's knobs: each is an environment variable that says in which share of
 * the games something happens (`0.25`; `1` for all, `0` for none). Which games
 * is drawn from the game's seed and fields, apart from the game's and the bot's
 * own draws: a seed replays the same game at the same share, and a larger share
 * keeps every game a smaller one picked.
 */
final class Share
{
    /** Each knob and its share when it is not set. */
    public const DEFAULTS = [
        'BOT_BRANCH'    => 0.25,
        'BOT_CANT_LOSE' => 0.25,
        'BOT_QUIT'      => 0.05,
    ];

    /** A bad value (a decimal comma: `0,5`) stops the run before it starts, not in every game. */
    public static function checkAll(): void
    {
        array_map(self::of(...), array_keys(self::DEFAULTS));
    }

    public static function of(string $knob): float
    {
        $value = getenv($knob);
        if ($value === false || $value === '') {
            return self::DEFAULTS[$knob];
        }
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 1) {
            throw new \InvalidArgumentException("{$knob}={$value}: a share of the games, from 0 to 1");
        }

        return (float) $value;
    }

    /** @param array<string, mixed> $game */
    public static function picks(string $knob, int $seed, array $game): bool
    {
        return self::random($knob, $seed, $game)->nextFloat() < self::of($knob);
    }

    /**
     * A generator for one purpose in one game: two purposes never share one.
     *
     * @param array<string, mixed> $game
     */
    public static function random(string $purpose, int $seed, array $game): Randomizer
    {
        return new Randomizer(new Mt19937(crc32(json_encode([$purpose, $seed, array_values($game)], JSON_THROW_ON_ERROR))));
    }
}
