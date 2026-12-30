/*
 * The browser tests' table: set up through the harness (`/harness/*` on the
 * test server, see server.php), then played in one tab per player, as on
 * Studio. Every test that uses `table` also fails on:
 *   - a console error or an uncaught exception (an unhandled promise
 *     rejection included) in any tab;
 *   - an action the server failed on, other than a player's mistake (a
 *     `UserException`), which BGA's client shows only as a banner;
 *   - a request that would leave localhost;
 *   - a `Validate`, `Payloads` or `Secrets` failure on the server.
 *
 * Tests wait with `idle()`, never with timeouts. Selectors use only the ids and
 * classes the TypeScript client will keep (the plan's block M1): `#bang-card-<id>`,
 * `#bang-player-<player id>`, `#hand`, `#popin_<dialog>`, the status bar's buttons.
 */
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test as base, expect, type BrowserContext, type Frame, type FrameLocator, type Locator, type Page } from '@playwright/test';

/** `BGA_CLIENT_SLOW=1`: animations as a player has them, to watch a run with `--headed`. */
const SLOW = process.env.BGA_CLIENT_SLOW === '1';

export const card = (id: number): string => `#bang-card-${id}`;
export const player = (playerId: number): string => `#bang-player-${playerId}`;

export interface NewTable {
    /** The game's lowest player count when left out. */
    players?: number;
    /** By option id, over the defaults. */
    options?: Record<string, number>;
    seed?: number;
    /** Preferences every player has before setup, by id. */
    prefs?: Record<string, number>;
}

/** A table with chosen characters and cards (tools/bga-client/Arranger.php): seats from 1 in turn order, names of constants. */
export interface Arranged {
    players?: number;
    seed?: number;
    options?: Record<string, number>;
    characters?: Record<number, string>;
    roles?: Record<number, string>;
    hands?: Record<number, string[]>;
    inPlay?: Record<number, string[]>;
    hp?: Record<number, number>;
    deck?: string[];
    discard?: string[];
    event?: string;
    /** Revealed at the start of the Sheriff's next turn */
    nextEvent?: string;
    prefs?: Record<string, number>;
}

/** The ids of the cards an arranged table put somewhere, in the order asked. */
export interface Cards {
    hands: Record<number, number[]>;
    inPlay: Record<number, number[]>;
    deck: number[];
}

/**
 * Runs in every document before its own scripts, reloads included: no CSS moves,
 * BGA's own included. Safe while no game code waits for `transitionend` / `animationend`.
 */
function switchAnimationsOff(): void {
    document.addEventListener('DOMContentLoaded', () => {
        const style = document.createElement('style');
        style.textContent = '*, *::before, *::after { transition: none !important; animation: none !important; }';
        document.head.appendChild(style);
    });
}

/** A table parked by the update test (tools/update/Park.php), as its side file has it. */
export interface Parked {
    situation: string;
    players: number[];
    state: number;
    moves: number;
    /** Who was to move when it was parked. */
    active: number;
}

/** Sent at any time: not a move. */
const ASIDE = /\/(actChangePref|actAgreedToDisclaimer)\.html/;

/** One player's tab. */
export class PlayerTab {
    constructor(
        readonly table: Table,
        readonly page: Page,
        readonly playerId: number,
    ) {}

    /** The game frame inside `/tableview`, for locators. */
    get game(): FrameLocator {
        return this.page.frameLocator('#game');
    }

    /** The same frame, to run code in. */
    get frame(): Frame {
        return this.page.frame('game')!;
    }

    /**
     * Waits for BGA's client to be up, then cuts its animations and pauses short. A card in flight shows in none of
     * the notification queue's fields, so it is counted here for `idle()`.
     */
    async loaded(): Promise<void> {
        await this.frame.waitForFunction(() => (window as any).gameui?.notifqueue && (window as any).gameui.gamedatas?.gamestate);
        await this.frame.evaluate((slow) => {
            const w = window as any;
            w.bgaLocal.timers = 0;
            if (!slow) switchMovesOff(w);
            const slide = w.gameui.slideTemporaryObject;
            w.gameui.slideTemporaryObject = function (...args: unknown[]) {
                const animation = slide.apply(this, args);
                w.bgaLocal.timers++;
                // After the client's own handlers of the same promise
                animation.promise.finally(() => setTimeout(() => w.bgaLocal.timers--, 0));

                return animation;
            };

            /** Dojo's animations, the flights of cards included, are JavaScript: the CSS rule does not reach them. */
            function switchMovesOff(w: any): void {
                const animation = w.dojo._Animation.prototype;
                const play = animation.play;
                animation.play = function (...args: unknown[]) {
                    this.duration = 1;
                    this.delay = 0;

                    return play.apply(this, args);
                };
                // Nor do the waits after a notification, sized for those animations, need to be as long. Not 0: card
                // moves of back-to-back notifications would overtake each other
                const queue = w.gameui.notifqueue;
                for (const type of Object.keys(queue.synchronous_notifs)) {
                    queue.synchronous_notifs[type] = Math.min(queue.synchronous_notifs[type], 100);
                }
                const wait = w.gameui.wait;
                w.gameui.wait = function (duration: number) {
                    return wait.call(this, Math.min(duration, 100));
                };
            }
        }, SLOW);
    }

    /** F5, then every tab settled. */
    async reload(): Promise<void> {
        await this.page.reload();
        await this.loaded();
        await this.table.idle();
    }

    /** A status bar button, by its label. */
    button(name: string | RegExp): Locator {
        const label = typeof name === 'string' ? new RegExp(`^\\s*${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*$`) : name;

        return this.game.locator('#generalactions .bgabutton').filter({ hasText: label });
    }

    /** The "I confirm" of BGA's confirmation dialog. */
    async confirm(): Promise<void> {
        await this.click(this.game.locator('.standard_popin .bgabutton').filter({ hasText: /confirm/i }));
    }

    /** Clicks, then waits for every tab to settle. */
    async click(target: Locator | string | RegExp, position?: { x: number; y: number }): Promise<void> {
        const locator = typeof target === 'object' && !(target instanceof RegExp) ? target : this.button(target);
        await locator.click({ position });
        await this.table.idle();
    }

    /** The state the client is in, as BGA's client has it. */
    async stateId(): Promise<number> {
        return this.frame.evaluate(() => Number((window as any).gameui.gamedatas.gamestate.id));
    }

    /** The status bar's title. */
    title(): Locator {
        return this.game.locator('#pagemaintitletext');
    }

    /** What this tab still waits for before it is settled, or null: every packet its player gets is in, and played out. */
    async busyWith(): Promise<string | null> {
        const lastPacket = await this.table.lastPacket(this.playerId);

        const busy = await this.frame.evaluate((lastPacket) => {
            const w = window as any;
            const gameui = w.gameui;
            const local = w.bgaLocal;
            if (!gameui?.notifqueue || !local) return 'the page to load';
            const q = gameui.notifqueue;
            const loader = document.getElementById('loader_mask');
            if (loader && getComputedStyle(loader).display !== 'none') return 'the loading screen to go';
            const running = document.getAnimations().filter((a) => {
                const timing = a.effect?.getComputedTiming();
                return a.playState === 'running' && timing?.iterations !== Infinity;
            });
            if (local.lastPacketId < lastPacket) return `packet ${lastPacket} (has ${local.lastPacketId})`;
            if (local.inflight.size > 0) return `call(s) ${[...local.inflight.values()].join(', ')}`;
            if (q.queue.length > 0) return `${q.queue.length} queued notification(s)`;
            if (q.waiting_from_notifend !== null) return `notification ${q.waiting_from_notifend?.type ?? '?'} to end`;
            if ((q.prevpacketBuffer?.length ?? 0) > 0) return `${q.prevpacketBuffer.length} buffered packet(s)`;
            if (gameui.isInterfaceLocked()) return 'the interface to unlock';
            if (local.timers > 0) return `${local.timers} card(s) in flight`;
            if (running.length > 0) return `${running.length} animation(s): ${running.map((a) => (a as any).animationName ?? (a.effect as any)?.target?.className ?? '?').slice(0, 3).join(', ')}`;

            return null;
        }, lastPacket).catch((error: Error) => {
            // An undo may reload every page
            if (error.message.includes('Execution context was destroyed')) return 'the page to reload';
            throw error;
        });

        return busy === null ? null : `player ${this.playerId}: ${busy}`;
    }
}

export class Table {
    readonly tabs: PlayerTab[] = [];
    readonly problems: string[] = [];
    players: number[] = [];
    /** The moves the server has accepted from any tab. */
    moves = 0;
    /** The moves it has refused or failed on. */
    refused = 0;
    /** Server check failures a test expects. */
    tolerated: RegExp | null = null;
    /** Console errors a test expects. */
    toleratedConsole: RegExp | null = null;

    constructor(private readonly context: BrowserContext, private readonly baseURL: string) {}

    /** A new table on the test server, its players' preferences set first. */
    async create(options: NewTable = {}): Promise<number[]> {
        const reply = await this.post('new', { seed: 1, ...options });
        this.players = reply.players;

        return this.players;
    }

    /** An arranged table, in the Sheriff's first turn. */
    async arrange(table: Arranged): Promise<Cards> {
        const reply = await this.post('arrange', { seed: 1, players: 4, ...table });
        this.players = reply.players;

        return reply;
    }

    /** A parked table of the update test, brought to the served code by `upgradeTableDb()`. */
    async parked(name: string, { old = false } = {}): Promise<Parked> {
        const reply = await this.post('parked', { name, old });
        this.players = reply.players;

        return reply;
    }

    /** A deploy: the table is upgraded and served by the working copy, open tabs stay as they are. */
    async update(): Promise<void> {
        const reply = await fetch(`${this.baseURL}/local/update`, { method: 'POST' });
        if (!reply.ok) throw new Error(`/local/update: ${(await reply.json()).error}`);
    }

    /** The tab of a seat: seats are in turn order, from 1. Opens every player's tab first. */
    async seats(): Promise<PlayerTab[]> {
        for (const playerId of this.players) {
            await this.open(playerId);
        }

        return this.tabs;
    }

    /** A Studio debug function, as the PHP tests' `$h->debug()`: `debug(pid, 'debug_playMoves', 3)`. */
    async debug(playerId: number, fn: string, ...args: (string | number)[]): Promise<void> {
        await this.post('debug', { pid: playerId, function: fn, args });
    }

    /** The next `bga_rand()` calls return these, as the PHP tests' `$h->queueRand()`. */
    async queueRand(...values: number[]): Promise<void> {
        await this.post('queueRand', { values });
    }

    /** `playerId`'s tab, opened and settled; each player has one, as on Studio. */
    async open(playerId: number): Promise<PlayerTab> {
        const page = await this.context.newPage();
        this.watch(page, playerId);
        // Headless sound: BGA leaves a rejected play() unhandled, an uncaught page error
        await page.addInitScript(() => { HTMLMediaElement.prototype.play = () => Promise.resolve(); });
        if (!SLOW) {
            await page.addInitScript(switchAnimationsOff);
        }
        await page.goto(`/tableview?as=${playerId}`);
        const tab = new PlayerTab(this, page, playerId);
        await tab.loaded();
        this.tabs.push(tab);
        await this.idle();

        return tab;
    }

    /** Closes every tab, before another table in the same test. */
    async closeTabs(): Promise<void> {
        await Promise.all(this.tabs.splice(0).map((tab) => tab.page.close()));
    }

    /** The tab of the player the client shows as active, in a state with one active player. */
    async active(): Promise<PlayerTab> {
        for (const tab of this.tabs) {
            if (await tab.frame.evaluate(() => (window as any).gameui.isCurrentPlayerActive())) {
                return tab;
            }
        }
        throw new Error('No open tab has the active player');
    }

    /** Every open tab settled: no call waiting, no packet missing or queued, no animation running. */
    async idle(timeout = 20_000): Promise<void> {
        const until = Date.now() + timeout;
        // Twice in a row, a frame apart: a handler may start the next step from a timer
        let settled = 0;
        let busy: (string | null)[] = [];
        while (settled < 2) {
            if (Date.now() > until) {
                throw new Error(`The tabs did not settle within ${timeout} ms; waiting for ${busy.filter(Boolean).join('; ')}`);
            }
            busy = await Promise.all(this.tabs.map((tab) => tab.busyWith()));
            settled = busy.every((b) => b === null) ? settled + 1 : 0;
            await new Promise((resolve) => setTimeout(resolve, settled ? 20 : 10));
        }
    }

    async lastPacket(playerId: number): Promise<number> {
        const reply = await fetch(`${this.baseURL}/harness/lastPacket?pid=${playerId}`);

        return (await reply.json()).packetId;
    }

    /** What `playerId`'s page load gets (`gamedatas`, `args`), the table's `stateId` and who is to move. */
    async page(playerId: number): Promise<{ stateId: number; active: number[]; gamedatas: any; args: any }> {
        const reply = await fetch(`${this.baseURL}/harness/page?pid=${playerId}`);

        return reply.json();
    }

    /** The server's `Validate`/`Payloads` failures since the table was created. */
    async serverFailures(): Promise<unknown[]> {
        const reply = await fetch(`${this.baseURL}/harness/failures`);

        const { failures } = await reply.json();

        return failures.filter((failure: { failures: string[] }) => !failure.failures.every((line) => this.tolerated?.test(line)));
    }

    private watch(page: Page, playerId: number): void {
        const tab = `player ${playerId}`;
        page.on('console', (message) => {
            if (message.type() !== 'error' || this.toleratedConsole?.test(message.text())) return;
            const where = message.location().url;
            this.problems.push(`${tab}, console: ${message.text()}${where ? ` (${where})` : ''}`);
        });
        // An action the server failed on, other than a player's mistake: BGA shows it only as a banner
        page.on('response', async (response) => {
            if (!/\/act\w+\.html/.test(response.url())) return;
            const reply = await response.json().catch(() => null);
            if (reply?.status == 1 && !ASIDE.test(response.url())) this.moves++;
            if (reply?.status == 0) this.refused++;
            if (reply?.status == 0 && reply.expected != 1) {
                this.problems.push(`${tab}, server error on ${new URL(response.url()).pathname}: ${reply.error}`);
            }
        });
        page.on('pageerror', (error) => this.problems.push(`${tab}, uncaught ${error.name}: ${error.stack || error.message || String(error)}`));
    }

    async routeLocalOnly(): Promise<void> {
        await this.context.route((url) => url.hostname !== '127.0.0.1' && url.hostname !== 'localhost', (route) => {
            this.problems.push(`request off localhost: ${route.request().url()}`);
            return route.abort();
        });
    }

    private async post(verb: string, body: unknown): Promise<any> {
        const reply = await fetch(`${this.baseURL}/harness/${verb}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
        const data = await reply.json();
        if (!reply.ok) throw new Error(`/harness/${verb}: ${data.error ?? reply.status}`);

        return data;
    }
}

const clientDir = path.join(path.dirname(fileURLToPath(import.meta.url)), '..');
const BASE_PORT = Number(process.env.BGA_CLIENT_TEST_PORT ?? 8099);

/** One server per worker, so tables of parallel workers never meet: its own port, database schema and state folder. */
export const test = base.extend<{ table: Table }, { server: string }>({
    server: [async ({}, use, workerInfo) => {
        const n = workerInfo.parallelIndex;
        // 100 apart: the next ports up are other projects'
        const port = BASE_PORT + 100 * n;
        const suffix = n === 0 ? '' : `_${n}`;
        const stateDir = path.join(clientDir, 'cache', `test${suffix}`);
        fs.mkdirSync(stateDir, { recursive: true });
        const url = `http://127.0.0.1:${port}`;
        const child = spawn('php', ['-S', `127.0.0.1:${port}`, '-d', 'pcov.enabled=0', 'server.php'], {
            cwd: clientDir,
            // php -S logs every request on stderr; check failures come back through /harness/failures
            stdio: 'ignore',
            // A process group of its own, to stop the server together with the workers it forks
            detached: true,
            env: {
                ...process.env,
                // Each open tab's event stream holds one: up to eight tabs, and their calls
                PHP_CLI_SERVER_WORKERS: '16',
                XDEBUG_MODE: 'off',
                BGA_CLIENT_TEST: '1',
                BGA_CLIENT_SCHEMA: `bga_harness_bang_client_test${suffix}`,
                BGA_CLIENT_STATE: stateDir,
                // As the PHP tests' tables: no Studio-only pauses
                BGA_CLIENT_ENV: 'prod',
            },
        });
        let gone = false;
        child.once('exit', () => { gone = true; });
        try {
            for (let i = 0; ; i++) {
                // Before the fetch: on a taken port another server would answer it
                await new Promise((resolve) => setTimeout(resolve, 200));
                if (gone) throw new Error(`php -S on port ${port} exited: is the port taken?`);
                if (await fetch(`${url}/`).then(() => true, () => false)) break;
                if (i === 150) throw new Error(`php -S on port ${port} did not come up`);
            }
            await use(url);
        } finally {
            if (!gone) process.kill(-child.pid!);
        }
    }, { scope: 'worker', timeout: 60_000 }],

    baseURL: async ({ server }, use) => {
        await use(server);
    },

    table: async ({ context, baseURL }, use) => {
        const table = new Table(context, baseURL!);
        await table.routeLocalOnly();
        await use(table);
        expect(table.problems, 'console errors, uncaught exceptions or requests off localhost').toEqual([]);
        expect(await table.serverFailures(), 'Validate, Payloads or Secrets on the server').toEqual([]);
    },
});

export { expect };
