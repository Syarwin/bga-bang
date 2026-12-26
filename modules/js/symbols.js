export function tplSuit(color, colorOverride = '') {
    return `<span class="card-copy-color" data-color="${color}" data-color-override="${colorOverride}"></span>`;
}
export function replaceSuits(text) {
    return text.replace(/{([HDSC])}/g, (_match, suit) => tplSuit(suit));
}
export function logCardName(name, card, colorOverride) {
    let result = `${name} (${card.value}${tplSuit(card.color ?? '', colorOverride)}`;
    if (colorOverride) {
        result += `<span class="card-copy-color-override" data-color="${card.color}" data-color-override="${colorOverride}"></span>`;
    }
    return result + ')</span>';
}
export function formatPowers(powers) {
    return `<p>${powers.map((power) => _(power)).join('</p><p>')}</p>`;
}
export function truncate(text, length) {
    return text.length > length ? `${text.substring(0, length - 1)}&hellip;` : text;
}
