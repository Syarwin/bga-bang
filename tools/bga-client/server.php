<?php
/**
 * The local BGA client, as a router for PHP's built-in server:
 *
 *     tools/bga-client/serve.sh       (stops its workers on Ctrl+C; port 8098)
 *
 * then open http://127.0.0.1:8098/. BGA's own client files come from the
 * newest capture in tools/bga-client/cache/ (capture.mjs; never committed), or
 * the release named in BGA_CLIENT_RELEASE; the game is the
 * harness's table in the `bga_harness_bang_client` schema of the test database
 * (tools/harness/start-db.sh). Nothing is fetched from BGA. See
 * tools/README.md.
 *
 * A table may run on the code production had before the upgrade (`code` in
 * table.json, unpacked by tools/update/OldTree.php): PHP, JS and CSS then come
 * from that tree, and the PHP tests' checks, written for today's, are off. The
 * bar under the page updates it, open tabs as they are, and takes it back.
 *
 * A player's actions run through the harness (`Harness::act()`). Their
 * notifications reach the acting tab in the action's own reply, and every tab
 * through a server-sent event stream (`/local/events`), which holds one of
 * the server's workers per open tab: hence the workers. Calls the game does
 * not need (wakeup, chat) are answered with an empty success and logged.
 *
 * As in the PHP tests, `Validate` and `Payloads` check every request, and
 * `Secrets` every page load and every action's notifications; a failure is
 * logged and kept in `failures.json`.
 *
 * The browser tests (tests/, `npm test`) run their own server, apart from
 * this one: `BGA_CLIENT_SCHEMA` is its database, `BGA_CLIENT_STATE` the
 * folder of its table.json, prefs.json, failures.json and rand.json, and
 * `BGA_CLIENT_TEST=1` opens the `/harness/*` calls they set tables up with,
 * and `BGA_CLIENT_ENV=prod` makes it a production table, as in the PHP tests
 * (the default is a Studio one).
 */
declare(strict_types=1);

use Bga\GameFramework\NotificationMessage;
use Bga\GameFramework\Table;
use Bga\GameFramework\UserException;
use BgaTools\Client\Arranger;
use BgaTools\Client\Capture;
use BgaTools\Client\Packets;
use BgaTools\Client\Prefs;
use BgaTools\Client\Shell;
use BgaTools\Client\Tableview;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Harness\Jsonc;
use BgaTools\Update\Dump;
use BgaTools\Update\OldHarness;
use BgaTools\Update\OldTree;
use BgaTools\Update\Park;
use BgaTools\Tests\Game\Checks\Payloads;
use BgaTools\Tests\Game\Checks\Secrets;
use BgaTools\Tests\Game\Checks\Validate;

$root     = dirname(__DIR__, 2);
// The game's client: its scripts, stylesheet, images and template
$clientDir = getenv('BGA_CLIENT_GAME_DIR') ?: $root;
$cacheDir = __DIR__ . '/cache';
$stateDir = getenv('BGA_CLIENT_STATE') ?: $cacheDir;
require_once __DIR__ . '/Capture.php';
require_once __DIR__ . '/Prefs.php';
$capture  = Capture::load($cacheDir, getenv('BGA_CLIENT_RELEASE') ?: null);
$game     = 'bang';
/** The id of the first seat, as the PHP tests' players (PlaysTheGame). */
const FIRST_PLAYER = 2001;
$path     = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

/** The commit the table runs on; null: the working copy. */
function codeOf(string $stateDir): ?string
{
    $file = "{$stateDir}/table.json";

    return is_file($file) ? (json_decode((string) file_get_contents($file), true)['code'] ?? null) : null;
}

/** @param list<int> $players */
function saveTableFile(string $stateDir, array $players, int $seed, ?string $code): void
{
    file_put_contents("{$stateDir}/table.json", json_encode(['players' => $players, 'seed' => $seed] + ($code === null ? [] : ['code' => $code])));
}

function schema(): string
{
    return getenv('BGA_CLIENT_SCHEMA') ?: 'bga_harness_bang_client';
}

function updateClasses(string $root): void
{
    foreach (['OldTree', 'OldHarness', 'Park', 'Dump'] as $class) {
        require_once "{$root}/tools/update/{$class}.php";
    }
}

/** A file from one of the allowed folders, with a type the browser accepts for ES modules. */
function serveFile(string $file): void
{
    if (!is_file($file)) {
        http_response_code(404);
        error_log('404 ' . $_SERVER['REQUEST_URI']);

        return;
    }
    $types = [
        'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json',
        'html' => 'text/html', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml',
        'gif' => 'image/gif', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg',
    ];
    header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    readfile($file);
}

/** `$rel` under `$base`, or null when it climbs out. */
function under(string $base, string $rel): ?string
{
    $file = realpath($base . '/' . $rel);

    return $file !== false && str_starts_with($file, realpath($base) . '/') ? $file : null;
}

/**
 * The harness on the table, with the PHP tests' checks after every request
 * ({@see failed()}), and the `bga_rand()` values a test queued
 * (`/harness/queueRand`): each request is its own process, so what one
 * leaves unused is kept for the next.
 */
function harness(string $root, string $stateDir): Harness
{
    // Old and new code define the same constants: a request boots one of them only
    $old = codeOf($stateDir) !== null;
    if ($old) {
        updateClasses($root);
        $tree = OldTree::unpack($root);
        OldHarness::boot($root, $tree);
    } else {
        require_once $root . '/tools/harness/bootstrap.php';
    }
    require_once __DIR__ . '/Shell.php';
    require_once __DIR__ . '/Tableview.php';
    require_once __DIR__ . '/Packets.php';
    putenv('HARNESS_TRACE=0');

    $h = new Harness(
        $old ? $tree : $root,
        $old ? 'BANG' : 'Bga\\Games\\Bang',
        getenv('BGA_CLIENT_ENV') ?: 'studio',
        schema(),
    );
    $h->keepNotifications = false;
    if (!$old) {
        $h->afterRequest  = fn(string $request) => failed($stateDir, "Validate after {$request}", Validate::failures($h));
        $h->afterPageLoad = fn(int $playerId, array $page) => failed($stateDir, "Secrets on player {$playerId}'s page", Secrets::of($h)->inPage($playerId, $page));
    }
    // Every request, the table's setup included
    $h->beforeFlush       = fn(Table $game, array $pending) => $old ? asBgaSends($game, $pending) : sends($stateDir, $game, $pending);

    // The same game whatever runs it: each request seeded from the table's seed and move number
    $table          = is_file("{$stateDir}/table.json") ? json_decode((string) file_get_contents("{$stateDir}/table.json"), true) : null;
    $h->requestSeed = isset($table['seed']) ? (int) $table['seed'] : null;

    $randFile = "{$stateDir}/rand.json";
    $queued   = is_file($randFile) ? (json_decode((string) file_get_contents($randFile), true) ?: []) : [];
    if ($queued !== []) {
        $h->queueRand(...$queued);
        register_shutdown_function(fn() => file_put_contents($randFile, json_encode($h->unusedRand())));
    }

    return $h;
}

/** A check's failures: logged, and added to `failures.json`, which the browser tests read. */
function failed(string $stateDir, string $when, array $failures): void
{
    if ($failures === []) {
        return;
    }
    error_log("CHECK {$when}: " . json_encode($failures));
    $file = "{$stateDir}/failures.json";
    $all  = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $all[] = ['when' => $when, 'failures' => $failures];
    file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT));
}

/**
 * What the game sent, checked and then turned into what BGA's framework sends.
 *
 * @param list<array{player: ?int, type: string, log: string, args: array}> $pending
 * @return list<array{player: ?int, type: string, log: string, args: array}>
 */
function sends(string $stateDir, Table $game, array $pending): array
{
    failed($stateDir, 'Payloads of ' . $_SERVER['REQUEST_URI'], Payloads::failures($pending));

    return asBgaSends($game, $pending);
}

/**
 * The harness's notifications as BGA's framework sends them (its client code,
 * `ntf_gameStateChange` and friends, in a capture's ly_studio.js):
 * - a state's private args never go out in the public `gameStateChange`:
 *   each player's go just before it, in a private `gameStateChangePrivateArg`
 *   whose args are that player's alone (`_private['active']` goes to the
 *   active players);
 * - a notification sent to all with private parts (`_private` keyed by
 *   player) goes to each of those players privately, its log their own and
 *   `_private` their part; the public copy lists them in
 *   `_notified_privately` (the client's centrifuge packet handler). One with
 *   `_merge_private` stays public, {@see Packets::mergePrivate()} slices it;
 * - a multiactive state's `gameStateChange` names its active players
 *   (`multiactive`): the client's `isPlayerActive()` reads them there, and the
 *   game's onEnteringState() skips a player it thinks inactive;
 * - `gameStateMultipleActiveUpdate`'s args are the list of active players,
 *   and one goes out after every move of a multiactive state;
 * - 99, BGA's own end of the game, gets the `gameStateChange` every client
 *   gets, which the harness does not send.
 *
 * @param list<array{player: ?int, type: string, log: string, args: array}> $pending
 * @return list<array{player: ?int, type: string, log: string, args: array}>
 */
function asBgaSends(Table $game, array $pending): array
{
    $out    = [];
    // Who is active once the request is done: the state's action has run by then
    $active = array_values(array_map('strval', $game->gamestate->getActivePlayerList()));
    foreach ($pending as $n) {
        if ($n['type'] === 'gameStateChange' && ($n['args']['type'] ?? '') === 'multipleactiveplayer') {
            $n['args']['multiactive'] = $active;
        }
        if ($n['player'] === null && $n['type'] !== 'gameStateChange' && is_array($n['args']['_private'] ?? null)
            && empty($n['args']['_merge_private'])) {
            // notify->all() with private parts: each named player gets the notification
            // privately, with its own log and the public args plus `_private`; the public
            // copy names them in `_notified_privately`, and their client skips it
            $private = $n['args']['_private'];
            unset($n['args']['_private']);
            foreach ($private as $pid => $message) {
                $message = $message instanceof NotificationMessage ? ['message' => $message->message, 'args' => $message->args] : (array) $message;
                $out[] = [
                    'player' => (int) $pid,
                    'type'   => $n['type'],
                    'log'    => (string) ($message['message'] ?? $n['log']),
                    'args'   => $n['args'] + ['_private' => $message['args'] ?? []],
                ];
            }
            $n['args']['_notified_privately'] = array_map('intval', array_keys($private));
        }
        if ($n['type'] === 'gameStateMultipleActiveUpdate' && isset($n['args']['active'])) {
            $n['args'] = array_values($n['args']['active']);
        }
        if ($n['type'] === 'gameStateChange' && isset($n['args']['args']['_private'])) {
            $private = $n['args']['args']['_private'];
            unset($n['args']['args']['_private']);
            // Who is active in that state: a request can go through several
            $active = match ($n['args']['type'] ?? '') {
                'activeplayer'         => [(int) $n['args']['active_player']],
                'multipleactiveplayer' => array_map('intval', $game->gamestate->getActivePlayerList()),
                default                => [],
            };
            foreach (array_map('intval', array_keys($game->loadPlayersBasicInfos())) as $pid) {
                $own = $private[$pid] ?? (in_array($pid, $active, true) ? $private['active'] ?? null : null);
                if ($own !== null) {
                    $out[] = ['player' => $pid, 'type' => 'gameStateChangePrivateArg', 'log' => '', 'args' => $own];
                }
            }
        }
        $out[] = $n;
    }
    // BGA's framework tells every client who is active after each move of a multiactive state;
    // the harness only when the active set changed, which a state entered with everyone
    // already active never does
    if ($game->gamestate->isMultiactiveState()) {
        $out[] = ['player' => null, 'type' => 'gameStateMultipleActiveUpdate', 'log' => '', 'args' => array_values(array_map('strval', $game->gamestate->getActivePlayerList()))];
    }
    if ($game->gamestate->getCurrentMainStateId() === 99
        && !in_array(99, array_map(fn(array $n) => $n['type'] === 'gameStateChange' ? (int) $n['args']['id'] : 0, $out), true)) {
        $out[] = ['player' => null, 'type' => 'gameStateChange', 'log' => '', 'args' => ['id' => 99, 'name' => 'gameEnd', 'type' => 'manager', 'args' => [], 'active_player' => '']];
    }

    return $out;
}

function json(array $data): void
{
    header('Content-Type: application/json');
    echo json_encode($data);
}

// ── Static files ────────────────────────────────────────────────────────────

if (preg_match('#^/bga/([^/]+)/(.+)$#', $path, $m)) {
    if (preg_match("#^js/modules/nls/\\w+/lang_{$game}\\.js$#", $m[2]) === 1 && under("{$capture->dir}/theme", $m[2]) === null) {
        // A capture borrowed from another game has no translations of this one: the client then shows the English texts
        header('Content-Type: text/javascript');
        echo 'define({});';

        return;
    }
    $file = under("{$capture->dir}/theme", $m[2]);
    // A capture holds the font weights its table had shown: another one falls back to Regular
    $file ??= preg_match('#^(css/font/roboto/Roboto-)\w+(\.\w+)$#', $m[2], $font) === 1 ? under("{$capture->dir}/theme", "{$font[1]}Regular{$font[2]}") : null;
    serveFile($m[1] === $capture->release ? ($file ?? '') : '');

    return;
}
if (str_starts_with($path, '/game-libs/')) {
    // importEsmLib()'s libraries, at the version the game asks for
    serveFile(under("{$capture->dir}/game-libs", substr($path, strlen('/game-libs/'))) ?? '');

    return;
}
if ($path === '/blank' || $path === '/web/scripterror') {
    // BGA's main-site frame and its script error reports: nothing the game needs
    http_response_code(200);

    return;
}
if (str_starts_with($path, '/gamemedia/')) {
    // The game's box art on the loading screen
    // A capture borrowed from another game has none of this one's: a blank pixel, not a 404
    $file = under("{$capture->dir}/gamemedia", substr($path, strlen('/gamemedia/')));
    if ($file === null) {
        header('Content-Type: image/gif');
        echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

        return;
    }
    serveFile($file);

    return;
}
if (preg_match('#^/data/avatar/.*?(\d+)\.jpg$#', $path, $m)) {
    // Every player has BGA's default avatar
    serveFile("{$capture->dir}/avatar/default_{$m[1]}.jpg");

    return;
}
if ($path === '/local/shim.js') {
    serveFile(__DIR__ . '/shim.js');

    return;
}
if (preg_match('#^/game/+(.+)$#', $path, $m)) {
    // A dojo client's module (an old tree's bang.js) loads by its own name, beside the stylesheet
    $allowed = preg_match('#^(modules/|img/|' . $game . '\.(css|js)$)#', $m[1]) === 1;
    if ($allowed && codeOf($stateDir) !== null) {
        updateClasses($root);
        // The old tree is unpacked without its images: today's serve, and git for one deleted since
        if (!str_starts_with($m[1], 'img/')) {
            serveFile(under(OldTree::unpack($root), $m[1]) ?? '');
        } elseif (under($root, $m[1]) === null) {
            header('Content-Type: image/' . (str_ends_with($m[1], '.png') ? 'png' : 'jpeg'));
            passthru('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg(OldTree::COMMIT . ":{$m[1]}"));
        } else {
            serveFile(under($root, $m[1]));
        }

        return;
    }
    serveFile($allowed ? (under($clientDir, $m[1]) ?? '') : '');

    return;
}

// ── Pages ───────────────────────────────────────────────────────────────────

if ($path === '/' || $path === '/index.html') {
    header('Content-Type: text/html');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>BGA client (local)</title><h1>Local BGA client</h1>'
        . '<form action="/new"><label>Players <select name="players">'
        . implode('', array_map(fn(int $n) => "<option>{$n}</option>", playerCounts($root)))
        . '</select></label> <label><input type="checkbox" name="code" value="old"> on the old code</label> <button>New table</button></form>'
        . '<p>Options at another value than their default: <code>/new?players=2&amp;options[100]=2</code></p>';
    if (is_file("{$stateDir}/table.json")) {
        foreach (json_decode(file_get_contents("{$stateDir}/table.json"), true)['players'] as $pid) {
            echo "<p><a href=\"/tableview?as={$pid}\">Open as {$pid}</a></p>";
        }
    }

    return;
}

/** @return list<int> what gameinfos.jsonc allows */
function playerCounts(string $root): array
{
    require_once $root . '/tools/harness/Jsonc.php';

    return array_map('intval', Jsonc::game($root, 'gameinfos')['players']);
}

/** The ids of a table of `$count` players, or of the fewest the game allows. @return list<int> */
function playerIds(string $root, int $count): array
{
    $counts = playerCounts($root);

    return range(FIRST_PLAYER, FIRST_PLAYER - 1 + (in_array($count, $counts, true) ? $count : min($counts)));
}

/**
 * Gives every player of a table the same preferences.
 *
 * @param list<int> $players
 * @param array<int|string, int|string> $values preference id => value
 */
function savePrefs(string $stateDir, array $players, array $values): void
{
    $prefs = new Prefs("{$stateDir}/prefs.json");
    foreach ($players as $pid) {
        foreach ($values as $id => $value) {
            $prefs->set($pid, ctype_digit((string) $id) ? (int) $id : (string) $id, (int) $value);
        }
    }
}

/** Deletes what the previous table left. */
function forgetTable(string $stateDir): void
{
    @unlink("{$stateDir}/failures.json");
    @unlink("{$stateDir}/rand.json");
    @unlink("{$stateDir}/before-update.sql");
}

/**
 * A new table of `$count` players, who keep their saved preferences. Its check failures and
 * queued rand values start empty.
 *
 * @param array<int|string, int|string> $options option id => value, over the defaults
 * @return list<int> the players, in table order
 */
function newTable(string $root, string $stateDir, int $count, array $options, int $seed, ?string $code = null): array
{
    forgetTable($stateDir);
    saveTableFile($stateDir, [], $seed, $code);
    $h       = harness($root, $stateDir);
    $players = playerIds($root, $count);
    $h->cacheSetups     = false;
    $h->requestSeed     = null;
    $h->userPreferences = (new Prefs("{$stateDir}/prefs.json"))->gamePrefs($players);
    $h->createTable($players, array_map('intval', $options), $seed);
    saveTableFile($stateDir, $players, $seed, $code);

    return $players;
}

if ($path === '/new') {
    try {
        $code = null;
        if (isset($_GET['code'])) {
            updateClasses($root);
            $code = OldTree::COMMIT;
        }
        $players = newTable($root, $stateDir, (int) ($_GET['players'] ?? 0), (array) ($_GET['options'] ?? []), random_int(1, PHP_INT_MAX), $code);
    } catch (UserException $e) {
        // A table BGA's lobby would refuse (gameoptions.jsonc `startcondition`)
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><p>' . htmlspecialchars($e->getMessage()) . '</p><p><a href="/">Back</a></p>';

        return;
    }
    header('Location: /tableview?as=' . $players[0]);

    return;
}

// ── Update and back: a deploy under open tabs ───────────────────────────────

if ($path === '/local/update' || $path === '/local/back') {
    $table  = json_decode((string) file_get_contents("{$stateDir}/table.json"), true);
    $backup = "{$stateDir}/before-update.sql";
    try {
        require_once $root . '/tools/harness/bootstrap.php';
        updateClasses($root);
        if ($path === '/local/back') {
            Dump::load($backup, schema());
            saveTableFile($stateDir, $table['players'], $table['seed'], OldTree::COMMIT);
            unlink($backup);
        } elseif (($table['code'] ?? null) !== null) {
            Db::query('USE `' . schema() . '`');
            Dump::save($backup);
            saveTableFile($stateDir, $table['players'], $table['seed'], null);
            $h = harness($root, $stateDir);
            $h->attachTable();
            // BGA sends nothing for an upgrade
            $h->beforeFlush = null;
            $h->arrange(fn(Table $game) => $game->upgradeTableDb(OldTree::VERSION));
        }
        json(['ok' => true]);
    } catch (\Throwable $e) {
        http_response_code(500);
        json(['error' => $e::class . ': ' . $e->getMessage()]);
    }

    return;
}

// ── Test set-ups: the browser tests' way into the harness (tests/fixtures.ts) ─

if (str_starts_with($path, '/harness/')) {
    if (getenv('BGA_CLIENT_TEST') !== '1') {
        http_response_code(404);

        return;
    }
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    try {
        switch (substr($path, strlen('/harness/'))) {
            case 'new':
                // Preferences first: the game reads some at setup
                savePrefs($stateDir, playerIds($root, (int) ($body['players'] ?? 0)), (array) ($body['prefs'] ?? []));
                json(['players' => newTable($root, $stateDir, (int) ($body['players'] ?? 0), (array) ($body['options'] ?? []), (int) ($body['seed'] ?? 1))]);
                break;
            case 'arrange':
                // A table with chosen characters, roles and cards, as the PHP tests arrange one (Arranger.php)
                forgetTable($stateDir);
                $seed = (int) ($body['seed'] ?? 1);
                file_put_contents("{$stateDir}/table.json", json_encode(['players' => [], 'seed' => $seed]));
                $h = harness($root, $stateDir);
                require_once __DIR__ . '/Arranger.php';
                $players = playerIds($root, (int) ($body['players'] ?? 0));
                savePrefs($stateDir, $players, (array) ($body['prefs'] ?? []));
                $h->cacheSetups     = false;
                $h->userPreferences = (new Prefs("{$stateDir}/prefs.json"))->gamePrefs($players);
                $made = (new Arranger($h))->arrange($body);
                file_put_contents("{$stateDir}/table.json", json_encode(['players' => $made['players'], 'seed' => $seed]));
                json($made);
                break;
            case 'parked':
                // A table the update test parked with the old code, upgraded as a deploy would
                // `old`: left on the old code, for /local/update
                updateClasses($root);
                $code = empty($body['old']) ? null : OldTree::COMMIT;
                $name = basename((string) ($body['name'] ?? ''));
                $side = Park::side($name);
                forgetTable($stateDir);
                @unlink("{$stateDir}/prefs.json");
                saveTableFile($stateDir, $side['players'], $side['seed'], $code);
                $h = harness($root, $stateDir);
                Dump::load(Park::dump($name), schema());
                $h->attachTable();
                if ($code === null) {
                    // BGA sends nothing for an upgrade
                    $h->beforeFlush = null;
                    $h->arrange(fn(Table $game) => $game->upgradeTableDb(OldTree::VERSION));
                }
                json($side);
                break;
            case 'debug':
                // A Studio debug function, as the PHP tests' `$h->debug()` runs it
                $h = harness($root, $stateDir);
                $h->attachTable();
                $h->debug((int) $body['pid'], (string) $body['function'], array_map('strval', $body['args'] ?? []));
                json(['ok' => true]);
                break;
            case 'queueRand':
                $file = "{$stateDir}/rand.json";
                $queued = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
                file_put_contents($file, json_encode([...$queued, ...array_map('intval', $body['values'] ?? [])]));
                json(['ok' => true]);
                break;
            case 'lastPacket':
                // What a tab of `pid` has once every packet has reached it
                $h = harness($root, $stateDir);
                $h->attachTable();
                json(['packetId' => (new Packets($capture->tableId))->lastFor((int) ($_GET['pid'] ?? 0))]);
                break;
            case 'page':
                // What a page load gets, and the state the table is in: for a test's checks
                $h = harness($root, $stateDir);
                $h->attachTable();
                $pid = (int) ($_GET['pid'] ?? 0);
                // At 99, BGA's own end of the game, there is no state to build a page's args from
                $active = $h->read(fn(Table $game) => array_map('intval', $game->gamestate->getActivePlayerList()));
                json(['stateId' => $h->stateId(), 'active' => $active] + ($h->stateId() === 99
                    ? ['gamedatas' => json_decode(json_encode($h->read(fn(Table $game) => (new \ReflectionMethod($game, 'getAllDatas'))->invoke($game, $pid), $pid)), true), 'args' => null]
                    : $h->loadPage($pid)));
                break;
            case 'failures':
                json(['failures' => is_file("{$stateDir}/failures.json") ? json_decode((string) file_get_contents("{$stateDir}/failures.json"), true) : []]);
                break;
            default:
                http_response_code(404);
        }
    } catch (\Throwable $e) {
        http_response_code(500);
        json(['error' => $e::class . ': ' . $e->getMessage()]);
    }

    return;
}

if ($path === '/tableview' || $path === '/table') {
    $h = harness($root, $stateDir);
    $h->attachTable();
    $playerId = (int) ($_GET[$path === '/table' ? 'pid' : 'as'] ?? json_decode((string) file_get_contents("{$stateDir}/table.json"), true)['players'][0]);
    // As Studio: the game frame, opened on its own, goes to the page that frames it
    if ($path === '/table' && ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document') {
        header("Location: /tableview?as={$playerId}");

        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    $shell = new Shell($h, $capture, $game, codeOf($stateDir) === null ? $clientDir : $h->gameDir, new Prefs("{$stateDir}/prefs.json"));
    echo $path === '/table'
        ? $shell->page($playerId)
        : (new Tableview($h, $shell, $game, $capture))->page($playerId, codeOf($stateDir) !== null, is_file("{$stateDir}/before-update.sql"));

    return;
}

// ── Actions and notifications ───────────────────────────────────────────────

/** The player a call is made as: BGA's client adds `testuser` to every call on Studio. */
function caller(): int
{
    return (int) ($_GET['testuser'] ?? $_POST['testuser'] ?? throw new \RuntimeException('No testuser in the call'));
}

/**
 * The acting client unlocks its interface once it has played the notification with its lock. BGA puts it on the last
 * one only: a public one if there is any, as those are dispatched after the private ones.
 */
function lockingLast(array $pending, int $playerId, string $lock): array
{
    $seen = array_filter($pending, fn(array $n) => $n['player'] === null) ?: array_filter($pending, fn(array $n) => $n['player'] === $playerId);
    if ($seen !== []) {
        $pending[array_key_last($seen)]['lock_uuid'] = $lock;
    }

    return $pending;
}

if (preg_match("#^/{$game}/{$game}/((?:act|debug_)\\w+)\\.html$#", $path, $m)) {
    $h        = harness($root, $stateDir);
    $playerId = caller();
    $lock     = (string) ($_GET['lock'] ?? '');
    // What BGA's client adds to every call; the rest are the action's own
    $args     = array_diff_key($_GET + $_POST, array_flip(['lock', 'table', 'noerrortracking', 'testuser', 'dojo_preventCache']));
    $packets  = new Packets($capture->tableId);

    $h->attachTable();
    $before         = $packets->last();
    // What the game sent, before it turns into what BGA sends: what Secrets reads
    $sent           = [];
    $h->beforeFlush = function (Table $game, array $pending) use ($stateDir, $playerId, $lock, &$sent): array {
        array_push($sent, ...$pending);
        $pending = sends($stateDir, $game, $pending);

        return $lock === '' ? $pending : lockingLast($pending, $playerId, $lock);
    };
    try {
        $old     = codeOf($stateDir) !== null;
        $secrets = $old ? null : Secrets::of($h);
        if (str_starts_with($m[1], 'debug_')) {
            // The Debug button sends arguments by name; the harness takes them in order
            $ordered = [];
            foreach ((new \ReflectionMethod("{$h->gameNamespace}\\Game", $m[1]))->getParameters() as $param) {
                if (!isset($args[$param->getName()])) {
                    break;
                }
                $ordered[] = $args[$param->getName()];
            }
            $h->debug($playerId, $m[1], $ordered);
        } elseif ($old) {
            // Through `action_bang`, as the old client calls it
            $h->beforeFlush = fn(Table $game, array $pending) => $lock === '' ? asBgaSends($game, $pending) : lockingLast(asBgaSends($game, $pending), $playerId, $lock);
            OldHarness::act($h, $playerId, $m[1], $args);
        } else {
            $h->act($playerId, $m[1], $args);
        }
        if (!$old) {
            $after = Secrets::of($h);
            failed($stateDir, "Secrets after {$m[1]}", Secrets::inNotifications($sent, $secrets, $after));
            // A spectator's page too: the acting tab can't show what its args tell the others
            $h->loadPage(Secrets::SPECTATOR);
        }
    } catch (\Throwable $e) {
        // As BGA answers: a UserException is the player's mistake, anything else is "Unexpected error"
        error_log("ERROR {$m[1]} by {$playerId}: " . $e::class . ': ' . $e->getMessage());
        json(['status' => 0, 'error' => $e->getMessage(), 'expected' => $e instanceof UserException || $e instanceof \BgaUserException ? 1 : 0, 'code' => $e->getCode() ?: 100]);

        return;
    }
    json(['status' => 1, 'data' => null, 'local_packets' => $packets->after($playerId, $before)]);

    return;
}

if (str_ends_with($path, '/notificationHistory.html')) {
    // On a page load: the log so far (`history` 1, written to the log only); later, packets the client missed
    $h = harness($root, $stateDir);
    $h->attachTable();
    $from = max(1, (int) ($_GET['from'] ?? 1));
    json(['status' => 1, 'data' => ['valid' => 1, 'data' => (new Packets($capture->tableId))->after(
        caller(),
        $from - 1,
        ($_GET['history'] ?? '0') === '1' ? 'history' : 'sequence',
    )]]);

    return;
}

if ($path === '/local/events') {
    // Server-sent events: every packet for `pid` after `after` (or after the
    // last one sent, when the browser reconnects), for 1 s; then the browser
    // reconnects by itself. Short, because a `php -S` worker may have accepted
    // another request before this one, which then waits for the stream to end.
    $h = harness($root, $stateDir);
    $h->attachTable();
    $playerId = (int) $_GET['pid'];
    $after    = (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? $_GET['after'] ?? 0);
    $packets  = new Packets($capture->tableId);
    // php -S buffers 4 KB of output by default: a packet would wait for the next ones
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-store');
    echo "retry: 100\n\n";
    flush();
    $until = microtime(true) + 1;
    while (microtime(true) < $until && !connection_aborted()) {
        foreach ($packets->after($playerId, $after) as $packet) {
            $after = max($after, $packet['packet_id']); // a move's private packets come first, its public one may be older
            echo "id: {$after}\ndata: " . json_encode($packet, JSON_UNESCAPED_SLASHES) . "\n\n";
        }
        echo ":\n\n"; // a closed tab shows only on a write
        flush();
        usleep(50_000);
    }

    return;
}

// ── Preferences ─────────────────────────────────────────────────────────────

if ($path === '/table/table/changePreference.html' || $path === '/table/table/changeGlobalPreference.html') {
    // Kept per player across page loads and tables, as BGA keeps a user's (tools/bga-client/Prefs.php)
    harness($root, $stateDir);
    $id    = (string) ($_GET['id'] ?? $_POST['id'] ?? '');
    $id    = ctype_digit($id) ? (int) $id : $id;
    $value = (int) ($_GET['value'] ?? $_POST['value'] ?? 0);
    (new Prefs("{$stateDir}/prefs.json"))->set(caller(), $id, $value);
    $reload = is_int($id) && Prefs::needsReload($root, $id);
    json(['status' => 1, 'data' => ['status' => $reload ? 'reload' : 'ok', 'pref_id' => $id, 'value' => $value]]);

    return;
}
if ($path === "/{$game}/{$game}/onGameUserPreferenceChanged.html") {
    // The game's own hook: not implemented here
    json(['status' => 1, 'data' => null]);

    return;
}

// ── Everything else the page calls: answered empty, and logged ─────────────
if ($path === '/table/table/chatHistory.html') {
    json(['status' => 1, 'data' => ['type' => $_GET['type'] ?? 'table', 'id' => $_GET['id'] ?? '', 'status' => 'ok', 'history' => []]]);

    return;
}

error_log('STUB ' . $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI']);
if (str_ends_with($path, '.html')) {
    json(['status' => 1, 'data' => []]);

    return;
}
http_response_code(404);
