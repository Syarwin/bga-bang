import { DODGE_CITY, FISTFUL_OF_CARDS, HIGH_NOON } from './constants.js';
const IMAGES = {
    [HIGH_NOON]: ['card_backgrounds_high_noon.jpg'],
    [DODGE_CITY]: ['card_backgrounds_dodge_city.jpg'],
    [FISTFUL_OF_CARDS]: ['card_backgrounds_fistful.jpg'],
};
export function skipOtherExpansionsImages(bga, played) {
    const others = Object.keys(IMAGES).map(Number).filter((expansion) => !played.includes(expansion));
    bga.images.dontPreloadImages(others.flatMap((expansion) => IMAGES[expansion]));
}
