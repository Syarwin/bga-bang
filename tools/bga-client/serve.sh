#!/bin/bash
# The local BGA client's server. Ctrl+C (or closing the terminal) stops it AND its workers: PHP's
# built-in server forks them, and Ctrl+C alone can leave them holding the port.
#   tools/bga-client/serve.sh [port]
cd "$(dirname "$0")" || exit 1
PORT="${1:-8098}"

# Leftovers of an earlier run
pkill -f "php -S 127.0.0.1:$PORT " 2>/dev/null && sleep 0.5

PHP_CLI_SERVER_WORKERS=8 XDEBUG_MODE=off php -S "127.0.0.1:$PORT" -d pcov.enabled=0 server.php &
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
