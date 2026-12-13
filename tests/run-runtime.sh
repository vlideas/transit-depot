#!/bin/sh
# Based on factory/plugin-wp/tests/run-runtime.sh. Isolated temporary mount.
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
TEMP=$(mktemp -d "${TMPDIR:-/tmp}/transit-depot-wp.XXXXXX")
trap 'rm -rf "$TEMP"' EXIT HUP INT TERM
cp -R "$ROOT/plugin" "$TEMP/transit-depot"
cp -R "$ROOT/tests" "$TEMP/transit-depot/tests"
python3 "$ROOT/tests/prepare-baseline.py" "$TEMP/transit-depot/tests"
# Domain suite uses the same relative path in CLI and runtime copies.
mkdir "$TEMP/transit-depot/plugin"
cp -R "$ROOT/plugin/includes" "$TEMP/transit-depot/plugin/includes"
npx --yes @wp-playground/cli@3.1.66 run-blueprint \
 --mount="$TEMP/transit-depot:/wordpress/wp-content/plugins/transit-depot" \
 --blueprint="$TEMP/transit-depot/tests/blueprint.json"
python3 - "$TEMP/transit-depot/runtime-results.json" "$ROOT/asset/runtime-results.json" <<'PY'
import json,sys,shutil
with open(sys.argv[1]) as f: r=json.load(f)
assert r.get('passed')==64 and len(r['cases'])==64,r
shutil.copyfile(sys.argv[1],sys.argv[2])
print(r['domain_output'])
print('PASS',r['passed'],'runtime checks;',r['runtime'])
PY

python3 - "$TEMP/transit-depot/submission-results.json" "$ROOT/asset/submission-results.json" <<'PYTEST'
import json,sys,shutil
with open(sys.argv[1]) as f: r=json.load(f)
assert r.get('passed')==18 and len(r['cases'])==18,r
shutil.copyfile(sys.argv[1],sys.argv[2])
print('PASS',r['passed'],'submission patch checks')
PYTEST
