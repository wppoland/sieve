#!/usr/bin/env bash
# Build the WooCommerce Marketplace package of the free Sieve.
#
# existing-checked: sieve-pro/scripts/build-woo.sh - it strips licence code a free
# plugin does not have and builds from source; this one starts from the package
# already published on WordPress.org (built assets, .distignore applied), so the
# Woo copy is byte for byte the reviewed wp.org code apart from the links below.
#
# Woo lists a freemium product as two submissions (free and paid). Links that sell
# outside the Marketplace go: the upgrade button points at the Sieve PRO listing on
# WooCommerce.com, Plugin URI at the free listing. The privacy notice link stays.
#
# Usage: scripts/build-woo.sh
#   WOO_PRODUCT_URL  Plugin URI. Default https://woocommerce.com/products/sieve/
#   WOO_PRO_URL      upgrade button target. Default https://woocommerce.com/products/sieve-pro/
# Output: /tmp/woo/sieve-<version>.zip
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/sieve.php" | tr -d '\r')"
export WOO_PRODUCT_URL="${WOO_PRODUCT_URL:-https://woocommerce.com/products/sieve/}"
export WOO_PRO_URL="${WOO_PRO_URL:-https://woocommerce.com/products/sieve-pro/}"
OUT=/tmp/woo
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

curl -fsSL -o "$WORK/wporg.zip" "https://downloads.wordpress.org/plugin/sieve.$VERSION.zip"
unzip -q "$WORK/wporg.zip" -d "$WORK"
STAGE="$WORK/sieve"
cp -R "$ROOT/woo/." "$STAGE/"

python3 - "$STAGE" "$VERSION" <<'PY'
import os, re, sys

stage, version = sys.argv[1], sys.argv[2]
url, pro = os.environ['WOO_PRODUCT_URL'], os.environ['WOO_PRO_URL']
SELLS = re.compile(r'freemius|plogins\.com(?!/[a-z0-9-]+/privacy/)|wp ?desk|wpdesk', re.I)

def fail(msg):
    sys.exit('build-woo: ' + msg)

def edit(rel, fn):
    p = os.path.join(stage, rel)
    old = open(p, encoding='utf-8').read()
    new = fn(old)
    if new == old:
        fail('nothing changed in ' + rel)
    open(p, 'w', encoding='utf-8').write(new)

edit('sieve.php', lambda t: re.sub(r'^( \* Plugin URI:\s*)\S+', lambda m: m.group(1) + url, t, count=1, flags=re.M))

# The Plugin URI string sits in the template after the header.
lang = os.path.join(stage, 'languages')
for name in os.listdir(lang) if os.path.isdir(lang) else []:
    if name.endswith(('.po', '.pot')):
        p = os.path.join(lang, name)
        open(p, 'w', encoding='utf-8').write(open(p, encoding='utf-8').read().replace('https://plogins.com/sieve/', url))

def upsell(t):
    t = t.replace("'https://plogins.com/sieve-pro/pricing/'", repr(pro))
    t = re.sub(r"'campaign'\s*=>\s*'[^']*'", "'campaign'   => ''", t)
    t = re.sub(r"'locales'\s*=>\s*\[[^\]]*\]", "'locales'    => []", t)
    return re.sub(r'^ \* PRO upsell content, generated from the plogins\.com registry', ' * PRO upsell content, generated from the plugin registry', t, flags=re.M)
edit('config/pro-upsell.php', upsell)

# Locale rewrite and campaign tags are off (empty lists above); only the literals remain.
edit('src/Admin/ProUpsell.php', lambda t: t.replace('https://plogins.com/sieve-pro/pricing/', pro)
     .replace("'#^https://plogins\\.com/#', 'https://plogins.com/'", "'#^https://woocommerce\\.com/#', 'https://woocommerce.com/'")
     .replace('when plogins.com publishes one', 'when the store publishes one'))

path = os.path.join(stage, 'readme.txt')
readme = open(path, encoding='utf-8').read().split('== Changelog ==')[0].rstrip() + '\n'
kept = []
for line in readme.split('\n'):
    if re.search(r'github\.com/\S+/(issues|discussions)', line):
        continue
    if not SELLS.search(line):
        kept.append(line)
    elif not re.match(r'\s*(\*|\d+\.|=)', line):
        kept.append(' '.join(s for s in re.split(r'(?<=[.!?])\s+', line) if not SELLS.search(s)))
readme = re.sub(r'\n{3,}', '\n\n', '\n'.join(kept))
if not re.search(rf'^Stable tag:\s*{re.escape(version)}\s*$', readme, re.M):
    fail('readme.txt Stable tag differs from Version ' + version)
open(path, 'w', encoding='utf-8').write(readme)

top = re.search(r'^\d{4}-\d{2}-\d{2} - version (\S+)', open(os.path.join(stage, 'changelog.txt')).read(), re.M)
if not top or top.group(1) != version:
    fail('woo/changelog.txt top entry must be version ' + version)
PY

if leak="$(python3 - "$STAGE" <<'LEAK'
import os, re, sys
pat = re.compile(r'freemius|plogins\.com(?!/[a-z0-9-]+/privacy/)|wp ?desk|wpdesk', re.I)
for root, _, files in os.walk(sys.argv[1]):
    for f in files:
        p = os.path.join(root, f)
        if pat.search(open(p, encoding='utf-8', errors='ignore').read()):
            print(p)
LEAK
)" && [ -n "$leak" ]; then
    echo "build-woo: still sells outside Woo:" >&2
    echo "$leak" >&2
    exit 1
fi

mkdir -p "$OUT"
ZIP="$OUT/sieve-$VERSION.zip"
rm -f "$ZIP"
(cd "$WORK" && zip -qr "$ZIP" sieve)
echo "Built $ZIP"
