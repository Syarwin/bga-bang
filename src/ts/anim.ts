export const PREFERENCE_ANIMATION_SPEED = 109;
/** Slow, Normal, Fast, Very fast */
const MULTIPLIERS: Record<number, number> = { 1: 2, 2: 1, 3: 0.5, 4: 0.08 };
const STORAGE_KEY = 'bangAnimationSpeed';

function applyMultiplier(speed: number): void {
    document.documentElement.style.setProperty('--am', String(MULTIPLIERS[speed] ?? 1));
}

/** The viewer's choice, also kept in the browser for the replays they watch */
export function setAnimationSpeed(speed: number): void {
    applyMultiplier(speed);
    localStorage.setItem(STORAGE_KEY, String(speed));
}

export function initAnimationSpeed(bga: BangBga): void {
    const preferred = bga.userPreferences.get(PREFERENCE_ANIMATION_SPEED);
    if (typeof g_replayFrom === 'undefined' && !g_archive_mode) {
        setAnimationSpeed(preferred);
        return;
    }
    // In a replay the preference may not be the viewer's, so their last speed wins
    const stored = Number(localStorage.getItem(STORAGE_KEY));
    applyMultiplier(stored in MULTIPLIERS ? stored : preferred);
}

/** Scales a duration by --am, which the SCSS times use too */
export function animDur(ms: number): number {
    const multiplier = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--am'));
    return Math.round(ms * (multiplier || 1));
}
