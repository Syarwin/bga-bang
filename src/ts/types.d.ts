// What PHP sends to the client: getAllDatas(), state args and notification args.
// An empty PHP map arrives as [], which reads like an empty object.

type BangIdMap<T> = { [id: number]: T };

// ---- Models ----

/** AbstractCard::jsonSerialize() */
interface BangCard {
    id: number;
    type: number;
    /** Suit: H, D, S or C */
    color?: string;
    value?: string;
}

/** AbstractEventCard::jsonSerialize() */
interface BangEventCard {
    id: number;
    type: number;
    /** The suit every card counts as while this event is active */
    colorOverride?: string | null;
}

/** getUiData() of a card or an event card: what is printed on every card of a type */
interface BangCardType {
    type: number;
    name: string;
    text: string;
    isGreen?: boolean;
}

/** Player::getUiCharacterSpecificData() */
interface BangCharacter {
    characterId: number;
    /** English name */
    character: string;
    powers: string[];
    bullets: number;
    hp: number;
}

/** Player::getUiData() */
interface BangPlayer extends Player {
    id: number;
    no: number;
    eliminated: number;
    unconscious: boolean;
    /** Added by the framework for colours that need a background */
    color_back?: string;
    characterId: number | null;
    /** English name, null until chosen */
    character: string | null;
    powers: string[];
    hp: number | null;
    bullets: number | null;
    /** Empty for everyone but the viewer */
    hand: BangCard[];
    handCount: number;
    /** null while hidden */
    role: number | null;
    inPlay: BangCard[];
    /** Empty for everyone but the viewer */
    preferences: BangIdMap<number>;
    /** Only Vera Custer: whose ability she has, null for nobody's */
    copiedCharacterId?: number | null;
}

/** distances[from][to] */
type BangDistances = BangIdMap<BangIdMap<number>>;

interface BangGamedatas extends Gamedatas<BangPlayer> {
    cards: BangCardType[];
    deckCount: number;
    discard: BangCard | null;
    /** Whose turn it is, 0 before the first one */
    playerTurn: number;
    distances: BangDistances;
    roundNumber: number;
    /** HIGH_NOON, DODGE_CITY, FISTFUL_OF_CARDS */
    expansions: number[];
    /** Green cards put in play this turn, which can't be used yet. Only with Dodge City */
    greenNotReady?: number[];
    /** The next four only with an event expansion */
    eventsDeckCount?: number;
    eventActive?: BangEventCard | null;
    eventNext?: BangEventCard | null;
    notAgreedToDisclaimer?: number[] | null;
}

// ---- State args ----

/** What Player::addOptionsTo() and the cards' getPlayOptions() return */
interface BangPlayOptions {
    /** TARGET_* values */
    target_types: number[];
    targets?: number[];
    status_bar_message?: string;
    confirmationMsg?: string;
    with_another_card?: {
        /** The first card can't be played alone */
        strict: boolean;
        cards: { id: number; options: { targets: number[] } }[];
        targets?: number[];
    };
    /** Whose cards in play a BANG! can be aimed at (Ricochet) */
    card_targets?: number[];
    /** One of these has to be discarded together with the card */
    additional_cards?: number[];
}

interface BangHandCard {
    id: number;
    options: BangPlayOptions;
    type?: number;
    mustPlay?: boolean;
}

interface BangReactionCard {
    id: number;
    /** How many such cards it takes */
    amount: number;
    options: BangPlayOptions;
    mustPlay?: boolean;
}

interface BangChooseCharacterArgs {
    _private?: { characters: BangCharacter[] };
}

interface BangDrawCardArgs {
    /** 'deck', 'discard', the id of a player to draw from, or 'card' and the id of a card in play */
    _private?: { options: (string | number)[] };
}

/** The cards to discard for an ability, then the player it is used on */
interface BangAbilityOptions {
    card_ids: number[];
    amount: number;
    targets?: number[];
    /** By player: the cards that don't work on them, one other card is needed */
    unaffected_by?: BangIdMap<number[]>;
}

interface BangPlayCardArgs {
    _private?: {
        cards: BangHandCard[];
        /** Set when the character's ability can be used now */
        character: number | null;
        /** Only for an ability that asks for something */
        ability?: BangAbilityOptions;
    };
}

/** The Stack atom */
interface BangReactArgs {
    type: 'attack' | 'duel' | 'russian_roulette' | string;
    msgActive: string;
    msgInactive: string;
    src?: BangCard;
    attacker?: number | null;
    _private?: {
        cards: BangReactionCard[];
        character: number | null;
    };
}

interface BangReactBeerArgs {
    n: number;
    _private?: {
        cards: BangCard[];
        /** Sid Ketchum only */
        character?: number | null;
    };
}

/** An empty array when there is nothing left to select */
interface BangSelectCardArgs {
    /** Empty when the pool is private */
    cards?: BangCard[];
    amount?: number;
    amountToPick?: number;
    src?: string;
    _private?: { cards: BangCard[] };
}

interface BangDiscardExcessArgs {
    amount: number;
    _private?: BangCard[];
}

/** preEliminate and vicePenalty */
interface BangDiscardEliminateArgs {
    amount: number;
    _private?: BangCard[];
}

interface BangDiscardBlueCardArgs {
    amount: number;
    _private?: { cards: BangCard[] };
}

/** brawlChoose and shareCards: whose card is to be chosen, and what they have */
interface BangVictimsCardArgs {
    player_id: number;
    /** Coloured HTML once it has been shown in the title */
    player_name: string;
    /** In play */
    cards: BangCard[];
    handCount: number;
}

/** Empty while there are no abilities */
interface BangVeraChooseArgs {
    characters: { player_id: number; characterId: number }[];
}

interface BangBloodBrothersArgs {
    _private?: { players: number[] };
}

/** hardLiquor and peyote: two button labels */
interface BangTwoOptionsArgs {
    options: string[];
}

interface BangRanchArgs {
    _private?: { cards: BangCard[] };
}

// ---- Notification args ----

interface BangPlayerNotifArgs {
    player_id: number;
    player_name: string;
    msgYou?: string;
}

interface BangNotifArgs {
    studioReload: Record<string, never>;
    cardPlayed: BangPlayerNotifArgs & {
        card: BangCard;
        target: 'inPlay' | 'discard';
        player_id2?: number;
        target_card?: BangCard;
        /** A green card put in play, which can't be used this turn */
        isWaiting?: boolean;
    };
    /** A turn begins: every green card in play can be used */
    greenCardsReady: Record<string, never>;
    cardsGained: BangPlayerNotifArgs & {
        /** One card, or cards. Neither for those who may not see them */
        card?: BangCard;
        cards?: BangCard[];
        amount?: number;
        /** A player id when the card is taken from that player */
        src: 'deck' | 'discard' | number;
        target: 'hand' | 'inPlay';
        player_id2?: number;
        deckCount?: number;
        /** The new top of the discard pile */
        nextCard?: BangCard | null;
        isSelection?: boolean;
        /** Players who got a message of their own */
        ignore?: number[];
    };
    cardLost: BangPlayerNotifArgs & { card: BangCard };
    cardLostToDeck: BangPlayerNotifArgs & {
        card?: BangCard;
        deckCount: number;
        ignore?: number[];
    };
    flipCard: BangPlayerNotifArgs & {
        card: BangCard;
        src_name: string;
        src_id: number;
        deckCount: number;
        event: BangEventCard | null;
    };
    reshuffle: { deckCount: number };
    newEvent: {
        eventActive: BangEventCard;
        eventNext: BangEventCard | null;
        eventActiveName: string;
        eventsDeckCount: number;
    };
    updateHP: BangPlayerNotifArgs & { hp: number; amount: number };
    updateHand: BangPlayerNotifArgs & {
        total: number;
        card?: BangCard;
        ignore?: number[];
    };
    /** Sent by the framework */
    playerEliminated: { who_quits: number };
    playerUnconscious: BangPlayerNotifArgs;
    updatePlayers: BangPlayerNotifArgs & {
        players: BangIdMap<BangPlayer>;
        role_name: string;
    };
    updateDistances: { distances: BangDistances };
    updatePlayersRoles: BangPlayerNotifArgs & {
        players: BangIdMap<BangPlayer>;
        role_name: string;
    };
    showMessage: { showAsPopup?: boolean } & Record<string, unknown>;
    characterChosen: BangPlayerNotifArgs & {
        character: BangCharacter;
        character_name: string;
    };
    /** Vera Custer has the ability of another character, or no longer */
    characterCopied: BangPlayerNotifArgs & {
        copiedCharacterId: number | null;
        character_name?: string;
    };
}

// ---- Client ----

type BangBga = Bga<BangPlayer, BangGamedatas>;

/** A card as the templates draw it */
interface BangCardView {
    id: number;
    /** Ends the element id, tells apart copies of one card */
    uid: string;
    type: number | 'back';
    name: string;
    text: string;
    color: string | number;
    value: string | number;
    flipped: boolean;
    enforceTooltip: boolean;
    /** A green card that is not in play */
    hasToBePutInPlay: boolean;
    /** A green card that can't be used yet */
    isWaiting: boolean;
    extraClass: string;
    colorOverride: string;
}

interface BangRole {
    role: number;
    name: string;
    text: string;
}

type BangButtonColor = 'primary' | 'secondary' | 'alert';

/** What the state classes work with: built by Game */
interface BangContext {
    bga: BangBga;
    model: import('./model.js').Model;
    actions: import('./actions.js').Actions;
    selection: import('./selection.js').Selection;
    tooltips: import('./tooltips.js').Tooltips;
    cards: import('./cards.js').Cards;
    players: import('./players.js').Players;
    dialogs: import('./popup.js').DialogManager;
    abilities: import('./abilities.js').Abilities;
}

// bga-framework.d.ts leaves these out
declare function __(site: 'lang_mainsite', text: string): string;

interface Gamestate {
    multiactive?: (number | string)[];
}

interface GameGui<P extends Player = Player, G extends Gamedatas<P> = Gamedatas<P>> {
    notifqueue: GameNotifQueue;
    updatePlayerOrdering(): void;
}

interface DojoAnimation {
    /** Added by slideTemporaryObject() */
    promise: Promise<void>;
}
