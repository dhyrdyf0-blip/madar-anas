#!/bin/sh
set -eu

container=${1:-madar-anas-mysql}
directory=$(CDPATH='' cd -- "$(dirname -- "$0")" && pwd)/backups

umask 077
mkdir -p "$directory"
temporary=$(mktemp "$directory/.madar-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXX")
trap 'rm -f -- "$temporary"' EXIT

docker exec "$container" sh -ec '
  export MYSQL_PWD="${MYSQL_PASSWORD:?Missing MYSQL_PASSWORD in the container}"
  exec mysqldump --user="${MYSQL_USER:?Missing MYSQL_USER in the container}" \
    --single-transaction --no-tablespaces --set-gtid-purged=OFF \
    --default-character-set=utf8mb4 --skip-add-drop-table \
    "${MYSQL_DATABASE:?Missing MYSQL_DATABASE in the container}"
' > "$temporary"

name=${temporary##*/}
backup="$directory/${name#.}.sql"
mv -- "$temporary" "$backup"
printf '%s\n' "$backup"
