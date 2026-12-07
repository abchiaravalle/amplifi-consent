#!/usr/bin/env bash
# Build dist/amplifi-consent.zip and dist/update.json from the working tree.
# Usage: scripts/build.sh            (version read from the plugin header)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' amplifi-consent.php | tr -d '\r' | head -1)"
CONST="$(sed -n "s/^define( 'ACCONSENT_VERSION', '\([^']*\)' );/\1/p" amplifi-consent.php | head -1)"
STABLE="$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt | tr -d '\r' | head -1)"
REQ_WP="$(sed -n 's/^ \* Requires at least:[[:space:]]*//p' amplifi-consent.php | head -1)"
REQ_PHP="$(sed -n 's/^ \* Requires PHP:[[:space:]]*//p' amplifi-consent.php | head -1)"
TESTED="$(sed -n 's/^Tested up to:[[:space:]]*//p' readme.txt | tr -d '\r' | head -1)"

[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "bad Version header: '$VERSION'" >&2; exit 1; }
[[ "$VERSION" == "$CONST" ]]  || { echo "Version header $VERSION != ACCONSENT_VERSION $CONST" >&2; exit 1; }
[[ "$VERSION" == "$STABLE" ]] || { echo "Version header $VERSION != readme Stable tag $STABLE" >&2; exit 1; }

if command -v php >/dev/null 2>&1; then
	find . -name '*.php' -not -path './dist/*' -not -path './tests/*' -print0 | xargs -0 -n1 php -l >/dev/null
fi

rm -rf dist
mkdir -p dist/amplifi-consent
cp -R amplifi-consent.php uninstall.php readme.txt LICENSE includes assets languages dist/amplifi-consent/
( cd dist && zip -qr -X amplifi-consent.zip amplifi-consent )
rm -rf dist/amplifi-consent

python3 - "$VERSION" "$REQ_WP" "$REQ_PHP" "$TESTED" > dist/update.json <<'PY'
import json, sys, datetime
v, wp, php, tested = sys.argv[1:5]
print(json.dumps({
    "name": "amplifi.consent",
    "slug": "amplifi-consent",
    "version": v,
    "package": f"https://github.com/abchiaravalle/amplifi-consent/releases/download/v{v}/amplifi-consent.zip",
    "requires": wp,
    "requires_php": php,
    "tested": tested,
    "published": datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%d %H:%M:%S UTC"),
}, indent=2))
PY

echo "built v$VERSION"
ls -la dist
