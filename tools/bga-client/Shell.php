<?php
declare(strict_types=1);

namespace BgaTools\Client;

use Bga\GameFramework\StateType;
use Bga\GameFramework\Table;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Harness\Jsonc;

/**
 * The game page, built from the frame BGA serves a live Studio table
 * (`frame.html` of a capture, see capture.mjs; never committed) with the
 * harness's table in it instead of Studio's:
 * - BGA's files load from the local cache, the game's from the repository;
 * - the captured table's template goes from the play area, and the game's own (bang_bang.tpl) takes its place if
 *   its tree has one, as BGA's server puts it there;
 * - analytics and the cookie banner go;
 * - the frame runs inside {@see Tableview}, as inside Studio's `/tableview`;
 * - `gameui.completesetup()` gets the harness's gamedatas for `$playerId`,
 *   plus the keys BGA's framework adds to `getAllDatas()` itself;
 * - the preferences are `$playerId`'s own ({@see Prefs}), not the capturing
 *   Studio user's;
 * - BGA's "Go to next table" button, which leads to the Studio lobby, is hidden;
 * - the frame draws its own top bar (logo to the start page, preferences menu), see {@see useFrameTopbar()}.
 *
 * See tools/README.md, "The BGA client in a browser".
 */
final class Shell
{
    /** BGA's own preferences (`generic` in `gameui.prefs`). Not a range: games use ids above 200 too. */
    private const GENERIC_PREFS = [200];

    /** The table's last packet when the page was built: live packets start after it. */
    private int $lastPacketId = 0;

    public function __construct(
        private readonly Harness $h,
        private readonly Capture $capture,
        private readonly string $gameName,
        /** Where the client's files are: its template, images and fonts */
        private readonly string $clientDir,
        private readonly Prefs $prefs,
    ) {}

    public function page(int $playerId): string
    {
        $html = file_get_contents("{$this->capture->dir}/frame.html");
        $html = $this->rewriteUrls($html);
        // A capture of another game's table works too: its name becomes ours
        $html = str_replace($this->capture->game, $this->gameName, $html);
        $html = $this->chooseClientKind($html);
        $html = $this->dropScripts($html);
        $html = $this->insertTemplate($html);
        $html = $this->neutralizeConfig($html);
        $html = $this->ownInterfaceWidth($html);
        $html = $this->replaceSetup($html, $playerId);
        $html = $this->hideMainSiteButtons($html);
        $html = $this->useFrameTopbar($html);

        return str_replace('</head>', $this->fontFaces() . '</head>', $html);
    }

    /**
     * BGA's "Go to next table" button (turn-based tables, `#gotonexttable_wrap`) links to the
     * Studio lobby: no use here. Hidden, not removed: BGA's setup attaches a tooltip and a click
     * handler to it, and its status-bar code sets `display` inline, hence `!important`.
     */
    private function hideMainSiteButtons(string $html): string
    {
        return str_replace('</head>', "<style>#gotonexttable_wrap { display: none !important; }</style>\n</head>", $html);
    }

    /**
     * On Studio the top bar (BGA logo, the menu with the preferences) is the main site's, drawn
     * around the frame (`ingame_topbar`). There is no main site here, so the flag goes down and
     * the frame draws its own bar, the one BGA's pages without a main site use. Its logo leads
     * to the start page, in place of Studio's table page.
     */
    private function useFrameTopbar(string $html): string
    {
        $html = str_replace("flags['ingame_topbar']=true", "flags['ingame_topbar']=false", $html);

        return preg_replace('#(<a id="logoicon(?:_inprogress)?"[^>]*?href=")[^"]*(")#', '$1/$2', $html);
    }

    /**
     * BGA's server writes into the frame how to load the game's client: as an ES module when its tree has
     * modules/js/Game.js, else as the dojo module. A capture of either kind of client serves both.
     */
    private function chooseClientKind(string $html): string
    {
        $esModule = is_file("{$this->clientDir}/modules/js/Game.js") ? 'true' : 'false';
        $html     = preg_replace('#const esModule = (?:true|false);#', "const esModule = {$esModule};", $html, 1, $count);

        return $count === 1 ? $html : throw new \RuntimeException("{$this->capture->release}'s frame does not say how to load a client");
    }

    /**
     * The game's template, in place of the captured table's: BGA's server puts it into the frame's play area, without
     * the header and footer placeholders that stand for the rest of the frame. A client that builds its board in
     * `setup()` has none: the play area starts empty.
     */
    private function insertTemplate(string $html): string
    {
        $file     = "{$this->clientDir}/{$this->gameName}_{$this->gameName}.tpl";
        $template = is_file($file)
            ? str_replace(['{OVERALL_GAME_HEADER}', '{OVERALL_GAME_FOOTER}'], '', (string) file_get_contents($file))
            : '';

        // The captured game's own template, if it had one, is what stands between these two
        return preg_replace_callback(
            '#(<div id="game_play_area_background"></div>).*?(</div><!-- game_play_area -->)#s',
            fn(array $m): string => "{$m[1]}\n{$template}\n{$m[2]}",
            $html,
            1,
            $count,
        ) . ($count === 1 ? '' : throw new \RuntimeException("No play area in {$this->capture->release}'s frame"));
    }

    /**
     * BGA declares every font in the game's `fonts/` folder itself (a framework feature), so the
     * game's CSS has no `@font-face`. ASSUMPTION: the family is the file name, split at capitals
     * and dashes (`BrandonText-Medium` is 'Brandon Text Medium', `icomoon` is 'icomoon');
     * several formats of one font are listed as alternatives.
     */
    private function fontFaces(): string
    {
        $fonts = [];
        foreach (glob("{$this->clientDir}/fonts/*.{woff2,woff,ttf}", GLOB_BRACE) ?: [] as $file) {
            $info = pathinfo($file);
            $fonts[$info['filename']][$info['extension']] = $info['basename'];
        }
        $css = '';
        foreach ($fonts as $name => $files) {
            $family = trim(preg_replace('/(?<=[a-z])(?=[A-Z])|-/', ' ', $name));
            $formats = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype'];
            $src = [];
            foreach ($formats as $ext => $format) {
                if (isset($files[$ext])) {
                    $src[] = "url('/game/fonts/{$files[$ext]}') format('{$format}')";
                }
            }
            $css .= "@font-face { font-family: '{$family}'; src: " . implode(', ', $src) . "; font-display: block; }\n";
        }

        return "<style>\n{$css}</style>\n";
    }

    private function rewriteUrls(string $html): string
    {
        // Any BGA host: Studio serves from static.studio.boardgamearena.com, production from x.boardgamearena.net
        $bga     = '#https://[a-z0-9.-]*boardgamearena\.(?:com|net)/data/';
        $release = preg_quote($this->capture->release, '#');
        $html    = preg_replace([
            "{$bga}themereleases/current/games/{$this->capture->game}/[^/]+/#",
            "{$bga}themereleases/{$release}/#",
            "{$bga}game-libs/#",
            // The loading screen's box art (cached)
            "{$bga}gamemedia/#",
        ], ['/game/', "/bga/{$this->capture->release}/", '/game-libs/', '/gamemedia/'], $html);
        // BGA's client resolves avatar paths with new URL(path, g_themeurl), which needs an absolute base
        $html = preg_replace("#g_themeurl = '(/bga/[^']*)'#", "g_themeurl = location.origin + '$1'", $html);

        // The main-site frame (answered empty)
        return str_replace('https://studio.boardgamearena.com/blank', '/blank', $html);
    }

    /** `game_interface_width` of the served tree's gameinfos, with BGA's defaults. @return array{min: int, autoscale: bool|string} */
    public function interfaceWidth(): array
    {
        $width = Jsonc::game($this->h->gameDir, 'gameinfos')['game_interface_width'] ?? [];

        return ['min' => (int) ($width['min'] ?? 740), 'autoscale' => $width['autoscale'] ?? true];
    }

    /** BGA's server writes it into the frame: the capture has what it was on that day. */
    private function ownInterfaceWidth(string $html): string
    {
        ['min' => $min, 'autoscale' => $autoscale] = $this->interfaceWidth();
        $html = preg_replace('#(gameui\.interface_min_width = )[^;]*;#', "\${1}{$min};", $html);

        return preg_replace('#(gameui\.interface_autoscale = )[^;]*;#', '${1}' . json_encode($autoscale) . ';', $html);
    }

    /** Only the scripts the game client needs; the rest talk to the outside world. */
    private function dropScripts(string $html): string
    {
        $drop = ['dataLayer', 'googletagmanager', 'didomi', 'Didomi', 'isArchiveOrTutorialPage', 'preconnect'];

        // Favicons, the share image and Tag Manager's <noscript> fetch from BGA by themselves
        $html = preg_replace('#<link\b[^>]*rel="(?:icon|apple-touch-icon|image_src|manifest|canonical|alternate)"[^>]*>#', '', $html);
        $html = preg_replace('#<noscript>.*?</noscript>#s', '', $html);

        return preg_replace_callback('#<script\b[^>]*>.*?</script>#s', function (array $m) use ($drop): string {
            foreach ($drop as $needle) {
                if (str_contains($m[0], $needle)) {
                    return '';
                }
            }

            return $m[0];
        }, $html);
    }

    private function neutralizeConfig(string $html): string
    {
        $html = preg_replace("#requestToken: '[^']*'#", "requestToken: ''", $html);
        // No websocket to BGA: notifications reach the page another way: tools/bga-client/shim.js.
        $html = preg_replace('#centrifugeConfiguration: \{.*?\},\n#s', "centrifugeConfiguration: {\"endpoints\":[]},\n", $html, 1);
        $html = $this->defaultSounds($html);
        // ... and the websocket client itself is replaced (tools/bga-client/shim.js)
        $html = preg_replace(
            '#(<script[^>]*src="/bga/[^"]*/js/centrifuge\.js"[^>]*>\s*</script>)#',
            '$1<script type="text/javascript" src="/local/shim.js"></script>',
            $html,
            1,
        );

        return $html;
    }

    /**
     * The sounds config is the capturing Studio user's own choice
     * (`"yourturn":"main_Star"`); the capture holds BGA's default files
     * (capture.mjs's ALWAYS). Each sound whose chosen file is not cached
     * plays its default instead, when that one is; anything else stays as
     * it was, and a missing file shows as a 404.
     */
    private function defaultSounds(string $html): string
    {
        return preg_replace_callback('#(sounds: )(\{.*?\})#', function (array $m): string {
            $sounds = json_decode($m[2], true);
            if (!is_array($sounds)) {
                return $m[0];
            }
            $cached = fn(string $name): bool => is_file("{$this->capture->dir}/theme/sound/{$name}.ogg");
            foreach ($sounds as $event => $file) {
                if (!$cached((string) $file) && $cached((string) $event)) {
                    $sounds[$event] = $event;
                }
            }

            return $m[1] . json_encode($sounds, JSON_UNESCAPED_SLASHES);
        }, $html, 1);
    }

    private function replaceSetup(string $html, int $playerId): string
    {
        $page      = $this->h->loadPage($playerId);
        $gamedatas = $page['gamedatas'] + $this->frameworkDatas($page['args'], $playerId);
        $players   = $gamedatas['players'];
        $name      = (string) ($players[$playerId]['name'] ?? "Player {$playerId}");

        $start = strpos($html, 'globalThis.gameui.completesetup(');
        $end   = strpos($html, "\n", $start);
        // ... then the packets after the page's own reach it (tools/bga-client/shim.js)
        $call  = sprintf(
            'globalThis.gameui.completesetup( %s, %s, %d, %d, "", "0", "", %s, %s ); globalThis.bgaLocal.start(%d, %d);',
            json_encode($this->gameName),
            json_encode($this->gameName),
            $this->capture->tableId,
            $playerId,
            json_encode($gamedatas, JSON_UNESCAPED_SLASHES),
            json_encode($this->playersMeta($players), JSON_UNESCAPED_SLASHES),
            $playerId,
            $this->lastPacketId,
        );
        $html = substr($html, 0, $start) . $call . substr($html, $end);
        $html = $this->replaceGameData($html, $playerId, $gamedatas);
        $html = $this->replaceGuiPrefs($html, $playerId);
        $html = $this->ownImagesOnly($html);

        return preg_replace('#gameui\.current_player_name="[^"]*"#', 'gameui.current_player_name=' . json_encode($name), $html);
    }

    /**
     * `g_img_preload`, the images the client loads up front: every one at the
     * root of the game's img/, as BGA lists them, not the capture's.
     */
    private function ownImagesOnly(string $html): string
    {
        $images = array_values(preg_grep('#\.(?:jpe?g|png|webp|gif|svg)$#i', is_dir("{$this->clientDir}/img") ? scandir("{$this->clientDir}/img") : []));

        return preg_replace_callback(
            '#(globalThis\.g_img_preload=)\[.*?\];#',
            fn(array $m): string => $m[1] . json_encode($images, JSON_UNESCAPED_SLASHES) . ';',
            $html,
            1,
        );
    }

    /**
     * `globalThis.bgaGameData`, the newer bootstrap object beside
     * `completesetup()`: its players are the capture's, and some of its
     * links point at BGA.
     */
    private function replaceGameData(string $html, int $playerId, array $gamedatas): string
    {
        $marker = 'globalThis.bgaGameData = ';
        $start  = strpos($html, $marker) + strlen($marker);
        $end    = strpos($html, ";\n", $start);
        $data   = json_decode(substr($html, $start, $end - $start), true, flags: JSON_THROW_ON_ERROR);

        $scores = $this->h->read(fn(Table $game) => $game->bga->playerScore->getAll());
        $data['currentPlayerId'] = $playerId;
        $data['playerOrder']     = $gamedatas['playerorder'];
        $data['players']         = array_map(fn(int $id) => [
            'id'    => $id,
            'no'    => (int) $gamedatas['players'][$id]['no'],
            'isBot' => false,
            // The panel's score: BGA's framework fills it, the game sends none
            'score' => (int) $scores[$id],
        ], $this->seats($gamedatas['players']));
        $data['expressSwitch']   = ['spectatorId' => 0];
        $data['debugFunctions']  = $this->debugFunctions();
        $data['credits']['publishers'] = [];
        $data = $this->applyPrefs($data, $playerId);

        return substr($html, 0, $start) . json_encode($data, JSON_UNESCAPED_SLASHES) . substr($html, $end);
    }

    /**
     * The debug functions list: this game's `debug_*` methods, in the shape
     * BGA sends, in place of the captured table's. {@see Tableview} offers them.
     */
    public function debugFunctions(): object
    {
        $functions = [];
        foreach ((new \ReflectionClass("{$this->h->gameNamespace}\\Game"))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), 'debug_')) {
                continue;
            }
            $functions[substr($method->getName(), strlen('debug_'))] = [
                'reload'     => false,
                'parameters' => array_map(fn(\ReflectionParameter $p) => [
                    'name'         => $p->getName(),
                    'type'         => (string) $p->getType(),
                    'optional'     => $p->isOptional(),
                    'defaultValue' => $p->isDefaultValueAvailable() ? $p->getDefaultValue() : null,
                ], $method->getParameters()),
            ];
        }

        // An object even when empty: the client reads it by key
        return (object) $functions;
    }

    /**
     * The game's preferences, from its own gamepreferences.jsonc, not the
     * capture's (a capture of another game's table works too), each at the
     * player's saved value, else its default, as for a new BGA user. BGA's
     * global ones (`globalPreferences`) are the capture's, at the saved value.
     */
    private function applyPrefs(array $data, int $playerId): array
    {
        $saved = $this->prefs->of($playerId);
        // BGA gives every game its generic ones (200 "Display tooltips"), which its client reads at setup
        $data['userPreferences'] = array_values(array_filter($data['userPreferences'] ?? [], fn(array $p) => in_array($p['id'], self::GENERIC_PREFS, true)));
        foreach ($this->gamePrefs() as $id => $pref) {
            $options = [];
            foreach (self::prefValues($pref) as $value => $option) {
                $options[] = ['label' => $option['name'], 'value' => $value, 'cssPref' => $option['cssPref'] ?? null];
            }
            $data['userPreferences'][] = [
                'id'      => (int) $id,
                'name'    => $pref['name'],
                'value'   => (int) ($saved[(int) $id] ?? $pref['default'] ?? array_key_first(self::prefValues($pref))),
                'options' => $options,
            ];
        }
        foreach ($data['globalPreferences'] ?? [] as $i => $pref) {
            if (isset($saved[$pref['id']])) {
                $data['globalPreferences'][$i]['value'] = (int) $saved[$pref['id']];
            }
        }

        return $data;
    }

    /**
     * `gameui.prefs`, the older copy of the preferences: what
     * `bga.userPreferences.get()` answers while the game's `setup()` runs,
     * before `bgaGameData`'s copy takes over. gamepreferences.jsonc as it is,
     * each with the value {@see applyPrefs()} gives it.
     */
    private function replaceGuiPrefs(string $html, int $playerId): string
    {
        $marker = 'globalThis.gameui.prefs=';
        $start  = strpos($html, $marker);
        if ($start === false) {
            return $html;
        }
        $start += strlen($marker);
        $end    = strpos($html, ";\n", $start);
        $saved  = $this->prefs->of($playerId);
        $captured = json_decode(substr($html, $start, $end - $start), true, flags: JSON_THROW_ON_ERROR);
        $prefs    = array_filter($captured, fn(int $id) => in_array($id, self::GENERIC_PREFS, true), ARRAY_FILTER_USE_KEY);
        foreach ($this->gamePrefs() as $id => $pref) {
            $value = $saved[(int) $id] ?? $pref['default'] ?? array_key_first(self::prefValues($pref));
            $prefs[$id] = $pref + ['value' => ($pref['generic'] ?? false) ? (int) $value : (string) $value];
        }

        return substr($html, 0, $start) . json_encode($prefs, JSON_UNESCAPED_SLASHES) . substr($html, $end);
    }

    /** @return array<string, array> gamepreferences.jsonc, by id */
    private function gamePrefs(): array
    {
        return Jsonc::game($this->h->gameDir, 'gamepreferences');
    }

    /** @return array<int, array> a preference's values by value: a list (BGA's generic ones) is numbered from 0 */
    private static function prefValues(array $pref): array
    {
        $values = [];
        foreach ($pref['values'] as $value => $option) {
            $values[(int) $value] = $option;
        }

        return $values;
    }

    /** @return list<int> the player ids by `player_no` */
    private function seats(array $players): array
    {
        $seats = array_map(fn(array $p): int => (int) $p['no'], $players);
        asort($seats);

        return array_keys($seats);
    }

    /** What BGA's framework adds to the game's own `getAllDatas()`. */
    private function frameworkDatas(?array $args, int $playerId): array
    {
        return $this->h->read(function (Table $game) use ($args, $playerId): array {
            // 99, BGA's own end of the game, has no state class
            $ended       = $game->gamestate->getCurrentMainStateId() === 99;
            $state       = $ended ? null : $game->gamestate->getCurrentMainState();
            $this->lastPacketId = (int) Db::value('SELECT MAX(`gamelog_packet_id`) FROM `harness_sent`');
            $activeId    = (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
            // As BGA: turn order, starting with the viewer. The client builds the player panels from it
            $playerOrder = array_map('intval', Db::column('SELECT `player_id` FROM `player` ORDER BY `player_no`'));
            $seat        = array_search($playerId, $playerOrder, true);
            if ($seat !== false) {
                $playerOrder = [...array_slice($playerOrder, $seat), ...array_slice($playerOrder, 0, $seat)];
            }
            $gamestate   = [
                'id'                    => $ended ? 99 : ($state?->id ?? 1),
                'active_player'         => $activeId,
                'args'                  => $args ?? [],
                'reflexion'             => ['total' => array_fill_keys($playerOrder, 7776000)],
                'updateGameProgression' => 0,
            ];
            if ($state?->type === StateType::MULTIPLE_ACTIVE_PLAYER) {
                $gamestate['multiactive'] = $game->gamestate->getActivePlayerList();
            }

            return [
                'gamestate'               => $gamestate,
                'gamestates'              => $this->gamestates($game),
                'tablespeed'              => '20',
                'game_result_neutralized' => '0',
                'neutralized_player_id'   => '0',
                'playerorder'             => $playerOrder,
                // Where the client starts loading the log on a page load (from the next packet on,
                // as history): a Studio table at its first move had '1' here
                'notifications'           => [
                    'last_packet_id' => (string) (int) Db::value('SELECT MIN(`gamelog_packet_id`) FROM `gamelog`'),
                    'move_nbr'       => (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3'),
                ],
            ];
        });
    }

    /** Every state's metadata, as BGA sends it: the client reads names, titles and actions from here. */
    private function gamestates(Table $game): array
    {
        // BGA sends every key of a legacy state, a game's own too (`descriptionsingle`)
        $legacy = (function (): array {
            $machinestates = [];
            if (is_file("{$this->h->gameDir}/states.inc.php")) {
                require "{$this->h->gameDir}/states.inc.php";
            }

            return $machinestates;
        })();
        $meta = [];
        foreach ($game->gamestate->states() as $id => $state) {
            $meta[$id] = [
                'name'                  => $state->name,
                'type'                  => $state->type->value,
                'description'           => $state->description,
                'descriptionmyturn'     => $state->descriptionMyTurn,
                'action'                => null,
                'args'                  => null,
                'possibleactions'       => Harness::possibleActions($state),
                'transitions'           => [],
                'updateGameProgression' => $state->updateGameProgression,
                'initialprivate'        => null,
            ] + ($legacy[$id] ?? []);
        }

        return $meta;
    }

    /** The last `completesetup()` argument: each player's user profile. */
    private function playersMeta(array $players): array
    {
        $meta = [];
        foreach ($players as $id => $p) {
            $meta[$id] = [
                'user_id'       => (string) $id,
                'status'        => 'online',
                'device'        => 'desktop',
                'language'      => 'en',
                'player_name'   => (string) ($p['name'] ?? $id),
                'grade'         => '3',
                'rank'          => 1300,
                'karma'         => '75',
                'country'       => 'XX',
                'city'          => '',
                'avatar'        => '000000',
                'type'          => 'real',
                'gender'        => null,
                'is_premium'    => true,
                'is_beginner'   => false,
                'languages'     => ['en' => ['id' => 'en', 'level' => '0']],
                'country_infos' => ['name' => '', 'cur' => '', 'code' => 'XX', 'flag_x' => 0, 'flag_y' => 0],
            ];
        }

        return $meta;
    }
}
