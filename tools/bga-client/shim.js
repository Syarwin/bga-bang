/*
 * Loaded by the local BGA client page right after BGA's centrifuge.js
 * (tools/bga-client/Shell.php). BGA's client opens a Centrifuge websocket to
 * its game server and gets every notification packet as a "publication" on a
 * channel (/table/t<id>, /player/p<id>, ...). Locally there is no such
 * server: this fake keeps the same API, connects to nothing, and remembers
 * each channel's publication handler in `window.bgaLocal.channels`, which is
 * how the local server's packets reach `gameui.notifqueue.onNotification()`.
 *
 * Packets come two ways, and each is delivered once whichever comes first:
 * - an action's reply (`local_packets`), so the acting tab has them as soon
 *   as its call returns;
 * - a server-sent event stream (`bgaLocal.start()`, called by the page right
 *   after `completesetup()`), for every tab: the other players' moves.
 */
(function () {
    'use strict';

    // BGA's client pushes analytics events here (Google Tag Manager's array,
    // whose script the local page drops: tools/bga-client/Shell.php)
    window.dataLayer = window.dataLayer || [];

    // No sounds: BGA's client still asks for them, and each counts as played at once
    HTMLMediaElement.prototype.play = () => Promise.resolve();

    const local = window.bgaLocal = window.bgaLocal || { channels: {} };
    // What the browser tests' idle() reads (tests/fixtures.ts): calls still
    // waiting for their answer, and the newest packet this tab has been given
    local.inflight = new Map(); // XHR => its URL
    local.lastPacketId = 0;
    const delivered = new Set();
    const waiting = {}; // packets for a channel the client has not subscribed to yet

    /** Hands each packet to its channel's subscriber, once. */
    local.deliver = function (packets) {
        packets.forEach(packet => {
            const key = packet.channel + ':' + packet.packet_id;
            if (delivered.has(key)) {
                return;
            }
            delivered.add(key);
            // BGA's undoRestorePoint(): its client fetches the restored gamedatas and builds the
            // interface again. Here the page load is that: nothing of the old board stays.
            if ((packet.data || []).some(n => n.type === 'undoRestorePoint')) {
                window.location.reload();
                return;
            }
            local.lastPacketId = Math.max(local.lastPacketId, packet.packet_id);
            const handler = local.channels[packet.channel];
            handler ? handler(packet) : (waiting[packet.channel] = waiting[packet.channel] || []).push(packet);
        });
    };

    /** Every packet for `playerId` after `lastPacketId`, the page's own last one. */
    local.start = function (playerId, lastPacketId) {
        local.lastPacketId = Math.max(local.lastPacketId, lastPacketId);
        const events = new EventSource('/local/events?pid=' + playerId + '&after=' + lastPacketId);
        events.onmessage = e => local.deliver([JSON.parse(e.data)]);
        // BGA's "Are you still there?": two idle hours disconnect the page and ask for a reload
        window.gameui.inactivityTimerIncrement = () => {};
    };

    // An action's reply: its packets, then the interface unlocked if there were none to do it
    const open = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.localUrl = String(url);
        this.addEventListener('loadend', () => local.inflight.delete(this));
        this.addEventListener('load', () => {
            if (!/\/(act|debug_)\w+\.html/.test(url)) {
                return;
            }
            let reply;
            try {
                reply = JSON.parse(this.responseText);
            } catch (e) {
                return;
            }
            const packets = reply.local_packets || [];
            local.deliver(packets);
            const lock = new URL(url, location.href).searchParams.get('lock');
            if (reply.status == 1 && packets.length === 0 && lock) {
                window.dojo.publish('lockInterface', [{ status: 'updated', uuid: lock }]);
            }
        });

        return open.apply(this, arguments);
    };
    // Counted from send(): dojo opens a request it never sends, as a feature test
    const send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.send = function () {
        local.inflight.set(this, this.localUrl);

        return send.apply(this, arguments);
    };

    /** Just enough of Centrifuge's event emitter: chainable on(), and emit(). */
    class Emitter {
        constructor() { this.listeners = {}; }
        on(event, fn) { (this.listeners[event] = this.listeners[event] || []).push(fn); return this; }
        removeAllListeners() { this.listeners = {}; return this; }
        emit(event, ctx) { (this.listeners[event] || []).forEach(fn => fn(ctx)); }
    }

    class FakeSubscription extends Emitter {
        constructor(channel) { super(); this.channel = channel; }
        subscribe() {
            local.channels[this.channel] = packet => this.emit('publication', { data: packet });
            // After the caller's own on('publication'), which may come after subscribe()
            setTimeout(() => {
                (waiting[this.channel] || []).forEach(packet => this.emit('publication', { data: packet }));
                delete waiting[this.channel];
            }, 0);
            return this;
        }
        unsubscribe() { delete local.channels[this.channel]; return this; }
        presence() { return Promise.resolve({ clients: {} }); }
        presenceStats() { return Promise.resolve({ numClients: 0, numUsers: 0 }); }
        history() { return Promise.resolve({ publications: [] }); }
        publish() { return Promise.resolve({}); }
    }

    class FakeCentrifuge extends Emitter {
        constructor() { super(); this.subscriptions = {}; }
        connect() { setTimeout(() => this.emit('connected', { transport: 'local', client: 'local' }), 0); }
        disconnect() {}
        newSubscription(channel) { return (this.subscriptions[channel] = new FakeSubscription(channel)); }
        getSubscription(channel) { return this.subscriptions[channel] || null; }
        removeSubscription(sub) { if (sub) { delete this.subscriptions[sub.channel]; } }
        presence() { return Promise.resolve({ clients: {} }); }
        rpc() { return Promise.resolve({ data: {} }); }
        publish() { return Promise.resolve({}); }
    }

    window.Centrifuge = FakeCentrifuge;
})();
