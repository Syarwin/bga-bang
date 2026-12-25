<?php

$machinestates = [
    1 => [
        'name' => 'gameSetup',
        'type' => 'manager',
        'action' => 'stGameSetup',
        'transitions' => ['' => 5],
    ],
    5 => [
        'name' => 'start',
        'type' => 'game',
        'action' => 'stStart',
        'args' => 'argSilent',
    ],
    10 => [
        'name' => 'ask',
        'type' => 'multipleactiveplayer',
        'action' => 'stAsk',
        'args' => 'argAsk',
        'possibleactions' => ['actDone', 'actTyped'],
        'transitions' => [15 => 15],
    ],
    15 => [
        'name' => 'handOver',
        'type' => 'game',
        'action' => 'stHandOver',
        'transitions' => ['turn' => 30, 'end' => 99],
        'updateGameProgression' => true,
    ],
    30 => [
        'name' => 'turn',
        'type' => 'activeplayer',
        'args' => 'argTurn',
        'possibleactions' => ['actEnd', 'actReturnsAState', 'actBadTransition', 'actToClass'],
        'transitions' => ['next' => 15],
    ],
    99 => [
        'name' => 'gameEnd',
        'type' => 'manager',
        'action' => 'stGameEnd',
        'args' => 'argGameEnd',
    ],
];
