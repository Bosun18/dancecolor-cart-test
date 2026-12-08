#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PORT="$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $name = stream_socket_get_name($s, false); fclose($s); echo substr(strrchr($name, ":"), 1);')"
LOG="$(mktemp)"
BODY="$(mktemp)"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ]; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  rm -f "$LOG" "$BODY"
}
trap cleanup EXIT

fail() {
  echo "smoke: $*" >&2
  cat "$BODY" >&2 || true
  exit 1
}

php -S "127.0.0.1:$PORT" -t web web/index.php >"$LOG" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 100); do
  if curl -s -o /dev/null "http://127.0.0.1:$PORT/nope"; then
    break
  fi
  sleep 0.1
done

request() {
  local method="$1" path="$2" payload="${3:-}"

  if [ -n "$payload" ]; then
    curl -s -o "$BODY" -w '%{http_code}' -X "$method" \
      -H 'Content-Type: application/json' --data "$payload" \
      "http://127.0.0.1:$PORT$path"
  else
    curl -s -o "$BODY" -w '%{http_code}' -X "$method" "http://127.0.0.1:$PORT$path"
  fi
}

status="$(request POST /api/cart/calculate '{"customer":{"registered":true},"promoCode":"sport5","delivery":{"method":"courier"},"items":[{"productId":"p-whey-900","quantity":1},{"productId":"p-bcaa-300","quantity":1},{"productId":"p-shaker-600","quantity":2}]}')"
[ "$status" = "200" ] || fail "expected 200, got $status"
php -r '$d = json_decode(file_get_contents($argv[1]), true); if (($d["total"] ?? null) !== 3789 || count($d["payments"] ?? []) !== 2) { fwrite(STDERR, "unexpected success payload\n"); exit(1); }' "$BODY" || fail "success payload check failed"

status="$(request POST /api/cart/calculate '{"delivery":{"method":"pickup"},"items":[{"productId":"p-whey-900","quantity":0}]}')"
[ "$status" = "422" ] || fail "expected 422, got $status"
php -r '$d = json_decode(file_get_contents($argv[1]), true); if (($d["error"]["code"] ?? null) !== "validation_failed" || empty($d["error"]["details"])) { fwrite(STDERR, "unexpected error payload\n"); exit(1); }' "$BODY" || fail "error payload check failed"

status="$(request GET /nope)"
[ "$status" = "404" ] || fail "expected 404, got $status"
php -r '$d = json_decode(file_get_contents($argv[1]), true); if (($d["error"]["code"] ?? null) !== "not_found") { exit(1); }' "$BODY" || fail "404 payload check failed"

content_type="$(curl -s -o /dev/null -w '%{content_type}' "http://127.0.0.1:$PORT/nope")"
case "$content_type" in
  application/json*) ;;
  *) fail "unexpected content type: $content_type" ;;
esac

echo "smoke: OK"
