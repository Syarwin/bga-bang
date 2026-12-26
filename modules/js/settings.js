import { PREFERENCE_ANIMATION_SPEED, setAnimationSpeed } from './anim.js';
import { PREFERENCE_GENERAL_STORE_LAST_CARD } from './constants.js';
import { byId, place } from './dom.js';
import { tplConfigPlayerBoard, tplSettingSelect } from './tpls.js';
const STORAGE_HAND_POSITION = 'bangHandPosition';
const STORAGE_PLAYER_POSITION = 'bangPlayerPosition';
function stored(key) {
    const value = localStorage.getItem(key);
    return value === null || Number.isNaN(Number(value)) ? '0' : value;
}
export class Settings {
    constructor(bga, model, actions, tooltips) {
        this.bga = bga;
        this.model = model;
        this.actions = actions;
        this.tooltips = tooltips;
        this.lastGeneralStore = 0;
    }
    get isViewerAtBottom() {
        return stored(STORAGE_PLAYER_POSITION) !== '0';
    }
    create(onHelp, onPlayerPosition) {
        place(tplConfigPlayerBoard(), 'player_boards', 'first');
        this.tooltips.text('help-icon', _('Informations about each role and character'));
        byId('help-icon').addEventListener('click', onHelp);
        byId('show-settings').addEventListener('click', () => this.toggle());
        this.tooltips.action('show-settings', _('Display some settings about the game.'));
        this.createGeneralStore();
        const places = { 0: _('Top'), 1: _('Bottom') };
        this.createSelect('handPosition', _('Hand position'), places, STORAGE_HAND_POSITION, (value) => byId('ebd-body').setAttribute('data-hand', value));
        byId('ebd-body').setAttribute('data-hand', stored(STORAGE_HAND_POSITION));
        this.createSelect('playerPosition', _('Current player position'), places, STORAGE_PLAYER_POSITION, onPlayerPosition);
    }
    moveToTop() {
        byId('player_boards').prepend(byId('player_board_config'));
    }
    createSelect(name, label, values, storageKey, onChange) {
        place(tplSettingSelect(name, label, values, stored(storageKey)), 'settings-controls-container');
        const select = byId(`setting-${name}`);
        select.addEventListener('change', () => {
            localStorage.setItem(storageKey, select.value);
            onChange(select.value);
        });
    }
    createGeneralStore() {
        const prefId = PREFERENCE_GENERAL_STORE_LAST_CARD;
        this.lastGeneralStore = this.bga.userPreferences.get(prefId);
        const values = { 1: _('Get card automatically if possible'), 0: _('Always choose cards manually') };
        const label = _('Get General Store cards automatically');
        place(tplSettingSelect(`pref-${prefId}`, label, values, this.lastGeneralStore), 'settings-controls-container');
        const select = byId(`setting-pref-${prefId}`);
        select.addEventListener('change', () => {
            this.bga.userPreferences.set(prefId, Number(select.value));
            this.preferenceChanged(prefId, Number(select.value));
        });
        this.bga.userPreferences.onChange = (changedId, value) => {
            if (changedId === PREFERENCE_ANIMATION_SPEED)
                setAnimationSpeed(value);
            this.preferenceChanged(changedId, value);
        };
    }
    preferenceChanged(prefId, value) {
        if (prefId !== PREFERENCE_GENERAL_STORE_LAST_CARD || value === this.lastGeneralStore)
            return;
        this.lastGeneralStore = value;
        byId(`setting-pref-${prefId}`).value = String(value);
        if (!this.model.isReadOnly)
            this.actions.send('actChangePref', { pref: prefId, value, silent: false });
    }
    checkPreferences(serverPreferences) {
        if (this.model.isReadOnly)
            return;
        Object.entries(serverPreferences).forEach(([prefId, serverValue]) => {
            const value = this.bga.userPreferences.get(Number(prefId));
            if (value !== null && value !== undefined && value !== Number(serverValue)) {
                this.actions.send('actChangePref', { pref: Number(prefId), value, silent: true });
            }
        });
    }
    toggle() {
        byId('settings-controls-container').classList.toggle('settingsControlsHidden');
        if (!byId('ebd-body').classList.contains('mobile_version'))
            return;
        document.querySelectorAll('.player-board').forEach((board) => {
            if (board.style.height !== 'auto') {
                board.style.setProperty('min-height', board.style.height);
                board.style.setProperty('height', 'auto');
            }
        });
    }
}
