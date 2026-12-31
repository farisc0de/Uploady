#!/usr/bin/env bash
# Install an old version, update it to the current commit and check that everything is kept.
# It needs MySQL on 127.0.0.1 with "root" and no password, and deletes the database uploady_update.
# Usage: test-update.sh <old version, for example v4.3.0>
set -euo pipefail

OLD_VERSION=$1
PROJECT=$(git rev-parse --show-toplevel)
WEBSITE=http://127.0.0.1:18081
FILES=$(mktemp -d)
SERVER=
# shellcheck source=.github/scripts/website.sh
source "$(dirname "$0")/website.sh"

export UPLOADY_DB_HOST=127.0.0.1 UPLOADY_DB_USER=root UPLOADY_DB_NAME=uploady_update UPLOADY_SITE_URL=$WEBSITE

# shellcheck disable=SC2016
query() {
  local sql=$1
  php -r '$db = new PDO("mysql:host=127.0.0.1;charset=utf8mb4", "root", ""); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $result = $db->query($argv[1]); echo $result->columnCount() ? $result->fetchColumn() : "";' "$sql"
}

stop() {
  [[ -z "$SERVER" ]] || kill "$SERVER" 2> /dev/null || true
  [[ -z "$SERVER" ]] || wait "$SERVER" 2> /dev/null || true
  SERVER=
}

start() {
  local page=$1
  php -d display_errors=0 -d log_errors=1 -d "error_log=$FILES/php.log" -S 127.0.0.1:18081 -t "$FILES/uploady" "$PROJECT/tests/src/Support/router.php" > "$FILES/server.log" 2>&1 &
  SERVER=$!
  wait_for_website "$page"
}

cleanup() {
  local code=$?
  stop
  [[ $code == 0 ]] || cat "$FILES/php.log" "$FILES/server.log" 2> /dev/null | tail -n 40 || true
  query 'DROP DATABASE IF EXISTS uploady_update' || true
  rm -rf "$FILES"
}
trap cleanup EXIT

query 'DROP DATABASE IF EXISTS uploady_update'
query 'CREATE DATABASE uploady_update CHARACTER SET utf8mb4'

echo "== $OLD_VERSION"
git -C "$PROJECT" archive "$OLD_VERSION" uploady | tar --extract --directory "$FILES"
start install.php
install_website
login
upload note.txt 'A note from the old version' > "$FILES/answer.json"
link=$(field directlink < "$FILES/answer.json")
file=$(field file_id < "$FILES/answer.json")
check "direct link" 'A note from the old version' "$(browser "$link")"
csrf=$(token admin/settings/view.php)
browser --output /dev/null --data "csrf=$csrf" --data 'website_name=My website' "$WEBSITE/admin/settings/actions/edit.php"
stop

echo "== update to $(git -C "$PROJECT" rev-parse --short HEAD)"
# Like in the README: new files, but keep the configuration and the uploads
mv "$FILES/uploady/uploads" "$FILES/uploads"
mv "$FILES/uploady/config/config.php" "$FILES/config.php"
rm -rf "$FILES/uploady"
git -C "$PROJECT" archive HEAD uploady | tar --extract --directory "$FILES"
rm -rf "$FILES/uploady/uploads"
mv "$FILES/uploads" "$FILES/uploady/uploads"
mv "$FILES/config.php" "$FILES/uploady/config/config.php"
: > "$FILES/php.log"
start login.php
login

for page in admin/index.php admin/files/view.php admin/settings/view.php profile/my_files.php index.php "download.php?file_id=$file"; do
  check "$page" 200 "$(status "$page")"
done

expected=$(grep -oE 'const VERSION = [0-9]+' "$PROJECT/uploady/src/Uploady/DatabaseUpgrade.php" | grep -oE '[0-9]+')
check "version of the database" "$expected" "$(query "SELECT setting_value FROM uploady_update.settings WHERE setting_key = 'db_version'")"
check "old file" 'A note from the old version' "$(browser "$link")"
check "old settings" 'My website' "$(query "SELECT setting_value FROM uploady_update.settings WHERE setting_key = 'website_name'")"
upload new.txt 'A new note' > "$FILES/answer.json"
check "new file" 'A new note' "$(browser "$(field directlink < "$FILES/answer.json")")"
[[ ! -s "$FILES/php.log" ]] || fail "PHP has errors after the update: $(head -n 3 "$FILES/php.log")"
echo "ok: no errors in the log"
