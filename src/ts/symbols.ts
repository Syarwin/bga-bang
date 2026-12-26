export function tplSuit(color: string | number, colorOverride: string = ''): string {
    return `<span class="card-copy-color" data-color="${color}" data-color-override="${colorOverride}"></span>`;
}

/** {H}, {D}, {S} and {C} in a server text */
export function replaceSuits(text: string): string {
    return text.replace(/{([HDSC])}/g, (_match, suit: string) => tplSuit(suit));
}

export function logCardName(name: string, card: BangCard, colorOverride: string): string {
    let result = `${name} (${card.value}${tplSuit(card.color ?? '', colorOverride)}`;
    if (colorOverride) {
        result += `<span class="card-copy-color-override" data-color="${card.color}" data-color-override="${colorOverride}"></span>`;
    }
    return result + ')</span>';
}

export function formatPowers(powers: string[]): string {
    return `<p>${powers.map((power) => _(power)).join('</p><p>')}</p>`;
}

export function truncate(text: string, length: number): string {
    return text.length > length ? `${text.substring(0, length - 1)}&hellip;` : text;
}
