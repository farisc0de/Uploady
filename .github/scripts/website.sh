# shellcheck shell=bash disable=SC2016
# Functions that use a website like a visitor. The other scripts include this file.
# WEBSITE is the address, FILES is a folder for temporary files

PASSWORD='Passw0rd!'

fail() {
  echo "::error::$1"
  exit 1
}

# A test that has to be true: check "text" "expected" "actual"
check() {
  [ "$2" = "$3" ] || fail "$1: expected '$2', got '$3'"
  echo "ok: $1"
}

browser() {
  curl --silent --show-error --max-time 60 --cookie "$FILES/cookies" --cookie-jar "$FILES/cookies" "$@"
}

status() {
  browser --output /dev/null --write-out '%{http_code}' "$WEBSITE/$1"
}

# The form token of a page
token() {
  browser "$WEBSITE/$1" | grep -oE 'value="[0-9a-f]{64}" name="csrf"|name="csrf"[^>]*value="[0-9a-f]{64}"' | grep -oE '[0-9a-f]{64}' | head -n 1
}

wait_for_website() {
  for _ in $(seq 60); do
    curl --silent --output /dev/null --max-time 5 "$WEBSITE/$1" && return
    sleep 2
  done

  fail "The website does not start"
}

install_website() {
  browser --data 'install=' --data 'username=admin' --data-urlencode "password=$PASSWORD" --data 'email=admin@example.com' "$WEBSITE/install.php" \
    | grep -q 'Uploady is installed' || fail "The installation does not work"
  echo "ok: installation"
}

login() {
  rm -f "$FILES/cookies"
  local csrf
  csrf=$(token login.php)
  check "login" "$WEBSITE/index.php" "$(browser --output /dev/null --write-out '%{redirect_url}' --data "csrf=$csrf" --data 'username=admin' --data-urlencode "password=$PASSWORD" "$WEBSITE/login.php")"
}

# Upload a text and print the answer: upload name.txt "content"
upload() {
  printf '%s' "$2" > "$FILES/$1"
  browser --form "csrf=$(token index.php)" --form "file=@$FILES/$1;type=text/plain" "$WEBSITE/actions/upload_file.php"
}

# The value of a field in JSON: field name < file
field() {
  php -r 'echo json_decode(stream_get_contents(STDIN), true)[$argv[1]] ?? "";' "$1"
}
