<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use BgaTools\Bot\Bot;

/**
 * One random move among those the client offers (`src/ts/States/`). A commit that adds a state, an
 * action or a way to target adds its move here.
 */
final class RandomPlayer extends Bot
{
    /** The actions it sends. */
    public const PLAYED = [
        'actAgreedToDisclaimer',
        'actBrawl',
        'actCancelEndTurn',
        'actChangePref',
        'actChooseCharacter',
        'actChooseVeraCharacter',
        'actDeclineHardLiquor',
        'actDefautDiscardExcess',
        'actDefautDiscardVicePenalty',
        'actDiscardBlue',
        'actDiscardCardsRanch',
        'actDiscardEliminate',
        'actDiscardExcess',
        'actDiscardVicePenalty',
        'actDraw',
        'actEndTurn',
        'actHardLiquorGainHP',
        'actIgnoreRanch',
        'actPass',
        'actPassEndRussianRoulette',
        'actPeyoteGuess',
        'actPlayCard',
        'actReact',
        'actReactBloodBrothers',
        'actSelect',
        'actShareCards',
        'actUseAbility',
    ];

    /** The actions it never sends, each with why: `'actFoo' => 'reason'`. */
    public const NOT_PLAYED = [];

    /** The states it has a move for, each a branch of {@see move()}. */
    public const STATES = [
        \ST_CHOOSE_CHARACTER,
        \ST_ACTIVE_DRAW_CARD,
        \ST_PLAY_CARD,
        \ST_REACT,
        \ST_REACT_BEER,
        \ST_SELECT_CARD,
        \ST_DISCARD_EXCESS,
        \ST_PRE_ELIMINATE,
        \ST_VICE_PENALTY,
        \ST_CHOOSE_AND_DISCARD_BLUE_CARD,
        \ST_BLOOD_BROTHERS,
        \ST_HARD_LIQUOR,
        \ST_RANCH,
        \ST_PEYOTE,
        \ST_BRAWL_CHOOSE,
        \ST_VERA_CHOOSE,
        \ST_SHARE_CARDS,
    ];

    /** The ways to target a card, each a branch of {@see waysToPlay()}. */
    public const TARGET_TYPES = [\TARGET_NONE, \TARGET_CARD, \TARGET_PLAYER, \TARGET_ALL_CARDS];

    private const END_TURN = 0.15;

    /** The chance to take a card that costs life points when there is one: games of pure chance drag on. */
    private const ATTACK = 0.7;

    /** From the hand */
    private const ATTACKS = [\CARD_BANG, \CARD_GATLING, \CARD_INDIANS, \CARD_DUEL, \CARD_PUNCH, \CARD_SPRINGFIELD];

    /** Used from play: from the hand they are only put there */
    private const GREEN_ATTACKS = [\CARD_KNIFE, \CARD_DERRINGER, \CARD_PEPPERBOX, \CARD_BUFFALO_RIFLE, \CARD_HOWITZER];

    private const CANCEL_END_TURN = 0.1;
    private const PASS = 0.25;
    private const SINGLE_MISSED = 0.2;
    private const ABILITY = 0.25;
    private const DODGE_CITY_ABILITIES = [\JOSE_DELGADO, \CHUCK_WENGAM, \DOC_HOLYDAY];
    private const DEFAULT_ORDER = 0.3;
    private const CHANGE_PREFERENCE = 0.005;
    private const AGREE_TO_DISCLAIMER = 0.05;

    /** $wanted: the characters to take when offered */
    public function __construct(int $seed, private readonly array $wanted = [])
    {
        parent::__construct($seed);
    }

    public function next(int $stateId, array $active, \Closure $page): array
    {
        $playerId = $this->pick($active, 'a player to move');
        $view = $page($playerId);

        return $this->atAnyTime($view['gamedatas'])
            ?? ['player' => $playerId] + $this->move($stateId, $view['args'] ?? [], $view['gamedatas']['players'], $playerId);
    }

    /** What the client sends whoever is to move. */
    private function atAnyTime(array $gamedatas): ?array
    {
        if ($this->chance(self::CHANGE_PREFERENCE)) {
            return [
                'player' => (int) $this->pick(array_keys($gamedatas['players']), 'a player'),
                'action' => 'actChangePref',
                'args' => ['pref' => \OPTION_GENERAL_STORE_LAST_CARD, 'value' => $this->pick([0, 1], 'a value'), 'silent' => false],
            ];
        }
        $reading = $gamedatas['notAgreedToDisclaimer'] ?? [];
        if ($reading !== [] && $this->chance(self::AGREE_TO_DISCLAIMER)) {
            return ['player' => (int) $this->pick($reading, 'a player'), 'action' => 'actAgreedToDisclaimer', 'args' => []];
        }

        return null;
    }

    /** $players: the gamedatas of the players, as `$me` sees them */
    private function move(int $stateId, array $args, array $players, int $me): array
    {
        $offered = $args['_private'] ?? [];
        $handIds = array_column($players[$me]['hand'], 'id');

        return match ($stateId) {
            \ST_CHOOSE_CHARACTER => $this->chooseCharacter($offered['characters']),
            \ST_ACTIVE_DRAW_CARD => self::send('actDraw', ['selected' => (string) $this->pick($offered['options'], 'a place to draw from')]),
            \ST_PLAY_CARD => $this->playCard($offered, $players, $me),
            \ST_REACT => $this->react($args, $players[$me]),
            \ST_REACT_BEER => $this->reactBeer($args, $handIds),
            \ST_SELECT_CARD => self::send('actSelect', ['cards' => $this->someIds($args['cards'] ?: $offered['cards'], $args['amountToPick'])]),
            \ST_DISCARD_EXCESS => $this->chance(self::CANCEL_END_TURN)
                ? self::send('actCancelEndTurn')
                : self::send('actDiscardExcess', ['cards' => $this->someIds($offered, $args['amount'])]),
            \ST_PRE_ELIMINATE => $offered === [] || $this->chance(self::DEFAULT_ORDER)
                ? self::send('actDefautDiscardExcess')
                : self::send('actDiscardEliminate', ['cards' => $this->someIds($offered, $args['amount'])]),
            \ST_VICE_PENALTY => $offered === [] || $this->chance(self::DEFAULT_ORDER)
                ? self::send('actDefautDiscardVicePenalty')
                : self::send('actDiscardVicePenalty', ['cards' => $this->someIds($offered, $args['amount'])]),
            \ST_CHOOSE_AND_DISCARD_BLUE_CARD => self::send('actDiscardBlue', ['card' => $this->pick($offered['cards'], 'a blue card')['id']]),
            \ST_BLOOD_BROTHERS => $this->chance(0.5) && $offered['players'] !== []
                ? self::send('actReactBloodBrothers', ['playerId' => $this->pick($offered['players'], 'a blood brother')])
                : self::send('actReactBloodBrothers'),
            \ST_HARD_LIQUOR => self::send($this->pick(['actHardLiquorGainHP', 'actDeclineHardLiquor'], 'a button')),
            \ST_RANCH => $this->ranch($offered['cards']),
            \ST_PEYOTE => self::send('actPeyoteGuess', ['isRed' => $this->chance(0.5)]),
            \ST_BRAWL_CHOOSE => $this->chooseCardOfVictim('actBrawl', $args),
            \ST_VERA_CHOOSE => self::send('actChooseVeraCharacter', ['character' => $this->pick($args['characters'], 'a character to copy')['characterId']]),
            \ST_SHARE_CARDS => $this->chooseCardOfVictim('actShareCards', $args),
            default => throw new \LogicException("The bot has no move for state {$stateId}"),
        };
    }

    private function chooseCharacter(array $offered): array
    {
        $ids = array_column($offered, 'characterId');
        $wanted = array_values(array_intersect($ids, $this->wanted));

        return self::send('actChooseCharacter', ['character' => $this->pick($wanted ?: $ids, 'a character')]);
    }

    private function playCard(array $offered, array $players, int $me): array
    {
        $hand = $players[$me]['hand'];
        if (($offered['character'] ?? null) === \SID_KETCHUM && count($hand) >= 2 && $this->chance(self::ABILITY)) {
            return self::send('actUseAbility', ['cards' => $this->someIds($hand, 2)]);
        }
        if (in_array($offered['character'] ?? null, self::DODGE_CITY_ABILITIES, true) && $this->chance(self::ABILITY)) {
            return self::send('actUseAbility', $this->abilityArgs($offered['ability'] ?? []));
        }
        $cards = array_column(array_filter($offered['cards'], fn(array $card) => $card['options'] !== null), null, 'id');
        $mustPlay = array_find($cards, fn(array $card) => $card['mustPlay'] ?? false);
        $ways = array_filter(array_map(
            fn(array $card) => $this->waysToPlay($card, $cards, $players, $me),
            array_column(self::highlightedFirst($cards, $players[$me]), null, 'id'),
        ));
        $attacks = array_filter(
            $ways,
            fn(int $id) => self::isAttack($id, $players[$me]),
            ARRAY_FILTER_USE_KEY,
        );
        if ($ways === [] || ($mustPlay === null && $this->chance($attacks === [] ? self::END_TURN : self::END_TURN / 3))) {
            // The button is there with a highlighted card too, but it only says that the card comes first
            if ($mustPlay === null) {
                return self::send('actEndTurn');
            }
        }

        if ($attacks !== [] && $this->chance(self::ATTACK)) {
            $ways = $attacks;
        }

        return self::send('actPlayCard', $this->pick($this->pick($ways, 'a card to play'), 'a way to play it'));
    }

    private function abilityArgs(array $asked): array
    {
        $cards = array_map(fn(int $id) => ['id' => $id], $asked['card_ids'] ?? []);

        if (!isset($asked['targets'])) {
            return $cards === [] ? [] : ['cards' => $this->someIds($cards, $asked['amount'])];
        }
        $target = $this->pick($asked['targets'], 'a player to shoot at');
        do {
            $chosen = $this->someIds($cards, $asked['amount']);
        } while (array_diff(explode(';', $chosen), $asked['unaffected_by'][$target] ?? []) === []);

        return ['cards' => $chosen, 'player' => $target];
    }

    /**
     * Law Of The West: the server refuses another card of the highlighted card's kind, and says so.
     *
     * Returns the cards a player would click
     */
    private static function highlightedFirst(array $cards, array $player): array
    {
        $highlighted = array_find($cards, fn(array $card) => $card['mustPlay'] ?? false);

        return array_values(array_filter($cards, fn(array $card) => $highlighted === null
            || $card['id'] === $highlighted['id']
            || self::kind($card['id'], $player) !== self::kind($highlighted['id'], $player)));
    }

    private static function isAttack(int $id, array $player): bool
    {
        $inPlay = array_column($player['inPlay'], 'type', 'id')[$id] ?? null;

        return $inPlay === null
            ? in_array(self::kind($id, $player), self::ATTACKS, true)
            : in_array($inPlay, self::GREEN_ATTACKS, true);
    }

    /** Calamity Janet's Missed! is a BANG! to the server. A card in play has no kind here. */
    private static function kind(int $id, array $player): ?int
    {
        $type = array_column($player['hand'], 'type', 'id')[$id] ?? null;
        $ability = $player['copiedCharacterId'] ?? $player['characterId'];
        if ($ability === \CALAMITY_JANET && $type === \CARD_MISSED) {
            return \CARD_BANG;
        }

        return $type;
    }

    /**
     * Everything the client can send after a click on this card.
     *
     * $cards: the offered cards by id
     */
    private function waysToPlay(array $card, array $cards, array $players, int $me, int $alsoDiscarded = 0): array
    {
        $options = $card['options'];
        $types = $options['target_types'];
        $id = $card['id'];
        if (isset($options['additional_cards'])) {
            unset($card['options']['additional_cards']);
            $discarded = ['additionalCardId' => $this->pick($options['additional_cards'], 'another card to discard')];

            return array_map(fn(array $way) => $way + $discarded, $this->waysToPlay($card, $cards, $players, $me, 1));
        }
        if (in_array(\TARGET_NONE, $types, true)) {
            return [['id' => $id]];
        }
        $atPlayer = fn(int $target, array $more = []) => ['id' => $id, 'player' => $target, 'optionType' => 'player'] + $more;
        $atCard = fn(int $target, int $cardId) => ['id' => $id, 'player' => $target, 'optionType' => \LOCATION_INPLAY, 'optionArg' => $cardId];

        $ways = [];
        $second = $options['with_another_card'] ?? null;
        foreach ($second['cards'] ?? [] as $other) {
            if (!isset($cards[$other['id']])) {
                continue;
            }
            foreach ($other['options']['targets'] as $target) {
                $ways[] = $atPlayer($target, ['secondCardId' => $other['id']]);
            }
        }
        if ($second['strict'] ?? false) {
            return $ways;
        }
        if (in_array(\TARGET_PLAYER, $types, true)) {
            foreach ($options['targets'] as $target) {
                $ways[] = $atPlayer($target);
            }
        }
        if (in_array(\TARGET_CARD, $types, true)) {
            $isInHand = in_array($id, array_column($players[$me]['hand'], 'id'), true);
            $played = ($isInHand ? 1 : 0) + $alsoDiscarded;
            foreach ($options['targets'] as $target) {
                if ($players[$target]['handCount'] > ($target === $me ? $played : 0)) {
                    $ways[] = $atPlayer($target);
                }
                foreach ($players[$target]['inPlay'] as $inPlay) {
                    if ($inPlay['id'] === $id) {
                        continue;
                    }
                    $ways[] = $atCard($target, $inPlay['id']);
                }
            }
        }
        if (in_array(\TARGET_ALL_CARDS, $types, true)) {
            foreach ($options['card_targets'] as $target) {
                foreach ($players[$target]['inPlay'] as $inPlay) {
                    $ways[] = $atCard($target, $inPlay['id']);
                }
            }
        }

        return $ways;
    }

    private function react(array $args, array $player): array
    {
        $cards = self::highlightedFirst($args['_private']['cards'] ?? [], $player);
        $character = $args['_private']['character'] ?? null;
        $canUse = $character !== null && ($character !== \SID_KETCHUM || count($player['hand']) >= 2);
        if ($canUse && $this->chance(self::ABILITY)) {
            return self::send('actUseAbility', ['cards' => $character === \SID_KETCHUM ? $this->someIds($player['hand'], 2) : '']);
        }
        if ($cards === [] || $this->chance(self::PASS)) {
            return self::send(($args['type'] ?? null) === \REACT_TYPE_RUSSIAN_ROULETTE ? 'actPassEndRussianRoulette' : 'actPass');
        }
        $first = $this->pick($cards, 'a card to react with');
        $chosen = [$first['id']];
        $typesInPlay = array_column($player['inPlay'], 'type', 'id');
        // The green card a Ricochet is aimed at (amount 1) is only used alone, a Barrel goes along with a Missed!
        $others = array_filter($cards, fn(array $card) => $card['id'] !== $first['id']
            && ($card['amount'] > 1 || ($typesInPlay[$card['id']] ?? null) === \CARD_BARREL));
        if ($first['amount'] > 1 && $others !== [] && !$this->chance(self::SINGLE_MISSED)) {
            $chosen[] = $this->pick($others, 'a second card to react with')['id'];
        }

        return self::send('actReact', ['cards' => implode(';', $chosen)]);
    }

    private function reactBeer(array $args, array $handIds): array
    {
        $beers = $args['_private']['cards'] ?? [];
        if (($args['_private']['character'] ?? null) === \SID_KETCHUM && count($handIds) >= 2 && $this->chance(0.5)) {
            return self::send('actUseAbility', ['cards' => implode(';', array_slice($this->random->shuffleArray($handIds), 0, 2))]);
        }
        if ($beers === [] || $this->chance(0.1)) {
            return self::send('actPass');
        }
        $enough = min($args['n'], count($beers));
        $amount = $this->chance(0.8) ? $enough : $this->random->getInt(1, $enough);

        return self::send('actReact', ['cards' => $this->someIds($beers, $amount)]);
    }

    private function chooseCardOfVictim(string $action, array $args): array
    {
        $ways = array_map(fn(array $card) => ['optionType' => \LOCATION_INPLAY, 'optionArg' => $card['id']], $args['cards']);
        if ($args['handCount'] > 0) {
            $ways[] = ['optionType' => 'player'];
        }

        return self::send($action, $this->pick($ways, 'a card of the other player'));
    }

    private function ranch(array $cards): array
    {
        if ($cards === [] || $this->chance(0.3)) {
            return self::send('actIgnoreRanch');
        }

        return self::send('actDiscardCardsRanch', ['cardIds' => $this->someIds($cards, $this->random->getInt(1, count($cards)))]);
    }

    /** Returns `$amount` of their ids, in random order, as the client sends them */
    private function someIds(array $cards, int $amount): string
    {
        if ($amount < 1 || $amount > count($cards)) {
            throw new \LogicException("The client cannot pick {$amount} of " . count($cards) . ' cards');
        }

        return implode(';', array_slice($this->random->shuffleArray(array_column($cards, 'id')), 0, $amount));
    }

    private static function send(string $action, array $args = []): array
    {
        return ['action' => $action, 'args' => $args];
    }
}
