# Tests

Everything here runs on your computer: no CI, and nothing under `tools/` is deployed to BGA.

| Part | What it is |
|---|---|
| `harness/` | A fake of BGA's framework on a real MySQL: runs the real game code, one simulated request at a time |
| `tests/` | PHPUnit tests: the harness's own (`Harness/`) and the game's (`Game/`) |
| `bga-client/` | BGA's own client on the harness: the game in a browser, without Studio, and Playwright specs |
| `phpstan/` | An extension that knows the magic methods of `Core/Globals` |
| `typecheck.mjs` | Type-checks `src/ts/` without emitting: `composer typecheck`, after one `npm install` |

```bash
brew install mysql@8.4        # once per computer
composer install              # once per project
tools/harness/start-db.sh     # once per boot: MySQL on 127.0.0.1:3307, shared by all projects
composer test                 # every test, in parallel (composer test -- --filter HarnessTest for some)
composer test-serial          # the same without ParaTest
```

Run PHPUnit through Composer, or with `XDEBUG_MODE=off` and `php -d pcov.enabled=0`: both slow a game down.
PhpStorm: the **ParaTest** run configuration.

## The harness

From `~/BGA/kw-boilerplate/tools/`, whose `CHANGELOG.md` lists its features. **Keep `harness/` free of game code.**

Synced with kw-boilerplate: 2026-12-25
Skipped from kw-boilerplate: T6, T7 (no Engine)

Added here, for a game on `states.inc.php`: `LegacyState` puts each array behind the interface of a state class.
Its `args`, `action` and `act*` are methods of Game, `nextState()` takes the name of a transition, and what an action
returns is ignored. Also here only: `eliminatePlayer()`, `argGameEnd()`, `updateGameProgression`, and an option without
a `default` takes the first value listed. `LegacyMachineTest` has every rule. Classes in `States/` work beside the arrays.

- `framework.php` has only what games have needed so far: "undefined method" is the cue to add it. A guess about
  BGA's behaviour is marked `ASSUMPTION`.
- `act($player, 'actFoo', [...])` is one BGA request: statics reset, a new `Game`, one transaction, everything rolled
  back on an exception. `zombie($player)`, `debug($player, 'debug_…')` and `arrange(fn)` are requests too.
- `loadPage($player)` is what F5 gets. `read(fn)` runs game code and rolls it back.
- `queueRand(…)` fixes the next `bga_rand()` results; `saveTable()` / `restoreTable()` go back to a position.

Each request is printed: states entered, notifications, rollback (`HARNESS_TRACE=0` for silence). `HARNESS_KEEP_DB=1`
keeps the last test's table to browse (127.0.0.1:3307, root/root). A run takes the first free schema named
`bga_harness_<game>_<n>`, so runs and projects never collide.

Not modelled: `undoSavepoint()` / `undoRestorePoint()` (this game has no undo), item managers, decks, created counters,
BGA's real timing.

## Driving the game in a test

`tests/Game/PlaysTheGame.php` is a trait; `DriverTest` shows every method. Players are seats, from 1 in turn order; cards
are types (`CARD_BANG`) or value and suit (`'QH'`).

```php
$this->newGame(5, characters: [2 => JOURDONNAIS]);    // the Sheriff in seat 1, at playCard; the others get plain characters
$this->emptyHand(1);
[$bang] = $this->give(1, CARD_BANG, CARD_BEER);       // never assume an id. A Beer more, or the turn ends by itself
[$barrel] = $this->inPlay(2, CARD_BARREL);
$this->stackDeck(['QH']);                             // the next cards drawn or flipped
$this->play(1, $bang, target: 2);
$this->react(2, $barrel);
$this->assertState('playCard', seat: 1);
```

A table answers `getBgaEnvironment()` with `prod`; set `$this->environment = 'studio'` before `newGame()` for what only Studio
does: a snapshot per action, `debug_undo`, and a finished game that stays open. `UndoTest` takes back every action it plays.

`event(CARD_HANGOVER)` makes a card the active event for the current turn too, but doesn't play what it does when revealed.
An action without a method of its own goes through `actAs($seat, 'actFoo', [...])`.

`tests/Game/PlaysWholeGames.php` adds `playToTheEnd()`: everybody rests, i.e. does the least the game lets them, until the game
is over. In the base game that is never, so there `isShooting: true` makes them play their BANG! cards too. `rest()` is one such
move. With `isFighting: true` they play every card they can and react with what they have. A new state where a player acts needs a line there. `RestingGameTest` does it for 4-7 players with every choice of events.

## Checks after every request

`tests/Game/Checks/Watch.php` hangs both on every table of `PlaysTheGame`; `ChecksTest` shows what each rule catches.

- `Validate`: the table is consistent. The cards of the box, places, roles, life points, nothing left of the eliminated, the
  Stack. A new table, global or rule of the game goes in there, a new state in its `STATES`.
- `Payloads`: every notification has a type the client knows and an argument for each `${placeholder}`, and a request sends
  less than BGA's 128 KB. A new type goes in its `GAME_TYPES`.

A test that breaks the table on purpose sets `$this->h->afterRequest = null`.

`HiddenInformationTest` also hangs `Checks/Secrets` on its games: no request and no page tells a player a card, a role or a
character they may not know. A number under a key it doesn't know fails too: add the key to `CARD_IDS` or to `OTHER_NUMBERS`.
What the rules do show (Black Jack, Law Of The West) is listed in `isShownByTheRules()`.

`RegressionTest` has one test for each bug players reported. A fix adds its own there, with the report's number.

`OfferedChoiceTest` sends each action every choice the client can make, and choices it never offered (`assertRefused()`).

`GamedatasShapeTest` compares the keys and types of `getAllDatas()` with `tests/Game/Snapshots/*.json`, because pages opened
before a deploy still read them. After a change on purpose, review the diff of:

```bash
UPDATE_SNAPSHOTS=1 composer test -- --filter GamedatasShapeTest
```

## The BGA client in a browser

For what PHPUnit cannot see: a handler that throws, a state with no buttons, an F5 that loses something. It is not
BGA's server, so timing and looks are still checked on Studio.

```bash
tools/harness/start-db.sh
cd tools/bga-client
npm install                               # once
npm run serve                             # play by hand: http://127.0.0.1:8098/, one tab per player
npm run serve -- --lan                    # for a phone on the same Wi-Fi: prints the address; a table of its own
npm test                                  # the specs in tests/ (-- --grep General for one)
BGA_CLIENT_WORKERS=1 npm test             # one spec at a time; 2 by default, each on a server and database of its own
BGA_CLIENT_SLOW=1 npm test -- --headed    # with animations, to watch
```

**It needs a capture of BGA's client files** in `cache/<release>/`. That is BGA's code: gitignored, never committed.
Take one from this game's Studio table with `npm run capture -- <table url>`, and a new one when BGA has changed its
client or a file is missing (a 404 in the server's output). A capture copied from another project's `cache/` works too:
`frameUrl` in its `capture.json` must name the game its `frame.html` names.

The game's `.js` and `.css` come from the working tree, so F5 shows a change. `var_dump()` + `die()` in an action shows
in the XHR response, as on Studio. The bar under the page reloads the CSS, opens other players' tabs and runs `debug_*`
functions.

A spec sets its table up through `tests/fixtures.ts` (`arrange()` names the characters, roles and cards) and waits
with `idle()`, never with a timeout. It also fails on console errors, uncaught exceptions, server errors, requests off
localhost, and `Validate`, `Payloads` or `Secrets` failures. It keeps `gameui.instantaneousMode` off
and counts the flights of cards in `idle()` instead. The client is loaded as BGA loads it: as an ES module when the
served tree has `modules/js/Game.js`, else as a dojo module.

`RandomGame.spec.ts` plays a whole game by clicking at random, some ten minutes of it: `RANDOM_SEED`, `RANDOM_PLAYERS`,
`RANDOM_EXPANSION` (option 111's value) and `RANDOM_DODGE_CITY=1` choose the game, `RANDOM_LOG=1` prints every click.

The ports are per project, so two games can run at once: `serve.sh` (and `server.php`'s docblock) for playing, `tests/fixtures.ts`
for the specs (parallel workers add 100 each).

## The update test

Today's code on tables made by the code production ran before the upgrade (`7c7f14f`). Run by hand; it is not part of
`composer test`. The server part is below, the browser's after it.

```bash
composer update-test                       # every table, parked first if it isn't yet
composer update-test -- '^react-'          # those whose name matches
composer update-test -- --park             # only park, about three minutes
```

**Parking**: the old commit is unpacked into `update/cache/` (gitignored). Old code plays on the harness, through
`action_bang`, until a table rests in each situation of `update/Situations.php`; its database is dumped to
`update/cache/parked/` with a side file saying what it is. A table already parked is kept: delete that folder to park
afresh. What the old code needs and the fake framework lacks is in `update/`, not in `harness/`.

**Resuming** (`update/Resume.php`), for each table: `upgradeTableDb()` twice; the columns against a table of today;
`Validate`; every player's page and a spectator's; the same state and active player; the request the old page would
send; the bot plays on (to the end of the game for one table per situation); and on a copy the active player quits. A
refusal of the old page's request is listed and does not fail. A PHP warning from today's code fails the table. A failure names the dump and the command that replays it;
`HARNESS_KEEP_DB=1` leaves the table in `bga_harness_bang_upd_<name>`.

**In the browser** (`bga-client/tests/update/`, needs a capture as the other browser tests do):

```bash
cd tools/bga-client
npx playwright test --config update.config.ts              # every parked table, parked first if it isn't
npx playwright test --config update.config.ts --grep react-
```

Each table is upgraded and opened in the new client by the player to move, one more and a spectator: the old log, the
controls of the state, the state played through by random clicks, 20 clicks more, then F5 in every tab. What the board
shows differently after F5 is printed and does not fail: a player can reload. `cache/update-shots/` gets a picture of each table, to look at. One thing is let through, as the old code
wrote it: after a reload, "stole your ${card_name}" has lost the card's name.

**A page left open over the update** (`tests/update/OpenPage.spec.ts`, the same config): tabs opened on the old code, the
table updated under them, a move made without F5. That move must bring up "Update needed!"; its button reloads the page,
and after that the game goes on. What the old tab complains of is listed, not failed.

To play that by hand: `npm run serve`, tick "on the old code" on the start page, then **Update** in the bar under the
page. **Back** returns the table as it was before the update, on the old code: reload every tab after it.

## The random-play bot

Whole games of random moves, one per seed and kind of game: 4 to 7 players × base, High Noon, A Fistful of Cards or both ×
with or without Dodge City × characters dealt or chosen. The shared part is in `bot/`, free of game code like `harness/`; it needs `~/BGA/bga-botfarm`
next to this repository. Not in `composer test`.

```bash
BOT_SEEDS=1-20 composer bot-farm         # on the farm; also `7`, `3,9`; `new:20`: seeds the farm has never played
composer bot-farm -- --only '^7p'        # some of the games; extra arguments go to `farm run`
composer bot-report                      # every game in the log, by code; what resolved under 20 times
BOT_SEEDS=1-6 composer bot-coverage      # plays here, with code coverage and a list of what never ran
BOT_SEEDS=1-6 XDEBUG_MODE=off vendor/bin/paratest -c tools/tests/phpunit.xml --functional --group bot   # here, without coverage
```

The farm (`~/BGA/bga-botfarm`) gets the working tree as it is, committed or not. Before the first run:
`farm project add .`, then compare the run's peak memory with `worker_budget_mb` and its longest game with
`job_timeout_s` in `botfarm.json`. After a change there: `farm project refresh bang`. It groups the same failure of many
games into one cluster (`farm failures bang`); `farm cluster replay <id>` plays its games again on the working tree.

The log is `bot-runs/` (gitignored): `runs.jsonl`, a line per game, and `failures/`, a file per failed game with every move
and the line that plays it again. A seed replays the same game only on the same code. Create `bot-runs/stop` to end a
coverage run early and still get its report. The `Replay:` line runs on the farm; to debug one game here, take its
variables and keep the game out of the log:
`BOT_RUNS_DIR=/tmp/bot BOT_SEEDS=7 XDEBUG_MODE=off vendor/bin/phpunit -c tools/tests/phpunit.xml --group bot --filter '7p base random, seed 7$'`.

`tests/Game/RandomPlayer.php` picks each move among those the client offers: a move it offers and the server refuses is a
bug in the game. A new state, action or way to target gets its move there (`BotCompletenessTest` fails until it has one).
`RandomPlayTest.php` says which games there are.

It isn't quite random: it takes a card that attacks more often than not, and every table is dealt two characters of its
own (`Choose character 1` and `2`), so all 120 pairs meet in 4 seeds. The log counts the cards played or flipped and the
turns under each character and event.

After every move: no exception, `Validate` and `Payloads`, something was sent or changed, the page the move was picked from
wrote nothing, somebody is to move. On one move in ten nothing is told that should be hidden (`Secrets`). A game ends within
3000 moves, and no turn takes more than 200. `BOT_QUIT` is the share of the games in which a player quits (0.05).
