import { Abilities } from './abilities.js';
import { Actions } from './actions.js';
import { initAnimationSpeed } from './anim.js';
import { Cards } from './cards.js';
import { IGNORABLE_NOTIFICATIONS } from './constants.js';
import { showGhostTownDisclaimer } from './disclaimer.js';
import { skipOtherExpansionsImages } from './expansions.js';
import { Hand } from './hand.js';
import { showPlayersHelp } from './help.js';
import { formatLog } from './logFormat.js';
import { Messages } from './messages.js';
import { Model } from './model.js';
import { PlayerPanels } from './playerPanels.js';
import { Players } from './players.js';
import { DialogManager } from './popup.js';
import { Selection } from './selection.js';
import { Settings } from './settings.js';
import { BloodBrothers } from './States/BloodBrothers.js';
import { BrawlChoose } from './States/BrawlChoose.js';
import { ChooseAndDiscardBlueCard } from './States/ChooseAndDiscardBlueCard.js';
import { ChooseCharacter } from './States/ChooseCharacter.js';
import { DiscardExcess } from './States/DiscardExcess.js';
import { DrawCard } from './States/DrawCard.js';
import { HardLiquor } from './States/HardLiquor.js';
import { Peyote } from './States/Peyote.js';
import { PlayCard } from './States/PlayCard.js';
import { PreEliminate } from './States/PreEliminate.js';
import { Ranch } from './States/Ranch.js';
import { React } from './States/React.js';
import { ReactBeer } from './States/ReactBeer.js';
import { SelectCard } from './States/SelectCard.js';
import { ShareCards } from './States/ShareCards.js';
import { VeraChoose } from './States/VeraChoose.js';
import { VicePenalty } from './States/VicePenalty.js';
import { Tooltips } from './tooltips.js';
import { tplBoard } from './tpls.js';

export class Game {
    private model: Model | undefined;
    private players: Players | undefined;

    constructor(private readonly bga: BangBga) {}

    setup(gamedatas: BangGamedatas): void {
        const { bga } = this;
        skipOtherExpansionsImages(bga, gamedatas.expansions);
        initAnimationSpeed(bga);
        bga.gameArea.getElement().insertAdjacentHTML('beforeend', tplBoard());

        const model = new Model(bga, gamedatas);
        const tooltips = new Tooltips(bga);
        const selection = new Selection(model);
        const actions = new Actions(bga);
        const dialogs = new DialogManager();
        const settings = new Settings(bga, model, actions, tooltips);
        const hand = new Hand(tooltips);
        const cards = new Cards(bga, model, selection, tooltips, hand, dialogs);
        const panels = new PlayerPanels(bga, tooltips);
        const players = new Players(bga, model, selection, tooltips, cards, hand, panels, settings);
        const abilities = new Abilities(actions, selection, model);
        this.model = model;
        this.players = players;

        settings.create(
            () => showPlayersHelp(model, dialogs),
            () => players.updateSeats(),
        );
        cards.createTable();
        players.create();
        if (gamedatas.gamestate.name !== 'chooseCharacter') players.markTurn(gamedatas.playerTurn);
        if (gamedatas.notAgreedToDisclaimer?.includes(model.playerId)) showGhostTownDisclaimer(bga, actions, dialogs);

        this.registerStates({ bga, model, actions, selection, tooltips, cards, players, dialogs, abilities });
        this.setupNotifications(cards, players, new Messages(bga));
        this.takeOverLayout(hand, settings);
    }

    private registerStates(context: BangContext): void {
        const states = {
            chooseCharacter: ChooseCharacter,
            drawCard: DrawCard,
            playCard: PlayCard,
            react: React,
            reactBeer: ReactBeer,
            selectCard: SelectCard,
            discardExcess: DiscardExcess,
            preEliminate: PreEliminate,
            vicePenalty: VicePenalty,
            chooseAndDiscardBlueCard: ChooseAndDiscardBlueCard,
            bloodBrothers: BloodBrothers,
            hardLiquor: HardLiquor,
            ranch: Ranch,
            peyote: Peyote,
            brawlChoose: BrawlChoose,
            shareCards: ShareCards,
            veraChoose: VeraChoose,
        };
        Object.entries(states).forEach(([name, State]) => this.bga.states.register(name, new State(context)));
    }

    private setupNotifications(cards: Cards, players: Players, messages: Messages): void {
        const { gameui, notifications } = this.bga;
        IGNORABLE_NOTIFICATIONS.forEach((type) =>
            gameui.notifqueue.setIgnoreNotificationCheck(type, (notif: { args?: { ignore?: number[] } }) =>
                Boolean(notif.args?.ignore?.includes(this.model!.playerId)),
            ),
        );
        // Every notification holds the queue for 1 ms only, the handlers wait() as long as their animations take
        notifications.setupPromiseNotifications({
            handlers: [cards, players, messages],
            minDuration: 1,
            minDurationNoText: 1,
            onStart: (name: string, log: string, args: BangNotifArgs['showMessage']) => {
                if (name === 'showMessage') messages.popup(log, args);
            },
        });
    }

    /** BGA reads these two from its own object only, not from this class */
    private takeOverLayout(hand: Hand, settings: Settings): void {
        const { gameui } = this.bga;
        gameui.onScreenWidthChange = () => hand.center();
        // It has been called once already
        gameui.onScreenWidthChange();

        const orderPanels = gameui.updatePlayerOrdering.bind(gameui);
        gameui.updatePlayerOrdering = () => {
            orderPanels();
            settings.moveToTop();
        };
    }

    bgaFormatText(log: string, args: any): { log: string; args: any } {
        return this.model ? formatLog(this.model, log, args) : { log, args };
    }

    onEnteringState(): void {
        this.players?.updateStatus();
    }

    /** Called with every new title, activation changes included */
    onUpdateActionButtons(): void {
        this.players?.updateStatus();
    }
}
