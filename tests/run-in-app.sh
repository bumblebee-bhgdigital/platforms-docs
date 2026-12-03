#!/usr/bin/env bash
# Führt Docs-Tests in der Verifikations-App (/app) aus, isoliert über sqlite :memory: (nie Live-DB):
# Testdateien in einen eigenen Unterordner kopieren, Provider-Cache ins Temp-Verzeichnis, danach aufräumen.
# Aufruf: tests/run-in-app.sh tests/Feature/XyzTest.php [weitere …]   (Harness wird automatisch mitkopiert)
set -euo pipefail
MODULE="$(cd "$(dirname "$0")/.." && pwd)"
APP="${APP_PATH:-/app}"
RUN="docs_$$_$RANDOM"
TMP="$(mktemp -d)"
DEST="$APP/tests/Feature/$RUN"
mkdir -p "$DEST"
trap 'rm -rf "$DEST" "$TMP"' EXIT
cp "$MODULE/tests/Feature/DocsTestHarness.php" "$DEST/"
for f in "$@"; do cp "$MODULE/$f" "$DEST/"; done
cd "$APP"
APP_ENV=testing APP_PACKAGES_CACHE="$TMP/packages.php" APP_SERVICES_CACHE="$TMP/services.php" \
DOCS_MODULE_PATH="$MODULE" DB_CONNECTION=sqlite DB_DATABASE=:memory: \
  php -d memory_limit=2G vendor/bin/phpunit "tests/Feature/$RUN" 2>&1 | tail -60
