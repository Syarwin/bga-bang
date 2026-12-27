#!/bin/bash
# The local BGA client's server. Ctrl+C (or closing the terminal) stops it AND its workers: PHP's
# built-in server forks them, and Ctrl+C alone can leave them holding the port.
#   tools/bga-client/serve.sh [port]
#   tools/bga-client/serve.sh --lan [port]     for a phone on the same Wi-Fi: a table of its own, open to that network
cd "$(dirname "$0")" || exit 1
HOST=127.0.0.1
if [ "$1" = "--lan" ]; then
    shift
    HOST="$(ipconfig getifaddr "$(route -n get default | awk '/interface:/ {print $2}')")"
    [ -n "$HOST" ] || { echo "No Wi-Fi address"; exit 1; }
    export BGA_CLIENT_SCHEMA=bga_harness_bang_client_phone BGA_CLIENT_STATE="$PWD/cache/phone"
    mkdir -p "$BGA_CLIENT_STATE"
fi
PORT="${1:-8098}"
[ "$HOST" = 127.0.0.1 ] || echo "On the phone: http://$HOST:$PORT/"

# Leftovers of an earlier run
pkill -f "php -S $HOST:$PORT " 2>/dev/null && sleep 0.5

PHP_CLI_SERVER_WORKERS=8 XDEBUG_MODE=off php -S "$HOST:$PORT" -d pcov.enabled=0 server.php &
MASTER=$!

stop() {
    trap - INT TERM HUP EXIT
    pkill -P "$MASTER" 2>/dev/null   # the workers
    kill "$MASTER" 2>/dev/null
    wait 2>/dev/null
    exit 0
}
trap stop INT TERM HUP EXIT
wait "$MASTER"
