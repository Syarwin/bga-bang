// Mirrors modules/php/constants.inc.php, only what the client needs

export const CLIENT_VERSION = 1;

export const HIGH_NOON = 1;
export const DODGE_CITY = 2;
export const FISTFUL_OF_CARDS = 3;

export const TARGET_NONE = 0;
export const TARGET_CARD = 1;
export const TARGET_PLAYER = 2;
export const TARGET_ALL_CARDS = 3;

export const CARD_PANIC = 11;
export const CARD_CAT_BALOU = 12;
export const CARD_JAIL = 17;
export const CARD_BARREL = 19;
export const CARD_RAG_TIME = 29;
export const CARD_CONESTOGA = 40;
export const CARD_CAN_CAN = 41;

export const SID_KETCHUM = 9;
export const PAT_BRENNAN = 25;
export const JOSE_DELGADO = 26;
export const CHUCK_WENGAM = 27;
export const DOC_HOLYDAY = 29;

export const SHERIFF = 0;
export const DEPUTY = 1;
export const OUTLAW = 2;
export const RENEGADE = 3;

export const PREFERENCE_GENERAL_STORE_LAST_CARD = 108;

/** Notifications that are skipped, log line included, for the players listed in args.ignore */
export const IGNORABLE_NOTIFICATIONS = ['cardsGained', 'cardLostToDeck', 'updateHand'];
