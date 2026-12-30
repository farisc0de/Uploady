#!/usr/bin/env bash
# Start the Docker image with a database, install Uploady and upload a file.
# Usage: test-image.sh <image>
set -euo pipefail

IMAGE=$1
NAME="uploady-image-test-$$"
WEBSITE=http://127.0.0.1:18080
FILES=$(mktemp -d)
# shellcheck source=.github/scripts/website.sh
source "$(dirname "$0")/website.sh"

cleanup() {
  local code=$?
  [[ $code == 0 ]] || docker logs --tail 50 "$NAME" || true
  docker rm --force --volumes "$NAME" "$NAME-db" > /dev/null 2>&1 || true
  docker network rm "$NAME" > /dev/null 2>&1 || true
  rm -rf "$FILES"
}
trap cleanup EXIT

docker network create "$NAME" > /dev/null
docker run --detach --name "$NAME-db" --network "$NAME" \
  --env MYSQL_ALLOW_EMPTY_PASSWORD=yes --env MYSQL_DATABASE=uploady mysql:9.4 > /dev/null
# The same variables as in docker-compose.yml
docker run --detach --name "$NAME" --network "$NAME" --publish 127.0.0.1:18080:8080 \
  --env APACHE_DOCUMENT_ROOT=/var/www/html --env SSL_MODE=off --env "UPLOADY_SITE_URL=$WEBSITE" \
  --env "UPLOADY_DB_HOST=$NAME-db" --env UPLOADY_DB_USER=root --env UPLOADY_DB_NAME=uploady "$IMAGE" > /dev/null

for _ in $(seq 60); do
  docker exec "$NAME" php -r "new PDO('mysql:host=$NAME-db;dbname=uploady', 'root', '');" > /dev/null 2>&1 && break
  sleep 2
done

wait_for_website install.php
install_website
login

for page in index.php profile/my_files.php admin/index.php admin/settings/view.php; do
  check "$page" 200 "$(status "$page")"
done

upload note.txt 'A note in the image' > "$FILES/answer.json"
link=$(field directlink < "$FILES/answer.json")
check "direct link" 'A note in the image' "$(browser "$link")"

# The rules in .htaccess
check "parts of pages are closed" 403 "$(status logic/loginLogic.php)"
check "commands are closed" 403 "$(status bin/delete-expired-files.php)"
check "configuration shows nothing" '' "$(browser "$WEBSITE/config/config.php")"
check "API" 404 "$(status api/list/none)"

docker exec "$NAME" php /var/www/html/bin/delete-expired-files.php > /dev/null || fail "The command to delete expired files does not work"
echo "ok: command to delete expired files"
