/*
 * Captures BGA's own client from a live Studio table into
 * tools/bga-client/cache/<release>/, which the local server (server.php) then
 * serves. BGA's code, not ours: the cache is gitignored and never committed.
 *
 *     cd tools/bga-client && npm install   (once)
 *     npm run capture [-- <table url>]
 *
 * Opens Chrome with its own profile (tools/bga-client/.profile, gitignored):
 * sign in to Studio there on the first run, and later runs stay signed in.
 * Open any table of this game, let it load, then press Enter here.
 *
 * What a capture holds (cache/<release>/):
 *   frame.html     the game frame exactly as BGA served it: the template the
 *                  local page is built from (Shell.php)
 *   theme/         every /data/themereleases/<release>/ file the frame loaded
 *   game-libs/     the importEsmLib() libraries (bga-cards, bga-animations, ...)
 *   gamemedia/     the box art on the loading screen
 *   avatar/        BGA's default avatars
 *   capture.json   the stamp: release, table id, game version, date, and the
 *                  source URL of every file
 *
 * Files the page loads only later (sounds, avatars, anything the previous
 * capture had) are fetched as well, so a capture does not depend on what
 * happened to load before Enter. Anything still missing shows as a "404" in
 * the local server's output.
 */
import { chromium } from '@playwright/test';
import fs from 'node:fs/promises';
import path from 'node:path';
import readline from 'node:readline/promises';
import { fileURLToPath } from 'node:url';

const GAME = 'bang';
const STUDIO = 'https://studio.boardgamearena.com/';
const here = path.dirname(fileURLToPath(import.meta.url));
const cacheDir = path.join(here, 'cache');
const profileDir = path.join(here, '.profile');

/** Loaded only when needed, so they may not show up during the capture. Paths under theme/ follow the release. */
const ALWAYS = [
    'avatar/default_32.jpg',
    'avatar/default_184.jpg',
    ...['chatmessage', 'move', 'yourturn'].flatMap(s => [`theme/sound/${s}.mp3`, `theme/sound/${s}.ogg`]),
    // The sprite of the burger menu's icons, loaded when the menu first opens
    'theme/img/common/icons64.png',
    // The status bar's "replay the last move" icon, loaded once a table has a move to replay
    'theme/img/mainsite/archive_history.png',
    // A tooltip's arrow, loaded when the first tooltip opens
    ...['Left', 'Right', 'Up', 'Down'].map(side => `theme/js/dojoroot/dijit/themes/tundra/images/tooltipConnector${side}.png`),
    // The tundra theme's menu background, under some tooltips
    'theme/js/dojoroot/dijit/themes/tundra/images/popupMenuBg.gif',
];

/** Where a BGA URL goes in a capture, or null when it is not part of one. */
function relPath(url) {
    const u = new URL(url);
    if (!/(^|\.)boardgamearena\.(com|net)$/.test(u.hostname)) {
        return null;
    }
    const p = decodeURIComponent(u.pathname);
    let m;
    if ((m = p.match(/^\/data\/themereleases\/(\d{6}-\d{4})\/(.+)$/))) {
        // ".../current/games/<game>/" is the game's own code: served from the repository
        return { release: m[1], rel: `theme/${m[2]}` };
    }
    if ((m = p.match(/^\/data\/(game-libs|gamemedia)\/(.+)$/))) {
        return { rel: `${m[1]}/${m[2]}` };
    }
    if ((m = p.match(/^\/data\/avatar\/(default_\d+\.jpg)$/))) {
        return { rel: `avatar/${m[1]}` };
    }

    return null;
}

/** The newest capture.json in the cache, or null. */
async function previousStamp() {
    const dirs = (await fs.readdir(cacheDir).catch(() => [])).filter(d => /^\d{6}-\d{4}$/.test(d)).sort().reverse();
    for (const dir of dirs) {
        try {
            return JSON.parse(await fs.readFile(path.join(cacheDir, dir, 'capture.json'), 'utf8'));
        } catch {
            // a folder without a stamp: not a finished capture
        }
    }

    return null;
}

async function main() {
    const context = await chromium.launchPersistentContext(profileDir, {
        channel: 'chrome',
        headless: false,
        viewport: null,
    });

    // What each frame loaded since its last navigation: Frame → Map(url → rel)
    const loaded = new Map();
    /** The last game frame seen: { frame, url, html } */
    let game = null;

    context.on('request', req => {
        let frame;
        try {
            frame = req.frame();
        } catch {
            return; // a service worker's request
        }
        if (req.isNavigationRequest()) {
            loaded.set(frame, new Map());

            return;
        }
        const target = relPath(req.url());
        if (target) {
            (loaded.get(frame) ?? loaded.set(frame, new Map()).get(frame)).set(req.url(), target);
        }
    });
    context.on('response', async res => {
        const req = res.request();
        if (!req.isNavigationRequest() || req.resourceType() !== 'document' || !res.ok()) {
            return;
        }
        const html = await res.text().catch(() => '');
        if (html.includes('gameui.completesetup(') && html.includes(`/games/${GAME}/`)) {
            game = { frame: req.frame(), url: res.url(), html };
            console.log(`Game frame loaded: ${res.url()}`);
        }
    });

    const page = context.pages()[0] ?? await context.newPage();
    await page.goto(process.argv[2] ?? STUDIO);

    const rl = readline.createInterface({ input: process.stdin, output: process.stdout });
    console.log('\nIn the Chrome window: sign in to Studio if asked, open a ' + GAME + ' table and let it load.');
    await rl.question('Then press Enter here to save the capture… ');
    rl.close();

    try {
        if (!game) {
            throw new Error(`No ${GAME} table loaded in that window: nothing captured`);
        }
        await save(context, game, loaded.get(game.frame) ?? new Map());
    } finally {
        await context.close();
    }
}

async function save(context, game, loaded) {
    const themeUrl = game.html.match(/g_themeurl\s*=\s*'([^']+)'/)?.[1];
    const release = themeUrl?.match(/\/themereleases\/(\d{6}-\d{4})\/$/)?.[1];
    if (!release) {
        throw new Error('No g_themeurl in the game frame: BGA changed its bootstrap');
    }
    const tableId = Number(new URL(game.url).searchParams.get('table'));
    const gameVersion = game.html.match(new RegExp(`/games/${GAME}/([^/]+)/`))?.[1] ?? null;
    const avatarBase = new URL('../../data/avatar/', themeUrl).href;

    // rel → source URL: what the frame loaded, then what it would load later
    const files = new Map();
    for (const [url, target] of loaded) {
        if (!target.release || target.release === release) {
            files.set(target.rel, url);
        }
    }
    const later = new Map(ALWAYS.map(rel => [rel, null]));
    for (const [rel, url] of Object.entries((await previousStamp())?.files ?? {})) {
        later.set(rel, url);
    }
    for (const [rel, url] of later) {
        if (files.has(rel)) {
            continue;
        }
        if (rel.startsWith('theme/')) {
            files.set(rel, themeUrl + rel.slice('theme/'.length));
        } else if (rel.startsWith('avatar/')) {
            files.set(rel, avatarBase + rel.slice('avatar/'.length));
        } else if (url) {
            files.set(rel, url);
        }
    }

    // Into a scratch folder first, so a failed capture never leaves half a release behind
    const out = path.join(cacheDir, release);
    const tmp = `${out}.partial`;
    await fs.rm(tmp, { recursive: true, force: true });
    await fs.mkdir(tmp, { recursive: true });

    const saved = {};
    const missing = [];
    let bytes = 0;
    const queue = [...files];
    await Promise.all(Array.from({ length: 8 }, async () => {
        for (let next; (next = queue.shift());) {
            const [rel, url] = next;
            const res = await context.request.get(url, { failOnStatusCode: false });
            if (!res.ok()) {
                missing.push(`${res.status()} ${url}`);
                continue;
            }
            const body = await res.body();
            const file = path.join(tmp, rel);
            await fs.mkdir(path.dirname(file), { recursive: true });
            await fs.writeFile(file, body);
            saved[rel] = url;
            bytes += body.length;
        }
    }));

    await fs.writeFile(path.join(tmp, 'frame.html'), game.html);
    const stamp = {
        release,
        tableId,
        gameVersion,
        capturedAt: new Date().toISOString(),
        frameUrl: game.url,
        files: Object.fromEntries(Object.entries(saved).sort(([a], [b]) => a.localeCompare(b))),
    };
    await fs.writeFile(path.join(tmp, 'capture.json'), JSON.stringify(stamp, null, 4) + '\n');
    await fs.rm(out, { recursive: true, force: true });
    await fs.rename(tmp, out);

    console.log(`\nSaved release ${release} (table ${tableId}): ${Object.keys(saved).length} files, ${(bytes / 1048576).toFixed(1)} MB`);
    console.log(`  ${path.relative(process.cwd(), out)}/`);
    if (missing.length) {
        console.log(`Not fetched (${missing.length}):\n  ${missing.join('\n  ')}`);
    }
    console.log('The local server uses the newest release in cache/; older ones can be deleted by hand.');
}

main().catch(e => {
    console.error(e.message);
    process.exit(1);
});
