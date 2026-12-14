#!/bin/sh
# Same Playground sandbox: released candidate, original suites, patch tests and PCP 2.2.0.
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
TEMP=$(mktemp -d "${TMPDIR:-/tmp}/transit-depot-submission.XXXXXX")
trap 'rm -rf "$TEMP"' EXIT HUP INT TERM
python3 - "$ROOT" "$TEMP" <<'PY'
import io,shutil,sys,urllib.request,zipfile
from pathlib import Path
root,temp=map(Path,sys.argv[1:])
with zipfile.ZipFile(root/'asset/transit-depot-0.3.1.zip') as archive:
    source={n: (root/n).read_bytes() for n in ['LICENSE', 'assets/app.css', 'includes/class-app.php', 'includes/class-exchange.php', 'includes/class-i18n.php', 'includes/class-ledger.php', 'includes/class-store.php', 'readme.txt', 'transit-depot.php']}
    packaged={n.removeprefix('transit-depot/'):archive.read(n) for n in archive.namelist() if not n.endswith('/')}
    assert source==packaged,'Candidate ZIP differs from current source'
    archive.extractall(temp/'plugins')
zipfile.ZipFile(io.BytesIO(urllib.request.urlopen('https://downloads.wordpress.org/plugin/plugin-check.2.2.0.zip').read())).extractall(temp/'plugins')
shutil.copytree(root/'tests',temp/'plugins/transit-depot/tests')
PY
python3 "$ROOT/tests/prepare-baseline.py" "$TEMP/plugins/transit-depot/tests"
npx --yes @wp-playground/cli@3.1.66 run-blueprint \
 --mount="$TEMP/plugins/transit-depot:/wordpress/wp-content/plugins/transit-depot" \
 --mount="$TEMP/plugins/plugin-check:/wordpress/wp-content/plugins/plugin-check" \
 --mount="$TEMP:/qa" --blueprint="$ROOT/tests/pcp-blueprint.json"
python3 - "$TEMP" "$ROOT/asset" <<'PY'
import json,sys,shutil
from pathlib import Path
temp,out=map(Path,sys.argv[1:])
for f in ['runtime-failure.json','failure.json']:
    assert not (temp/f).exists(),(temp/f).read_text() if (temp/f).exists() else ''
r=json.loads((temp/'runtime-results.json').read_text())
s=json.loads((temp/'submission-results.json').read_text())
c=json.loads((temp/'coverage.json').read_text())
p=json.loads((temp/'result.json').read_text())
# Preserve official raw findings before checking the expected clean result.
(out/'pcp-results.json').write_text(json.dumps(dict(coverage=c,**p),indent=2)+'\n')
shutil.copyfile(temp/'runtime-results.json',out/'runtime-results.json')
shutil.copyfile(temp/'submission-results.json',out/'submission-results.json')
assert r.get('passed')==64 and len(r['cases'])==64,r
assert '32 checks passed' in r['domain_output'],r['domain_output']
assert s.get('passed')==18 and len(s['cases'])==18,s
assert len(c['checks'])==36,c
assert not p['errors'] and not p['warnings'],p
print('PASS: 32 domain, 64 runtime, 18 patch; PCP 2.2.0: 36 checks, 0 errors, 0 warnings; '+r['runtime'])
PY
