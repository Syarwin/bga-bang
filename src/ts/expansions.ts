import { DODGE_CITY, FISTFUL_OF_CARDS, HIGH_NOON } from './constants.js';

/** What only a table with the expansion shows, in img/ */
const IMAGES: { [expansion: number]: string[] } = {
    [HIGH_NOON]: ['card_backgrounds_high_noon.jpg'],
    [DODGE_CITY]: ['card_backgrounds_dodge_city.jpg'],
    [FISTFUL_OF_CARDS]: ['card_backgrounds_fistful.jpg'],
};

/** BGA preloads every image of img/ once setup() is over, unless told not to */
export function skipOtherExpansionsImages(bga: BangBga, played: number[]): void {
    const others = Object.keys(IMAGES).map(Number).filter((expansion) => !played.includes(expansion));
    bga.images.dontPreloadImages(others.flatMap((expansion) => IMAGES[expansion]));
}
