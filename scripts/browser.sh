#!/usr/bin/env bash
set -euo pipefail
: "${RLIC_WP_PATH:?Set the path to the disposable WordPress installation}"
: "${RLIC_TEST_DISPOSABLE:?Set RLIC_TEST_DISPOSABLE=1}"
[[ "$RLIC_TEST_DISPOSABLE" == 1 ]]
mkdir -p .local output/playwright
if command -v wp >/dev/null 2>&1; then RLIC_WP_CLI=(wp); else RLIC_WP_CLI=(php .local/wp-cli.phar); fi
"${RLIC_WP_CLI[@]}" eval-file tests/browser-fixture.php --path="$RLIC_WP_PATH" > .local/browser-fixture.json
"${RLIC_WP_CLI[@]}" rlic process --path="$RLIC_WP_PATH" --limit=5000 --seconds=60 > .local/browser-index.json
python3 - <<'PY'
from pathlib import Path
import json
fixture = json.loads(Path('.local/browser-fixture.json').read_text())
assert set(fixture) == {'source', 'related', 'manual'}
assert all(isinstance(value, int) and value > 0 for value in fixture.values())
for name in ['browser-smoke', 'browser-inline']:
    Path('.local/' + name + '.js').write_text(Path('tests/' + name + '.js').read_text().replace('__FIXTURE__', json.dumps(fixture)))
PY
npx --no-install playwright-cli --session rlic-acceptance open http://127.0.0.1:18892/wp-login.php --browser chromium
trap 'npx --no-install playwright-cli --session rlic-acceptance close' EXIT
if ! npx --no-install playwright-cli --session rlic-acceptance --raw run-code "$(cat .local/browser-smoke.js)" > output/playwright/result-editor.json; then
  if command -v wp >/dev/null 2>&1; then wp rlic status --path="$RLIC_WP_PATH" > output/playwright/background-status.json; else php .local/wp-cli.phar rlic status --path="$RLIC_WP_PATH" > output/playwright/background-status.json; fi
  cat output/playwright/result-editor.json
  exit 1
fi
python3 - <<'PY'
import json
r=json.load(open('output/playwright/result-editor.json'));assert r['passed'] and r['errors']==[] and r['next']=='background-placement',r
PY
# Exercise the documented real background worker between editor and reader phases.
# Keep the original37.5s overall budget:37s worker readiness,500ms static reader assertion.
RLIC_BACKGROUND_DEADLINE=$((SECONDS + 37))
while (( SECONDS < RLIC_BACKGROUND_DEADLINE )); do
  RLIC_REMAINING=$((RLIC_BACKGROUND_DEADLINE - SECONDS))
  if (( RLIC_REMAINING > 8 )); then RLIC_REMAINING=8; fi
  "${RLIC_WP_CLI[@]}" rlic process --path="$RLIC_WP_PATH" --limit=5000 --seconds="$RLIC_REMAINING" > output/playwright/context-worker.json
  if python3 - <<'PY'
import json,sys
r=json.load(open('output/playwright/context-worker.json'))
sys.exit(0 if not any(r['jobs'][key] for key in ['pending','running','failed']) and not r['scanning'] else 1)
PY
  then break; fi
  sleep 1
done
python3 - <<'PY'
import json
r=json.load(open('output/playwright/context-worker.json'));assert not any(r['jobs'][k] for k in ['pending','running','failed']) and not r['scanning'],r
PY
if ! npx --no-install playwright-cli --session rlic-acceptance --raw run-code "$(cat .local/browser-inline.js)" > output/playwright/result-inline.json; then
  cat output/playwright/result-inline.json
  exit 1
fi
python3 - <<'PY'
import json
editor=json.load(open('output/playwright/result-editor.json'));inline=json.load(open('output/playwright/result-inline.json'))
assert inline['passed'] and inline['errors']==[],inline
result={'passed':True,'flows':editor['flows']+inline['flows'],'errors':[]}
json.dump(result,open('output/playwright/result.json','w'),indent=2)
print('Browser acceptance passed:', ', '.join(result['flows']))
PY
