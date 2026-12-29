#!/usr/bin/env bash
set -euo pipefail
: "${RLIC_WP_PATH:?Set the path to the disposable WordPress installation}"
: "${RLIC_TEST_DISPOSABLE:?Set RLIC_TEST_DISPOSABLE=1}"
[[ "$RLIC_TEST_DISPOSABLE" == 1 ]]
mkdir -p .local output/playwright
if command -v wp >/dev/null 2>&1; then
  wp eval-file tests/browser-fixture.php --path="$RLIC_WP_PATH" > .local/browser-fixture.json
else
  php .local/wp-cli.phar eval-file tests/browser-fixture.php --path="$RLIC_WP_PATH" > .local/browser-fixture.json
fi
if command -v wp >/dev/null 2>&1; then
  wp rlic process --path="$RLIC_WP_PATH" --limit=5000 --seconds=60 > .local/browser-index.json
else
  php .local/wp-cli.phar rlic process --path="$RLIC_WP_PATH" --limit=5000 --seconds=60 > .local/browser-index.json
fi
python3 - <<'PY'
from pathlib import Path
import json
fixture = json.loads(Path('.local/browser-fixture.json').read_text())
assert set(fixture) == {'source', 'related', 'manual'}
assert all(isinstance(value, int) and value > 0 for value in fixture.values())
Path('.local/browser-smoke.js').write_text(Path('tests/browser-smoke.js').read_text().replace('__FIXTURE__', json.dumps(fixture)))
PY
npx --no-install playwright-cli --session rlic-acceptance open http://127.0.0.1:18892/wp-login.php --browser chromium
trap 'npx --no-install playwright-cli --session rlic-acceptance close' EXIT
if ! npx --no-install playwright-cli --session rlic-acceptance --raw run-code "$(cat .local/browser-smoke.js)" > output/playwright/result.json; then
  if command -v wp >/dev/null 2>&1; then wp rlic status --path="$RLIC_WP_PATH" > output/playwright/background-status.json; else php .local/wp-cli.phar rlic status --path="$RLIC_WP_PATH" > output/playwright/background-status.json; fi
  cat output/playwright/result.json
  exit 1
fi
python3 - <<'PY'
import json
result = json.load(open('output/playwright/result.json'))
assert result.get('passed') is True and result.get('errors') == [], result
print('Browser acceptance passed:', ', '.join(result['flows']))
PY
