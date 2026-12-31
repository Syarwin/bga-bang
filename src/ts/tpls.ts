import { unreleased } from './unreleased.js';

export function tplBoard(): string {
    return `<div id="board-wrapper">
  <div id="board"></div>
</div>`;
}

export function tplHand(role: BangRole | null): string {
    return `<div id="hand">
	<div id="role-container" data-role="${role?.role ?? ''}">
		<div id="role-card">
			<div id="role-name">${role?.name ?? ''}</div>
			<div id="role-text">${role?.text ?? ''}</div>
		</div>
	</div>
	<div id="hand-cards"></div>
</div>`;
}

export function tplTable(deckCount: number): string {
    return `<div id="table">
	<div id="table-container">
	    <div class="cards-row">
            <div id="deck">
              <span class="deckCount" id="mainDeckCount">${deckCount}</span>
            </div>
            <div id="discard"></div>
	    </div>
	</div>
</div>`;
}

export function tplEventsRow(): string {
    return `<div class="cards-row">
    <div id="eventNext">
        <span class="deckCount" id="eventsDeckCount"></span>
    </div>
    <div id="eventActive"></div>
</div>`;
}

export function tplPlayerBoardData(player: BangPlayer): string {
    return `<div class='bang-player-board' id="bang-player-board-${player.id}" data-max-bullets="${player.bullets}" data-bullets="${player.hp}" data-hand="${player.handCount}">
  <ul class='player-bullets'>
    <li class='bullet'></li>
    <li class='bullet'></li>
    <li class='bullet'></li>
    <li class='bullet'></li>
    <li class='bullet'></li>
    <li class='bullet'></li>
  </ul>
  <div class='player-cards'>
    <span class="player-hand-card"></span>
    <span class='player-handcount'></span>
  </div>
</div>`;
}

export function tplHelpDialogRole(role: BangRole): string {
    return `<div id="dialog-role-${role.role}" data-role="${role.role}" class="dialog-role">
  <div class="dialog-role-count">
    <span id="dialog-role-count-${role.role}">1</span>
    ${role.name}
  </div>
  <div class="dialog-role-img"></div>
  <div class="dialog-role-desc">${role.text}</div>
</div>`;
}

export function tplHelpDialogCharacter(player: BangPlayer, character: string, powers: string, copied: string): string {
    return `<div data-role="${player.role ?? 'hidden'}" class="dialog-character" data-character='${player.characterId}'>
  <div class="dialog-player-name" style="color:#${player.color}">${player.name}</div>
  <div class="dialog-character-name">${character}</div>
  <div class="dialog-character-background-container">
    <div class="dialog-character-background"></div>
  </div>
  <div class="dialog-character-desc">${powers}</div>
  ${copied}
</div>`;
}

export function tplHelpDialogCopiedCharacter(character: string, powers: string): string {
    return `<div class="dialog-character-name">${character}</div>
  <div class="dialog-character-desc">${powers}</div>`;
}

export function tplPlayerRole(playerId: number, role: number): string {
    return `<div class='player-role' id="player-role-${playerId}" data-role='${role}'></div>`;
}

export function tplPlayer(view: { player: BangPlayer; seat: number; shortName: string; character: string }): string {
    const { player, seat, shortName, character } = view;
    return `<div class='bang-player' id='bang-player-${player.id}' data-role="${player.role ?? 'hidden'}" data-no="${seat}">
	<div class='bang-player-container'>
		<div class='player-inplay' id="player-inplay-${player.id}">
		</div>
		<div id="player-character-${player.id}" class='player-info' data-character='${player.characterId}' data-max-bullets="${player.bullets}" data-bullets="${player.hp}" data-hand="${player.handCount}">
			<div class="player-character-name">${character}</div>
			<div class="player-character-background">
        <div class="player-character-hourglass"></div>
      </div>
			<div class='player-name' data-color="${player.color}" style="color:#${player.color};"><span>${shortName}</span></div>
			<div class='player-cards'>
				<span class="player-hand-card"></span>
				<span class='player-handcount'></span>
			</div>

			<ul class='player-bullets' id='player-bullets-${player.id}' >
				<li class='bullet'></li>
				<li class='bullet'></li>
				<li class='bullet'></li>
				<li class='bullet'></li>
				<li class='bullet'></li>
				<li class='bullet'></li>
			</ul>
			<div class="player-star"></div>
      <div class='player-distance' id='player-distance-${player.id}'>0</div>
		</div>
	</div>
</div>`;
}

export function tplPlayerNoCharacter(view: { player: BangPlayer; seat: number; shortName: string; character: string }): string {
    const { player, seat, shortName } = view;
    return `<div class='bang-player' id='bang-player-${player.id}' data-role="${player.role ?? 'hidden'}" data-no="${seat}">
	<div class='bang-player-container'>
		<div class='player-inplay' id="player-inplay-${player.id}">
		</div>
		<div id="player-character-${player.id}" class='player-info empty'>
			<div class='player-name' data-color="${player.color}" style="color:#${player.color};"><span>${shortName}</span></div>
			<div class="player-star"></div>
      <div class='player-distance' id='player-distance-${player.id}'>0</div>
		</div>
	</div>
</div>`;
}

export function tplCharacter(card: BangCharacter, powers: string): string {
    return `<div id='character-${card.characterId}' class='player-info' data-character='${card.characterId}' data-max-bullets='${card.bullets}' data-bullets='${card.bullets}'>
        <div class="player-character-name">${card.character}</div>
        <div class="player-character-background"></div>
        <div class='player-character-powers'>${powers}</div>
        <ul class='player-bullets'>
            <li class='bullet'></li>
            <li class='bullet'></li>
            <li class='bullet'></li>
            <li class='bullet'></li>
            <li class='bullet'></li>
            <li class='bullet'></li>
        </ul>
    </div>`;
}

export function tplCopiedCharacter(playerId: number, characterId: number): string {
    return `<div class="copied-character" id="copied-character-${playerId}" data-character="${characterId}">
	<div class="copied-character-portrait"></div>
</div>`;
}

export function tplCharacterTooltip(card: { characterId: number | null; character: string }, powers: string): string {
    return `<div class="bang-character-tooltip">
	<div class="bang-character-tooltip-sizing">
		<div class='player-info' data-character='${card.characterId}'>
			<div class="player-character-name">${card.character}</div>
			<div class="player-character-background"></div>
			<div class='player-character-powers'>${powers}</div>
		</div>
	</div>
</div>`;
}

export function tplCard(card: BangCardView): string {
    return `<div class="bang-card ${card.flipped ? 'flipped' : ''} ${card.extraClass}" id="bang-card-${card.uid}" data-id="${card.id}" data-type="${card.type}">
	<div class="card-back"></div>
	<div class="card-front">
		<div class="card-name">${card.name}</div>
		<div class="card-background"></div>
		<div class="card-copy">
			<span class="card-copy-value">${card.value}</span>
			<span class="card-copy-color" data-color="${card.color}" data-color-override="${card.colorOverride}"></span>
			<span class="card-copy-color-override" data-color="${card.color}" data-color-override="${card.colorOverride}"></span>
		</div>
	</div>
</div>`;
}

export function tplEventCard(card: BangCardView): string {
    return `<div class="bang-card ${card.extraClass} event" id="bang-card-${card.uid}" data-id="${card.id}" data-type="${card.type}">
	<div class="card-front">
		<div class="card-name">${card.name}</div>
	    <div class="card-background"></div>
	</div>
</div>`;
}

export function tplCardTooltip(card: BangCardView): string {
    return `<div class="bang-card-tooltip">
	<div class="bang-card-tooltip-sizing">
		<div class="bang-card" id="bang-card-tooltip-${card.id}" data-type="${card.type}">
			<div class="card-back"></div>
			<div class="card-front">
				<div class="card-name">${card.name}</div>
				<div class="card-background"></div>
				<div class="card-copy">
					<span class="card-copy-value">${card.value}</span>
                    <span class="card-copy-color" data-color="${card.color}" data-color-override="${card.colorOverride}"></span>
                    <span class="card-copy-color-override" data-color="${card.color}" data-color-override="${card.colorOverride}"></span>
				</div>
			</div>
		</div>
	</div>
	<p>
	${card.text}
	</p>
	${card.hasToBePutInPlay ? `<p>${unreleased('Green card: put it in play first, it can be used from the next turn on')}</p>` : ''}
	${card.isWaiting ? `<p>${unreleased('Put in play this turn: it can be used from the next turn on')}</p>` : ''}
</div>`;
}

export function tplEventCardTooltip(card: BangCardView): string {
    return `<div class="bang-card-tooltip">
	<div class="bang-card-tooltip-sizing">
		<div class="bang-card event" id="bang-card-tooltip-${card.id}" data-type="${card.type}">
			<div class="card-front">
				<div class="card-name">${card.name}</div>
				<div class="card-background"></div>
			</div>
		</div>
	</div>
	<p>
	${card.text}
	</p>
</div>`;
}

export function tplCardDialog(): string {
    return `<div id="dialog-card-container"></div>
<div id="dialog-title-container"></div>
<div id="dialog-button-container"></div>`;
}

export function tplHelpDialog(): string {
    return `<div id="dialog-roles"></div>
<div id="dialog-players"></div>`;
}

export function tplConfigPlayerBoard(): string {
    return `<div class='player-board' id="player_board_config">
  <div id="player_config" class="player_board_content">
    <div id="player_config_row">
      <div id='help-icon'>
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512">
        <g class="fa-group">
          <path class="fa-secondary" fill="currentColor" d="M400 32H48A48 48 0 0 0 0 80v352a48 48 0 0 0 48 48h352a48 48 0 0 0 48-48V80a48 48 0 0 0-48-48zM224 430a46 46 0 1 1 46-46 46.06 46.06 0 0 1-46 46zm40-131.33V300a12 12 0 0 1-12 12h-56a12 12 0 0 1-12-12v-4c0-41.06 31.13-57.47 54.65-70.66 20.17-11.31 32.54-19 32.54-34 0-19.81-25.27-33-45.7-33-27.19 0-39.44 13.13-57.3 35.79a12 12 0 0 1-16.67 2.13L116.82 170a12 12 0 0 1-2.71-16.26C141.4 113 176.16 90 230.66 90c56.34 0 116.53 44 116.53 102 0 77-83.19 78.21-83.19 106.67z" opacity="0.4"></path>
          <path class="fa-primary" fill="currentColor" d="M224 338a46 46 0 1 0 46 46 46.05 46.05 0 0 0-46-46zm6.66-248c-54.5 0-89.26 23-116.55 63.76a12 12 0 0 0 2.71 16.24l34.7 26.31a12 12 0 0 0 16.67-2.13c17.86-22.66 30.11-35.79 57.3-35.79 20.43 0 45.7 13.14 45.7 33 0 15-12.37 22.67-32.54 34C215.13 238.53 184 254.94 184 296v4a12 12 0 0 0 12 12h56a12 12 0 0 0 12-12v-1.33c0-28.46 83.19-29.67 83.19-106.67 0-58-60.19-102-116.53-102z"></path>
        </g>
      </svg>
      </div>

      <div id="show-settings">
        <svg  xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512">
          <g>
            <path class="fa-secondary" fill="currentColor" d="M638.41 387a12.34 12.34 0 0 0-12.2-10.3h-16.5a86.33 86.33 0 0 0-15.9-27.4L602 335a12.42 12.42 0 0 0-2.8-15.7 110.5 110.5 0 0 0-32.1-18.6 12.36 12.36 0 0 0-15.1 5.4l-8.2 14.3a88.86 88.86 0 0 0-31.7 0l-8.2-14.3a12.36 12.36 0 0 0-15.1-5.4 111.83 111.83 0 0 0-32.1 18.6 12.3 12.3 0 0 0-2.8 15.7l8.2 14.3a86.33 86.33 0 0 0-15.9 27.4h-16.5a12.43 12.43 0 0 0-12.2 10.4 112.66 112.66 0 0 0 0 37.1 12.34 12.34 0 0 0 12.2 10.3h16.5a86.33 86.33 0 0 0 15.9 27.4l-8.2 14.3a12.42 12.42 0 0 0 2.8 15.7 110.5 110.5 0 0 0 32.1 18.6 12.36 12.36 0 0 0 15.1-5.4l8.2-14.3a88.86 88.86 0 0 0 31.7 0l8.2 14.3a12.36 12.36 0 0 0 15.1 5.4 111.83 111.83 0 0 0 32.1-18.6 12.3 12.3 0 0 0 2.8-15.7l-8.2-14.3a86.33 86.33 0 0 0 15.9-27.4h16.5a12.43 12.43 0 0 0 12.2-10.4 112.66 112.66 0 0 0 .01-37.1zm-136.8 44.9c-29.6-38.5 14.3-82.4 52.8-52.8 29.59 38.49-14.3 82.39-52.8 52.79zm136.8-343.8a12.34 12.34 0 0 0-12.2-10.3h-16.5a86.33 86.33 0 0 0-15.9-27.4l8.2-14.3a12.42 12.42 0 0 0-2.8-15.7 110.5 110.5 0 0 0-32.1-18.6A12.36 12.36 0 0 0 552 7.19l-8.2 14.3a88.86 88.86 0 0 0-31.7 0l-8.2-14.3a12.36 12.36 0 0 0-15.1-5.4 111.83 111.83 0 0 0-32.1 18.6 12.3 12.3 0 0 0-2.8 15.7l8.2 14.3a86.33 86.33 0 0 0-15.9 27.4h-16.5a12.43 12.43 0 0 0-12.2 10.4 112.66 112.66 0 0 0 0 37.1 12.34 12.34 0 0 0 12.2 10.3h16.5a86.33 86.33 0 0 0 15.9 27.4l-8.2 14.3a12.42 12.42 0 0 0 2.8 15.7 110.5 110.5 0 0 0 32.1 18.6 12.36 12.36 0 0 0 15.1-5.4l8.2-14.3a88.86 88.86 0 0 0 31.7 0l8.2 14.3a12.36 12.36 0 0 0 15.1 5.4 111.83 111.83 0 0 0 32.1-18.6 12.3 12.3 0 0 0 2.8-15.7l-8.2-14.3a86.33 86.33 0 0 0 15.9-27.4h16.5a12.43 12.43 0 0 0 12.2-10.4 112.66 112.66 0 0 0 .01-37.1zm-136.8 45c-29.6-38.5 14.3-82.5 52.8-52.8 29.59 38.49-14.3 82.39-52.8 52.79z" opacity="0.4"></path>
            <path class="fa-primary" fill="currentColor" d="M420 303.79L386.31 287a173.78 173.78 0 0 0 0-63.5l33.7-16.8c10.1-5.9 14-18.2 10-29.1-8.9-24.2-25.9-46.4-42.1-65.8a23.93 23.93 0 0 0-30.3-5.3l-29.1 16.8a173.66 173.66 0 0 0-54.9-31.7V58a24 24 0 0 0-20-23.6 228.06 228.06 0 0 0-76 .1A23.82 23.82 0 0 0 158 58v33.7a171.78 171.78 0 0 0-54.9 31.7L74 106.59a23.91 23.91 0 0 0-30.3 5.3c-16.2 19.4-33.3 41.6-42.2 65.8a23.84 23.84 0 0 0 10.5 29l33.3 16.9a173.24 173.24 0 0 0 0 63.4L12 303.79a24.13 24.13 0 0 0-10.5 29.1c8.9 24.1 26 46.3 42.2 65.7a23.93 23.93 0 0 0 30.3 5.3l29.1-16.7a173.66 173.66 0 0 0 54.9 31.7v33.6a24 24 0 0 0 20 23.6 224.88 224.88 0 0 0 75.9 0 23.93 23.93 0 0 0 19.7-23.6v-33.6a171.78 171.78 0 0 0 54.9-31.7l29.1 16.8a23.91 23.91 0 0 0 30.3-5.3c16.2-19.4 33.7-41.6 42.6-65.8a24 24 0 0 0-10.5-29.1zm-151.3 4.3c-77 59.2-164.9-28.7-105.7-105.7 77-59.2 164.91 28.7 105.71 105.7z"></path>
          </g>
        </svg>
      </div>
    </div>
    <div class='settingsControlsHidden' id="settings-controls-container"></div>
  </div>
</div>`;
}

export function tplNoEvents(text: string): string {
    return `<div id="noEvents">
  <div id="xIcon">
      <svg fill="#000000" id="xIcon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 460.775 460.775" xml:space="preserve">
          <path d="M285.08,230.397L456.218,59.27c6.076-6.077,6.076-15.911,0-21.986L423.511,4.565c-2.913-2.911-6.866-4.55-10.992-4.55
  c-4.127,0-8.08,1.639-10.993,4.55l-171.138,171.14L59.25,4.565c-2.913-2.911-6.866-4.55-10.993-4.55
  c-4.126,0-8.08,1.639-10.992,4.55L4.558,37.284c-6.077,6.075-6.077,15.909,0,21.986l171.138,171.128L4.575,401.505
  c-6.074,6.077-6.074,15.911,0,21.986l32.709,32.719c2.911,2.911,6.865,4.55,10.992,4.55c4.127,0,8.08-1.639,10.994-4.55
  l171.117-171.12l171.118,171.12c2.913,2.911,6.866,4.55,10.993,4.55c4.128,0,8.081-1.639,10.992-4.55l32.709-32.719
  c6.074-6.075,6.074-15.909,0-21.986L285.08,230.397z"/>
      </svg>
  </div>
  <div id="noEventsLexeme">${text}</div>
</div>`;
}

export function tplSettingSelect(id: string, name: string, values: Record<string, string>, selected: number | string): string {
    const options = Object.entries(values)
        .map(([value, label]) => `<option value='${value}' ${String(selected) === value ? 'selected="selected"' : ''}>${label}</option>`)
        .join('');

    return `
    <div class="preference_choice">
      <div class="row-data row-data-large">
        <div class="row-label">${name}</div>
        <div class="row-value">
          <select id="setting-${id}" class="bang-setting-select">${options}</select>
        </div>
      </div>
    </div>`;
}

export function tplDisclaimer(paragraphs: { text: string; header: boolean }[], buttonText: string): string {
    const body = paragraphs.map(({ text, header }) => (header ? `<h2>${text}</h2>` : `<p>${text}</p>`)).join('');

    return `<div class="popin_content">${body}<a href="#" id="i_agree_button" class="bgabutton bgabutton_blue"><span>${buttonText}</span></a></div>`;
}

export function tplModal(id: string, title: string, content: string): string {
    return `<div id="${id}_container" class="bang_popin_container bangPopup">
      <div id="${id}_underlay" class="bang_popin_underlay"></div>
      <div id="${id}_wrapper" class="bang_popin_wrapper">
        <div id="${id}" class="bang_popin">
          <h2 id="${id}_title" class="bang_popin_title">${title}</h2>
          <a href="#" id="${id}_close" class="bang_popin_closeicon"><i class="fa fa-times fa-2x" aria-hidden="true"></i></a>
          ${content}
        </div>
      </div>
    </div>`;
}
