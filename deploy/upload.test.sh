#!/usr/bin/env bash
# deploy/upload.sh against the real deploy/agent.php on PHP's own web server (run by CI).
set -euo pipefail
cd "$(dirname "$0")/.."
T="$(mktemp -d)"; export DEPLOY_TOKEN=test-token
trap 'kill "${PID:-}" 2>/dev/null || true; rm -rf "$T"' EXIT
hash="$(printf '%s' "$DEPLOY_TOKEN" | sha256sum | cut -d' ' -f1)"
mkdir -p "$T/site" "$T/dist/upload/_releases"
sed "s/__TOKEN_HASH__/$hash/" deploy/agent.php > "$T/site/_deploy.php"
php -l "$T/site/_deploy.php"
{ cat "$T/site/_deploy.php"; echo "// next version"; } > "$T/dist/upload/_deploy.php"
head -c 9000001 /dev/urandom > "$T/dist/upload/_releases/vendor-0123456789abcdef.zip"
head -c 1234567 /dev/urandom > "$T/dist/upload/_releases/app-abcdef012345.zip"

php -S 127.0.0.1:8765 -t "$T/site" >"$T/server.log" 2>&1 & PID=$!
for i in $(seq 1 50); do curl -s -o /dev/null http://127.0.0.1:8765/_deploy.php && break; sleep 0.1; done
ask() { curl -s -X POST http://127.0.0.1:8765/_deploy.php -H "X-Deploy-Token: $DEPLOY_TOKEN" "$@"; }

out="$(bash deploy/upload.sh http://127.0.0.1:8765 "$T/dist")"; echo "$out"
[ "$(grep -c '^sent' <<<"$out")" = 3 ]
for f in vendor-0123456789abcdef.zip app-abcdef012345.zip; do cmp "$T/dist/upload/_releases/$f" "$T/site/_releases/$f"; done
cmp "$T/dist/upload/_deploy.php" "$T/site/_deploy.php"
if ls "$T/site/_releases/"*.part 2>/dev/null; then echo "left a .part"; exit 1; fi

out="$(bash deploy/upload.sh http://127.0.0.1:8765 "$T/dist")"
[ "$(grep -c '^same' <<<"$out")" = 3 ]                                        # nothing sent twice

echo hello > "$T/piece"
up() { ask -F action=upload -F "name=$1" -F "offset=$2" -F size=6 -F "sha256=$3" -F "piece=@$T/piece"; }
zero="$(printf '0%.0s' $(seq 1 64))"
up ../index.php 0 "$zero" | jq -e '.ok == false' >/dev/null                   # only our own file names
up index.php 0 "$zero" | jq -e '.ok == false' >/dev/null
up _deploy.php 0 "$zero" | jq -e '.ok == false' >/dev/null                    # a wrong SHA-256 replaces nothing
up app-aaaaaaa.zip 3 "$zero" | jq -e '.ok == false' >/dev/null                # a gap is refused
cmp "$T/dist/upload/_deploy.php" "$T/site/_deploy.php"
[ ! -e "$T/site/index.php" ]
if DEPLOY_TOKEN=wrong bash deploy/upload.sh http://127.0.0.1:8765 "$T/dist" 2>/dev/null; then echo "wrong token accepted"; exit 1; fi
echo "upload ok"
