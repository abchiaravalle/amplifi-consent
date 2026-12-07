#!/usr/bin/env bash
# Publish a release of amplifi.consent.
#
#   scripts/release.sh            stable release of the version in the header
#   scripts/release.sh --pre      prerelease (sites are NOT offered it)
#
# A stable release is offered to every site running the standalone plugin
# within about 6 hours. Bump the version first (header, ACCONSENT_VERSION,
# readme Stable tag + changelog), commit, push, then run this.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
REPO="abchiaravalle/amplifi-consent"
PRE=""
[[ "${1:-}" == "--pre" ]] && PRE="--prerelease"

[[ -z "$(git status --porcelain)" ]] || { echo "working tree not clean; commit first" >&2; exit 1; }
git fetch -q origin
[[ "$(git rev-parse HEAD)" == "$(git rev-parse origin/main)" ]] || { echo "HEAD is not origin/main; push first" >&2; exit 1; }

scripts/build.sh
VERSION="$(python3 -c 'import json;print(json.load(open("dist/update.json"))["version"])')"
TAG="v$VERSION"
git rev-parse -q --verify "refs/tags/$TAG" >/dev/null && { echo "tag $TAG already exists" >&2; exit 1; }

NOTES="$(python3 - "$VERSION" <<'PY'
import re, sys
v = sys.argv[1]
t = open("readme.txt").read()
m = re.search(r"^= " + re.escape(v) + r" =\n(.*?)(?=^= |\Z)", t, re.S | re.M)
print(m.group(1).strip() if m else f"amplifi.consent {v}")
PY
)"

# Put the release notes into update.json so the "View details" popup shows them.
python3 - "$NOTES" <<'PY'
import json, sys, html
d = json.load(open("dist/update.json"))
items = [l[2:].strip() for l in sys.argv[1].replace("\n  ", " ").splitlines() if l.startswith("* ")]
d["changelog"] = "<ul>" + "".join(f"<li>{html.escape(i)}</li>" for i in items) + "</ul>"
json.dump(d, open("dist/update.json", "w"), indent=2)
PY

git tag -a "$TAG" -m "amplifi.consent $TAG"
git push origin "$TAG"
gh release create "$TAG" -R "$REPO" --title "amplifi.consent $TAG" --notes "$NOTES" $PRE \
	dist/amplifi-consent.zip dist/update.json
echo "released $TAG ${PRE:-(stable)}"
