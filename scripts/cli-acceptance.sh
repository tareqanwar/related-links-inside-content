#!/usr/bin/env bash
set -euo pipefail
: "${RLIC_WP_PATH:?Disposable WordPress path required}"
[[ "${RLIC_TEST_DISPOSABLE:-}" == 1 ]]
if command -v wp >/dev/null 2>&1; then RLIC_WP_CLI=(wp); else RLIC_WP_CLI=(php .local/wp-cli.phar); fi
mkdir -p output/cli
"${RLIC_WP_CLI[@]}" eval-file tests/cli-fixture.php --path="$RLIC_WP_PATH" > output/cli/fixture.json
"${RLIC_WP_CLI[@]}" rlic process --path="$RLIC_WP_PATH" --limit=5000 --seconds=60 > output/cli/process.json
"${RLIC_WP_CLI[@]}" rlic labels --path="$RLIC_WP_PATH" > output/cli/labels.json
"${RLIC_WP_CLI[@]}" rlic evaluate --path="$RLIC_WP_PATH" --file="$PWD/output/cli/labels.json" > output/cli/evaluation.json
python3 - <<'PY'
import json
f=json.load(open('output/cli/fixture.json')); labels=json.load(open('output/cli/labels.json')); result=json.load(open('output/cli/evaluation.json'))
query=next(q for q in labels['queries'] if q['source']==f['source'])
assert query['grades']=={str(f['target']):3},query
assert result['queries']>=1 and result['results'][labels['queries'].index(query)]['ndcg']==1,result
json.dump({'queries':[{'source':f['source'],'grades':{str(f['target']):4}}]},open('output/cli/invalid.json','w'))
print('CLI export/evaluate round-trip passed')
PY
if "${RLIC_WP_CLI[@]}" rlic evaluate --path="$RLIC_WP_PATH" --file="$PWD/output/cli/invalid.json" > output/cli/rejected.txt 2>&1; then
  exit 1
fi
"${RLIC_WP_CLI[@]}" eval 'foreach ((array) get_option("rlic_cli_fixture", []) as $id) { wp_delete_post((int) $id, true); } delete_option("rlic_cli_fixture");' --path="$RLIC_WP_PATH"
"${RLIC_WP_CLI[@]}" rlic process --path="$RLIC_WP_PATH" --limit=5000 --seconds=60 > output/cli/cleanup.json
python3 - <<'PY'
import json
r=json.load(open('output/cli/cleanup.json'));assert r['jobs']['failed']==0 and r['jobs']['pending']==0 and r['jobs']['running']==0,r
PY
