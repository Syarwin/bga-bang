<?php
declare(strict_types=1);

namespace BgaTools\Client;

use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;

/**
 * Studio's `/tableview`: the page around the game frame. BGA's client only
 * starts inside a frame (`ebg/core/tableviewbridge`), and the Studio debug
 * tools live out here, in a bar under it.
 *
 * Our own markup, not BGA's: its page is the whole main site. The bar holds
 * what the harness can do: Reload CSS, one button per player (a new tab, as
 * on Studio) and the game's `debug_*` functions.
 *
 * As on BGA, with `"autoscale": "viewport"` a frame narrower than `min` (or than the
 * undocumented `default_viewport` of an old client), and any narrower than 980px on a
 * phone held sideways, is laid out at that width and scaled down.
 */
final class Tableview
{
    public function __construct(
        private readonly Harness $h,
        private readonly Shell $shell,
        private readonly string $gameName,
        private readonly Capture $capture,
    ) {}

    public function page(int $playerId, bool $isOld = false, bool $canGoBack = false): string
    {
        $players = $this->h->read(fn() => Db::rows('SELECT `player_id` AS id, `player_name` AS name, `player_color` AS color FROM `player` ORDER BY `player_id`'));
        $buttons = implode('', array_map(fn(array $p) => sprintf(
            '<a class="button player%s" style="--color: #%s" href="/tableview?as=%d" target="_blank">%s</a>',
            (int) $p['id'] === $playerId ? ' current' : '',
            self::escape($p['color']),
            $p['id'],
            self::escape($p['name']),
        ), $players));

        ['min' => $min, 'autoscale' => $autoscale] = $this->shell->interfaceWidth();

        return strtr(self::TEMPLATE, [
            '{viewport}'  => (string) ($autoscale === 'viewport' ? $min : 0),
            '{release}'   => $this->capture->release,
            '{old}'       => $isOld ? '' : 'hidden',
            '{back}'      => $canGoBack ? '' : 'hidden',
            '{game}'      => $this->gameName,
            '{table}'     => (string) $this->capture->tableId,
            '{player}'    => (string) $playerId,
            '{players}'   => $buttons,
            '{functions}' => json_encode($this->shell->debugFunctions(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
        ]);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }

    private const TEMPLATE = <<<'HTML'
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{game} • BGA client (local)</title>
<link rel="stylesheet" href="/bga/{release}/css/libraries.css">
<style>
    html, body { margin: 0; height: 100%; overflow: hidden; }
    body { display: flex; flex-direction: column; font: 14px Roboto, Arial, sans-serif; }
    #frame { flex: 1; min-height: 0; overflow: hidden; }
    iframe { display: block; width: 100%; height: 100%; border: 0; transform-origin: top left; }
    #debug-tools { position: relative; flex: none; padding: 8px 48px; background: #3b0a45; }
    .row { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; }
    .button { padding: 5px 11px; border: 2px solid transparent; border-radius: 4px; background: #e4e4e7; color: #1f2937; font: bold 14px Roboto, Arial, sans-serif; text-decoration: none; cursor: pointer; }
    .button.player { border-color: var(--color); }
    .button.current { box-shadow: 0 0 0 2px #fff; }
    #fold { position: absolute; right: 8px; bottom: 6px; border: 0; background: none; color: #fff; cursor: pointer; }
    #debug-tools.folded .row { display: none; }
    #debug-tools.folded { height: 16px; }
    #functions { position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); max-height: 60vh; overflow: auto; padding: 12px; border: 1px solid #3b0a45; border-radius: 6px 6px 0 0; background: #fff; white-space: nowrap; }
    #functions form { display: flex; align-items: center; gap: 8px; margin: 4px 0; }
    #functions form b { flex: 1; margin-right: 16px; }
    #functions input { width: 90px; }
    #old-code { align-self: center; color: #fbbf24; font-weight: bold; }
    #error { color: #b91c1c; white-space: normal; max-width: 480px; }
</style>
</head>
<body>
<div id="frame"><iframe id="game" name="game" src="/table?pid={player}" allow="autoplay"></iframe></div>
<div id="debug-tools">
    <div id="functions" hidden><div id="error"></div></div>
    <div class="row">
        <span id="old-code" {old}>old code</span>
        <button type="button" class="button" id="update" title="Upgrade the table; open tabs stay as they are" {old}>Update</button>
        <button type="button" class="button" id="back" title="The table as before the update, on the old code. Reload every tab after it" {back}>Back</button>
        <button type="button" class="button" id="reload-css" title="Reload CSS"><i class="fa fa-rotate-right fa-repeat"></i> CSS</button>
        {players}
        <button type="button" class="button" id="open-functions" title="Debug functions" aria-label="Debug functions"><i class="fa fa-bug"></i></button>
        <button type="button" class="button" id="debug-undo" hidden title="Take back the last action (debug_undo)" aria-label="Debug undo"><i class="fa fa-undo"></i> Undo</button>
    </div>
    <button type="button" id="fold" title="Fold"><i class="fa fa-caret-down"></i></button>
</div>
<script>
(function () {
    'use strict';
    const panel = document.getElementById('functions');
    const error = document.getElementById('error');

    // BGA's client cancels its own links to the main site (the logo) and asks this page to go there
    window.addEventListener('message', e => {
        if (e.source !== document.getElementById('game').contentWindow) return;
        if (e.data?.type === 'bga:navigate') location.href = '/';
        if (e.data?.type === 'bga:gameview-bootstrap') setViewport({viewport});
        if (e.data?.type === 'bga:legacy-default-viewport') setViewport(e.data.viewportWidth);
    });

    // BgaTableview in BGA's main.js
    let viewportWidth = {viewport};
    const setViewport = width => {
        viewportWidth = width;
        fitFrame();
    };
    const fitFrame = () => {
        const { width, height } = document.getElementById('frame').getBoundingClientRect();
        const isSideways = window.orientation !== undefined && window.orientation !== 0;
        const wanted = isSideways ? Math.max(viewportWidth, 980) : viewportWidth;
        const scale = width > 0 && width < wanted ? width / wanted : 1;
        const { style } = document.getElementById('game');
        style.width = scale === 1 ? '' : `${wanted}px`;
        style.height = scale === 1 ? '' : `${height / scale}px`;
        style.transform = scale === 1 ? '' : `scale(${scale})`;
    };
    new ResizeObserver(fitFrame).observe(document.getElementById('frame'));

    // debug_undo has its own button next to the bug one, so it is not listed with the others
    const all = {functions};
    document.getElementById('debug-undo').hidden = !('undo' in all);
    const functions = Object.entries(all).filter(([name]) => name !== 'undo');
    for (const [name, fn] of functions) {
        const form = document.createElement('form');
        const label = document.createElement('b');
        label.textContent = name;
        form.append(label);
        for (const p of fn.parameters) {
            const input = document.createElement('input');
            input.name = p.name;
            input.placeholder = p.name;
            input.required = !p.optional;
            input.value = p.defaultValue ?? '';
            form.append(input);
        }
        const run = document.createElement('button');
        run.className = 'button';
        run.textContent = 'Run';
        form.append(run);
        // The frame hears about the result as every tab does, over /local/events
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const query = new URLSearchParams([...new FormData(form)].filter(([, value]) => value !== ''));
            query.set('table', '{table}');
            query.set('testuser', '{player}');
            const reply = await (await fetch('/{game}/{game}/debug_' + name + '.html?' + query)).json();
            error.textContent = reply.status == 1 ? '' : reply.error;
            panel.hidden = reply.status == 1;
        });
        panel.insertBefore(form, error);
    }
    document.getElementById('open-functions').addEventListener('click', () => panel.hidden = !panel.hidden);

    document.getElementById('debug-undo').addEventListener('click', async () => {
        const query = new URLSearchParams({table: '{table}', testuser: '{player}'});
        const reply = await (await fetch('/{game}/{game}/debug_undo.html?' + query)).json();
        error.textContent = reply.status == 1 ? '' : reply.error;
        panel.hidden = reply.status == 1;
    });

    for (const id of ['update', 'back']) {
        document.getElementById(id).addEventListener('click', async () => {
            const reply = await (await fetch('/local/' + id, {method: 'POST'})).json();
            error.textContent = reply.error ?? '';
            panel.hidden = !reply.error;
            if (reply.error) return;
            document.getElementById('old-code').hidden = id === 'update';
            document.getElementById('update').hidden = id === 'update';
            document.getElementById('back').hidden = id === 'back';
        });
    }

    document.getElementById('reload-css').addEventListener('click', () => {
        const doc = document.getElementById('game').contentDocument;
        for (const link of doc.querySelectorAll('link[href*="{game}.css"]')) {
            const url = new URL(link.href);
            url.searchParams.set('reload', Date.now());
            link.href = url.href;
        }
    });

    const tools = document.getElementById('debug-tools');
    const fold = folded => {
        tools.classList.toggle('folded', folded);
        panel.hidden = true;
    };
    try { fold(localStorage.getItem('debugFolded') === '1'); } catch (e) { /* no storage */ }
    document.getElementById('fold').addEventListener('click', () => {
        const folded = !tools.classList.contains('folded');
        fold(folded);
        try { localStorage.setItem('debugFolded', folded ? '1' : '0'); } catch (e) { /* no storage */ }
    });
})();
</script>
</body>
</html>
HTML;
}
