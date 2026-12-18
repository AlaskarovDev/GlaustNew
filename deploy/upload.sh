#!/usr/bin/env bash
# Sends dist/upload/ to the site over HTTPS, through the _deploy.php already there (actions stat + upload).
# A file the server has with the same SHA-256 is skipped (the vendor zip, mostly). Files go in pieces; the server puts
# one in place only when it is whole and its SHA-256 matches, so a broken upload changes nothing. The agent goes last.
# Exits non-zero when it cannot: the workflow then falls back to FTP.
# Usage: DEPLOY_TOKEN=... deploy/upload.sh <site url> [dist dir]
set -euo pipefail

URL="${1%/}/_deploy.php"
DIST="${2:-dist}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

post() { # curl arguments; the answer in $TMP/answer.json; network errors and non-JSON answers are tried again
  local try
  for try in 1 2 3 4 5; do
    if curl -sS --connect-timeout 20 --max-time 180 -X POST "$URL" -H "X-Deploy-Token: ${DEPLOY_TOKEN}" "$@" -o "$TMP/answer.json" \
      && jq -e 'has("ok")' "$TMP/answer.json" >/dev/null 2>&1; then
      jq -e '.ok' "$TMP/answer.json" >/dev/null && return 0
      echo "server: $(jq -r '.error // "refused"' "$TMP/answer.json")" >&2
      return 1
    fi
    echo "no answer (try $try)" >&2
    sleep $((try * 2))
  done
  return 1
}

send() { # path on disk, name on the server
  local file="$1" name="$2" size sha piece offset=0
  size="$(wc -c < "$file" | tr -d ' ')"
  sha="$(sha256sum "$file" | cut -d' ' -f1)"
  post --data-urlencode action=stat --data-urlencode "name=$name"
  if [ "$(jq -r '.sha256 // ""' "$TMP/answer.json")" = "$sha" ]; then echo "same    $name"; return 0; fi
  piece="$(jq -er '.piece' "$TMP/answer.json")"
  while [ "$offset" -lt "$size" ]; do
    tail -c "+$((offset + 1))" "$file" 2>/dev/null | head -c "$piece" > "$TMP/piece.bin" || true
    post -F action=upload -F "name=$name" -F "offset=$offset" -F "size=$size" -F "sha256=$sha" -F "piece=@$TMP/piece.bin;type=application/octet-stream"
    offset=$((offset + $(wc -c < "$TMP/piece.bin")))
  done
  test "$(jq -r '.done' "$TMP/answer.json")" = "true"
  echo "sent    $name ($size bytes)"
}

for f in "$DIST"/upload/_releases/vendor-*.zip "$DIST"/upload/_releases/app-*.zip; do send "$f" "$(basename "$f")"; done
send "$DIST/upload/_deploy.php" _deploy.php
