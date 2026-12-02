#!/bin/bash
# Run the end-to-end journeys: seed the WordPress stand-in, start it, click
# through every journey in a real browser, then stop it. Exits non-zero if any
# check fails or PHP hit a fatal error.
#
#   bash tests/e2e/run.sh            (needs php 8+, node and playwright)
#   GB_E2E_SHOTS=/some/dir bash tests/e2e/run.sh   to keep screenshots
set -u
HERE="$(cd "$(dirname "$0")" && pwd)"
export GB_E2E_PORT="${GB_E2E_PORT:-8765}"
export GB_E2E_DIR="$(mktemp -d "${TMPDIR:-/tmp}/gb-e2e.XXXXXX")"
cd "$HERE" || exit 1

php seed.php > "$GB_E2E_DIR/seed.log" || { echo "Seeding failed"; cat "$GB_E2E_DIR/seed.log"; exit 1; }
php -S "127.0.0.1:$GB_E2E_PORT" router.php > "$GB_E2E_DIR/server.log" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null' EXIT
for i in $(seq 1 50); do
  curl -s -o /dev/null "http://127.0.0.1:$GB_E2E_PORT/register/" && break
  sleep 0.2
done

node "$HERE/run.js"
STATUS=$?

if [ -f "$GB_E2E_DIR/php-errors.log" ] && grep -q "PHP Fatal" "$GB_E2E_DIR/php-errors.log"; then
  echo "FAIL  PHP fatal errors:"
  grep "PHP Fatal" "$GB_E2E_DIR/php-errors.log" | head -20
  STATUS=1
fi
exit $STATUS
