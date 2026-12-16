#!/usr/bin/env bash
# Image references that differ from the file name only in letter case still render
# (docs_factory/gendocs/lua_filters/place-image.lua). Needs a case-sensitive file system and
# pandoc 2.19+, so it skips on a Mac and runs on the server, for example:
#
#   docker compose -f docker-compose.prod.yml exec -T -u www-data web bash docs_factory/tests/image_case_test.sh
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
FILTER="$REPO/docs_factory/gendocs/lua_filters/place-image.lua"
SANDBOX="$(mktemp -d)"
trap 'rm -rf "$SANDBOX"' EXIT
pass=0
ok() { echo "PASS $1"; pass=$((pass + 1)); }
fail() { echo "FAIL $1" >&2; exit 1; }

touch "$SANDBOX/CaseProbe"
if [[ -e "$SANDBOX/caseprobe" ]]; then
    echo "SKIP: this file system ignores letter case, so there is nothing to forgive here"
    exit 0
fi
if ! pandoc lua -e 'assert(pandoc.system.list_directory)' >/dev/null 2>&1 \
    && ! echo '' | pandoc -f markdown -t plain --lua-filter <(echo 'assert(pandoc.system.list_directory)') >/dev/null 2>&1; then
    echo "SKIP: this pandoc cannot list folders from a filter"
    exit 0
fi

cd "$SANDBOX"
mkdir images-md
# A 1x1 PNG
printf '\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82' > images-md/Logo-CAI.png
cp images-md/Logo-CAI.png "images-md/Election Materials.png"

render() { pandoc -f markdown -t html --lua-filter "$FILTER" 2>"$SANDBOX/stderr"; }

out=$(echo '![](images-md/logo-cai.png)' | render) || fail 'a reference differing only in case renders'
grep -q 'images-md/Logo-CAI.png' <<<"$out" || fail 'the image uses the file name as it exists'
ok 'a reference differing only in case renders, using the real file name'
grep -q "letter case differs" "$SANDBOX/stderr" || fail 'a note is left in the debug output'
ok 'a note is left in the debug output'

out=$(echo '![](images-md/election%20materials.png)' | render) || fail 'escaped spaces handled'
grep -q 'images-md/Election%20Materials.png' <<<"$out" || fail 'escaped spaces kept'
ok 'names with escaped spaces are matched and keep their escaping'

out=$(echo '![](images-md/Logo-CAI.png)' | render) || fail 'exact reference renders'
! grep -q "letter case differs" "$SANDBOX/stderr" || fail 'no note when the name matches exactly'
ok 'exact references are untouched'

cp images-md/Logo-CAI.png images-md/logo-Cai.png
if echo '![](images-md/LOGO-cai.png)' | render >/dev/null; then fail 'ambiguous reference still reported'; fi
grep -q 'Missing image file' "$SANDBOX/stderr" || fail 'ambiguous reference still reported'
ok 'two files differing only in case are not guessed between; the image is reported missing'

if echo '![](images-md/absent.png)' | render >/dev/null; then fail 'missing image still reported'; fi
ok 'a truly missing image is still reported'

echo "$pass passed"
