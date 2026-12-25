<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\TestCase;

/** The real game, headless: setup for 4 players, then one BANG! taken and one dodged. */
final class SetupSmokeTest extends TestCase
{
    private const PLAYERS = [2001, 2002, 2003, 2004];

    /** Nobody whose ability changes a distance, a draw or a hit. */
    private const CHARACTERS = [
        OPTION_CHAR_1 => WILLY_THE_KID,
        OPTION_CHAR_2 => VULTURE_SAM,
        OPTION_CHAR_3 => SID_KETCHUM,
        OPTION_CHAR_4 => CALAMITY_JANET,
    ];

    private Harness $h;

    protected function setUp(): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($this->h);
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
        $this->h->release();
        unset($this->h);
    }

    public function testFourPlayersReachTheSheriffsFirstTurn(): void
    {
        $this->h->createTable(self::PLAYERS, self::CHARACTERS);

        $sheriff = $this->h->activePlayerId();
        $this->assertSame(ST_PLAY_CARD, $this->h->stateId());
        $this->assertSame([SHERIFF, OUTLAW, OUTLAW, RENEGADE], $this->rolesInPlay());

        $inHands = 0;
        foreach (self::PLAYERS as $pId) {
            $isSheriff = $pId === $sheriff;
            $bullets = $this->player($pId, fn($player) => Players::getCharacterBullets($player->getCharacter())) + ($isSheriff ? 1 : 0);
            $this->assertSame([$bullets, $bullets], $this->player($pId, fn($player) => [$player->getHp(), $player->getBullets()]));
            // A card per bullet, and the Sheriff has already drawn 2
            $this->assertCount($bullets + ($isSheriff ? 2 : 0), $this->hand($pId));
            $inHands += count($this->hand($pId));
        }
        $this->assertSame(80 - $inHands, $this->h->read(fn() => Cards::getDeckCount()));
    }

    public function testEveryPlayerLoadsTheirOwnPage(): void
    {
        $this->h->createTable(self::PLAYERS, self::CHARACTERS);

        $sheriff = $this->h->activePlayerId();
        foreach (self::PLAYERS as $pId) {
            $page = $this->h->loadPage($pId);
            $this->assertSame($pId === $sheriff, isset($page['args']['_private']['cards']));
            foreach (self::PLAYERS as $other) {
                $seen = $page['gamedatas']['players'][$other];
                $this->assertCount($other === $pId ? $seen['handCount'] : 0, $seen['hand']);
                $this->assertSame($other === $pId || $other === $sheriff, $seen['role'] !== null);
            }
        }
    }

    public function testCharactersAreChosenByEveryPlayer(): void
    {
        $this->h->createTable(self::PLAYERS, [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE]);

        foreach (self::PLAYERS as $pId) {
            $this->assertSame(ST_CHOOSE_CHARACTER, $this->h->stateId());
            $offered = $this->h->loadPage($pId)['args']['_private']['characters'];
            $this->assertCount(2, $offered);
            $chosen = $offered[1]['characterId'];
            $this->h->act($pId, 'actChooseCharacter', ['character' => $chosen]);
            $this->assertSame($chosen, $this->player($pId, fn($player) => $player->getCharacter()));
        }

        $this->assertContains(ST_CHARACTER_SETUP, $this->h->transitions());
        foreach (self::PLAYERS as $pId) {
            $this->assertNotEmpty($this->hand($pId));
        }
    }

    public function testABangIsTaken(): void
    {
        [$attacker, $target] = $this->bangAtTheNextPlayer();
        $hp = $this->player($target, fn($player) => $player->getHp());
        $this->h->act($target, 'actPass');

        $this->assertSame($hp - 1, $this->player($target, fn($player) => $player->getHp()));
        $this->assertCount(1, $this->hand($target));
        $this->assertBackToTheTurnOf($attacker);
    }

    public function testABangIsDodgedWithAMissed(): void
    {
        [$attacker, $target] = $this->bangAtTheNextPlayer();
        $hp = $this->player($target, fn($player) => $player->getHp());
        $missed = $this->hand($target)[0];
        $this->h->act($target, 'actReact', ['cards' => (string) $missed]);

        $this->assertSame($hp, $this->player($target, fn($player) => $player->getHp()));
        $this->assertSame([], $this->hand($target));
        $this->assertSame($missed, $this->h->read(fn() => Cards::getLastDiscarded()->getId()));
        $this->assertBackToTheTurnOf($attacker);
    }

    /**
     * The Sheriff has a BANG! and a Beer, the next player a Missed!; the BANG! is played.
     *
     * @return array{int, int} the attacker and the target, who is to react
     */
    private function bangAtTheNextPlayer(): array
    {
        $this->h->createTable(self::PLAYERS, self::CHARACTERS);
        $attacker = $this->h->activePlayerId();
        $target = self::PLAYERS[(array_search($attacker, self::PLAYERS, true) + 1) % 4];
        $this->h->arrange(function () use ($attacker, $target): void {
            Cards::discardMany(Players::get($attacker)->getHand());
            Cards::discardMany(Players::get($target)->getHand());
            self::giveFromTheTable($attacker, CARD_BANG);
            self::giveFromTheTable($attacker, CARD_BEER);
            self::giveFromTheTable($target, CARD_MISSED);
        });

        $offered = $this->h->loadPage($attacker)['args']['_private']['cards'];
        $bang = array_values(array_filter($offered, fn(array $card) => $card['type'] === CARD_BANG))[0];
        $this->assertContains($target, $bang['options']['targets']);
        $this->h->act($attacker, 'actPlayCard', ['id' => $bang['id'], 'player' => $target, 'optionType' => 'player']);

        $this->assertSame([ST_REACT, $target], [$this->h->stateId(), $this->h->activePlayerId()]);

        return [$attacker, $target];
    }

    private static function giveFromTheTable(int $pId, int $type): void
    {
        $cards = Cards::getInLocation(LOCATION_DECK)->merge(Cards::getInLocation(LOCATION_DISCARD));
        $card = $cards->filter(fn($card) => $card->getType() === $type)->first();
        Cards::move($card->getId(), [LOCATION_HAND, $pId]);
    }

    private function assertBackToTheTurnOf(int $pId): void
    {
        $this->assertSame([ST_PLAY_CARD, $pId], [$this->h->stateId(), $this->h->activePlayerId()]);
        $this->assertSame($pId, $this->h->read(fn() => Rules::getCurrentPlayerId()));
        $this->assertCount(1, $this->hand($pId));
    }

    /** @return list<int> */
    private function rolesInPlay(): array
    {
        $roles = $this->h->read(fn() => array_values(Players::getAll()->map(fn($player) => $player->getRole())->toArray()));
        $order = [SHERIFF, OUTLAW, RENEGADE, DEPUTY];
        usort($roles, fn(int $a, int $b) => array_search($a, $order, true) <=> array_search($b, $order, true));

        return $roles;
    }

    private function player(int $pId, callable $fn): mixed
    {
        return $this->h->read(fn() => $fn(Players::get($pId)));
    }

    /** @return list<int> */
    private function hand(int $pId): array
    {
        return $this->h->read(fn() => array_values(Players::get($pId)->getHand()->getIds()));
    }
}
