export const PREFERENCE_ANIMATION_SPEED = 109;
const MULTIPLIERS = { 1: 2, 2: 1, 3: 0.5, 4: 0.08 };
const STORAGE_KEY = 'bangAnimationSpeed';
function applyMultiplier(speed) {
    document.documentElement.style.setProperty('--am', String(MULTIPLIERS[speed] ?? 1));
}
export function setAnimationSpeed(speed) {
    applyMultiplier(speed);
    localStorage.setItem(STORAGE_KEY, String(speed));
}
export function initAnimationSpeed(bga) {
    const preferred = bga.userPreferences.get(PREFERENCE_ANIMATION_SPEED);
    if (typeof g_replayFrom === 'undefined' && !g_archive_mode) {
        setAnimationSpeed(preferred);
        return;
    }
    const stored = Number(localStorage.getItem(STORAGE_KEY));
    applyMultiplier(stored in MULTIPLIERS ? stored : preferred);
}
export function animDur(ms) {
    const multiplier = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--am'));
    return Math.round(ms * (multiplier || 1));
}
