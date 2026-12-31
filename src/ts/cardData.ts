export type CardTypes = Map<number, BangCardType>;

export function cardTypes(cards: BangCardType[]): CardTypes {
    return new Map(Object.values(cards).map((card) => [card.type, { ...card, name: card.name.toUpperCase() }]));
}

export function cardView(
    types: CardTypes,
    card: BangCard & { flipped?: boolean; enforceTooltip?: boolean },
    colorOverride: string,
): BangCardView {
    const printed = types.get(card.type);
    return {
        id: card.id,
        uid: String(card.id),
        type: card.type,
        name: printed ? _(printed.name) : '',
        text: printed ? _(printed.text) : '',
        color: card.color ?? '',
        value: card.value ?? '',
        flipped: card.flipped ?? false,
        enforceTooltip: card.enforceTooltip ?? false,
        hasToBePutInPlay: printed?.isGreen ?? false,
        isWaiting: false,
        extraClass: '',
        colorOverride,
    };
}

export function backCard(): BangCardView {
    return {
        id: -1,
        uid: '-1',
        type: 'back',
        name: '',
        text: '',
        color: 0,
        value: 0,
        flipped: true,
        enforceTooltip: false,
        hasToBePutInPlay: false,
        isWaiting: false,
        extraClass: '',
        colorOverride: '',
    };
}

/** A copy that flies over the board, so it can't keep the id of the card it stands for */
export function flyingCard(card: BangCardView, suffix: string = 'slide'): BangCardView {
    return { ...card, uid: card.id + suffix, extraClass: `${card.extraClass} slide` };
}
