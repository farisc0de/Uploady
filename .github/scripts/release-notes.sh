#!/usr/bin/env bash
# Print the text of a version in CHANGELOG.md. It fails if there is none.
# Usage: release-notes.sh <version, for example v4.4.0>
set -euo pipefail

VERSION=$1
PROJECT=$(cd "$(dirname "$0")/../.." && pwd)

# From the heading of the version to the next one
notes=$(tr -d '\r' < "$PROJECT/CHANGELOG.md" | awk -v heading="## $VERSION" '
  /^## / { is_found = ($0 == heading || index($0, heading " ") == 1); next }
  is_found { print }
')

if [[ -z "$(tr -d '[:space:]' <<< "$notes")" ]]; then
  echo "::error::CHANGELOG.md has no text for $VERSION. It needs the heading \"## $VERSION\"" >&2
  exit 1
fi

# Without the empty lines at the start. The shell already removed the ones at the end
sed '/./,$!d' <<< "$notes"
