<?php

require_once 'modules/php/constants.inc.php';

// See Dokumentation.pptx for a flowchart about how the state-cycles

$machinestates = [
  /*
   * BGA framework initial state. Do not modify.
   */
  ST_GAME_SETUP => [
    'name' => 'gameSetup',
    'description' => '',
    'type' => 'manager',
    'action' => 'stGameSetup',
    'transitions' => [
      '' => ST_PRE_CHOOSE_CHARACTER,
    ],
  ],

  ST_DISCARD_EXCESS => [
    'name' => 'discardExcess',
    'description' => clienttranslate('${actplayer} must discard ${amount} cards before ending its turn'),
    'descriptionmyturn' => clienttranslate('${you} must discard ${amount} cards before ending your turn'),
    'type' => 'activeplayer',
    'action' => 'stDiscardExcess',
    'args' => 'argDiscardExcess',
    'possibleactions' => ['actCancelEndTurn', 'actDiscardExcess'],
  ],

  ST_PRE_ELIMINATE => [
    'name' => 'preEliminate',
    'description' => clienttranslate('${actplayer} must discard all their cards'),
    'descriptionmyturn' => clienttranslate('${you} must select the order in which you want to discard your cards'),
    'type' => 'activeplayer',
    'args' => 'argDiscardEliminate',
    'possibleactions' => ['actDiscardEliminate', 'actDefautDiscardExcess'],
  ],

  ST_VICE_PENALTY => [
    'name' => 'vicePenalty',
    'description' => clienttranslate('${actplayer} must discard all their cards (killing Vice penalty)'),
    'descriptionmyturn' => clienttranslate(
      '${you} must select the order in which you want to discard your cards (killing Vice penalty)'
    ),
    'type' => 'activeplayer',
    'args' => 'argDiscardEliminate',
    'possibleactions' => ['actDiscardVicePenalty', 'actDefautDiscardVicePenalty'],
  ],

  ST_CHOOSE_AND_DISCARD_BLUE_CARD => [
    'name' => 'chooseAndDiscardBlueCard',
    'description' => clienttranslate('${actplayer} must discard one blue card in front of them'),
    'descriptionmyturn' => clienttranslate('${you} must discard one blue card in front of you'),
    'type' => 'activeplayer',
    'args' => 'argChooseAndDiscardBlueCard',
    'possibleactions' => ['actDiscardBlue'],
  ],

  ST_HARD_LIQUOR => [
    'name' => 'hardLiquor',
    'description' => clienttranslate('${actplayer} may skip his drawing phase 1 to regain 1 life point'),
    'descriptionmyturn' => clienttranslate('${you} may skip his drawing phase 1 to regain 1 life point'),
    'type' => 'activeplayer',
    'args' => 'argHardLiquor',
    'possibleactions' => ['actHardLiquorGainHP', 'actDeclineHardLiquor'],
  ],

  ST_RANCH => [
    'name' => 'ranch',
    'description' => clienttranslate('${actplayer} may discard any number of cards from his hand to draw the same number of cards from the deck'),
    'descriptionmyturn' => clienttranslate('${you} may discard any number of cards from his hand to draw the same number of cards from the deck'),
    'type' => 'activeplayer',
    'args' => 'argRanch',
    'possibleactions' => ['actDiscardCardsRanch', 'actIgnoreRanch'],
  ],

  ST_PEYOTE => [
    'name' => 'peyote',
    'description' => clienttranslate('${actplayer} must guess the suit of the card they draw'),
    'descriptionmyturn' => clienttranslate('${you} try to guess the suit of the card you draw'),
    'type' => 'activeplayer',
    'args' => 'argPeyote',
    'possibleactions' => ['actPeyoteGuess'],
  ],

  // Studio only: the finished game stays open, so that its last moves can be taken back
  ST_STUDIO_GAME_OVER => [
    'name' => 'studioGameOver',
    'description' => 'The game is over (Studio only)',
    'descriptionmyturn' => 'The game is over (Studio only)',
    'type' => 'activeplayer',
  ],

  /*
   * BGA framework final state. Do not modify.
   */
  ST_GAME_END => [
    'name' => 'gameEnd',
    'description' => clienttranslate('End of game'),
    'type' => 'manager',
    'action' => 'stGameEnd',
    'args' => 'argGameEnd',
  ],
];
