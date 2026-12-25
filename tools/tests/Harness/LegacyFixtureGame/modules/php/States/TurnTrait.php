<?php
declare(strict_types=1);

namespace BgaTools\LegacyFixtureGame\States;

/** A legacy game may keep traits of its Game in States/: they are no states. */
trait TurnTrait
{
    public function argTurn(): array
    {
        return ['active' => (int) $this->getActivePlayerId()];
    }

    public function actEnd(): void
    {
        $this->gamestate->nextState('next');
    }

    public function actReturnsAState(): int
    {
        return 99;
    }

    public function actBadTransition(): void
    {
        $this->gamestate->nextState('nowhere');
    }

    public function actToClass(): void
    {
        $this->gamestate->jumpToState(40);
    }
}
