#!/bin/sh
# The test database: MySQL 8.4 running natively, on 127.0.0.1:3307. Each test
# run creates its own schema in it. Safe to run again: a server that is already
# up is left alone.
#
# Native, not in a container: a game makes ~13,000 queries, and a round trip
# through a container's network was 0.2-0.35 ms against 0.03 ms natively (the
# whole suite took 65 s instead of 30 s).
#
# Where the server comes from, in order:
#   $RC_MYSQLD                                    a mysqld you name
#   /opt/homebrew/opt/mysql@8.4/bin/mysqld        Homebrew (`brew install mysql@8.4`), on a Mac
#   ~/mysql-8.4/bin/mysqld                        a tarball unpacked there (Linux without root)
#   mysqld on the PATH                            anywhere else (the bot's other computer)
# Everything it writes lives under ~/.rc-test-mysql (data/, mysql.sock, mysqld.log), outside the repo
# (on Linux, data/ in /dev/shm instead: see DATA below):
# one server for every game project, each in schemas of its own.
# Two options of the stock server are off, neither of which changes what a query does: the binary
# log, and the flush to disk on every commit (plus the doublewrite buffer).
set -e
ROOT="${RC_MYSQL_HOME:-$HOME/.rc-test-mysql}"
PORT=3307
# On Linux (the bot's other computer, in WSL) the data lives in RAM: a bot run wrote 400 MB and
# flushed 86 times a second there, and that laptop's old, nearly full SSD answered flushes in up to
# 197 s after a few hours, which froze WSL. It is ~0.5 GB, all throwaway; gone at each WSL restart,
# it is initialized again below. RC_MYSQL_DATA overrides.
if [ -n "$RC_MYSQL_DATA" ]; then
    DATA="$RC_MYSQL_DATA"
elif [ "$(uname)" = Linux ] && [ -d /dev/shm ]; then
    DATA=/dev/shm/rc-test-mysql-data
else
    DATA="$ROOT/data"
fi

# A server already up is used as it is, whichever project started it.
if php -r 'exit(@mysqli_connect("127.0.0.1", "root", "root", "", 3307) ? 0 : 1);' 2>/dev/null; then
    echo "MySQL ready on 127.0.0.1:$PORT"
    exit 0
fi

if [ -n "$RC_MYSQLD" ]; then
    MYSQLD="$RC_MYSQLD"
elif [ -x /opt/homebrew/opt/mysql@8.4/bin/mysqld ]; then
    MYSQLD=/opt/homebrew/opt/mysql@8.4/bin/mysqld
elif [ -x "$HOME/mysql-8.4/bin/mysqld" ]; then
    # a MySQL 8.4 tarball unpacked in the home directory (no root needed); its libaio/libnuma live in $ROOT/lib
    MYSQLD="$HOME/mysql-8.4/bin/mysqld"
    export LD_LIBRARY_PATH="$ROOT/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
elif command -v mysqld >/dev/null 2>&1; then
    MYSQLD="$(command -v mysqld)"
else
    echo "No mysqld found: brew install mysql@8.4 (Mac), or name one in RC_MYSQLD" >&2
    exit 1
fi
CLIENT="$(dirname "$MYSQLD")/mysql"

up() { "$CLIENT" -uroot -proot -h127.0.0.1 -P"$PORT" -e 'SELECT 1' >/dev/null 2>&1; }

if ! up; then
    mkdir -p "$ROOT"
    if [ ! -d "$DATA" ]; then
        "$MYSQLD" --no-defaults --initialize-insecure --datadir="$DATA" >"$ROOT/init.log" 2>&1
    fi
    # A server killed hard (wsl --shutdown, a power cut) leaves its socket lock, holding a pid
    # that a fresh boot soon hands to something else: mysqld then refuses to start
    if ! pgrep -f -- "--datadir=$DATA" >/dev/null 2>&1; then
        rm -f "$ROOT/mysql.sock" "$ROOT/mysql.sock.lock"
    fi
    nohup "$MYSQLD" --no-defaults --datadir="$DATA" --port="$PORT" --bind-address=127.0.0.1 \
        --socket="$ROOT/mysql.sock" --mysqlx=OFF --skip-log-bin --innodb-flush-log-at-trx-commit=2 \
        --innodb-doublewrite=OFF --max-connections=500 --innodb-buffer-pool-size=1G \
        >"$ROOT/mysqld.log" 2>&1 </dev/null &
    i=0
    until "$CLIENT" -uroot -S "$ROOT/mysql.sock" -e 'SELECT 1' >/dev/null 2>&1 \
        || "$CLIENT" -uroot -proot -S "$ROOT/mysql.sock" -e 'SELECT 1' >/dev/null 2>&1; do
        i=$((i + 1))
        if [ "$i" -ge 60 ]; then
            echo "mysqld did not come up; see $ROOT/mysqld.log" >&2
            exit 1
        fi
        sleep 1
    done
    # root without a password: a fresh data dir, or one whose first start was cut short before this ran
    if "$CLIENT" -uroot -S "$ROOT/mysql.sock" -e 'SELECT 1' >/dev/null 2>&1; then
        "$CLIENT" -uroot -S "$ROOT/mysql.sock" -e "ALTER USER 'root'@'localhost' IDENTIFIED BY 'root'; CREATE USER IF NOT EXISTS 'root'@'%' IDENTIFIED BY 'root'; GRANT ALL ON *.* TO 'root'@'%' WITH GRANT OPTION;"
    fi
fi
echo "MySQL ready on 127.0.0.1:$PORT"
