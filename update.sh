#!/bin/bash
# 19IO Panel — update script. Run INSIDE the installed app directory.
# Pulls the latest code from git (if this install is a git checkout),
# checks PHP syntax, and keeps config.php, storage/ and templates untouched.
set -e
cd "$(dirname "$0")"
if [ -d .git ]; then
  git pull --ff-only
else
  echo "Not a git checkout — update by uploading the new release files instead (never overwrite config.php or storage/)."
  exit 0
fi
echo "Checking PHP syntax..."
FAIL=0
while IFS= read -r -d '' f; do
  php -l "$f" >/dev/null || FAIL=1
done < <(find . -name '*.php' -not -path './vendor/*' -print0)
[ "$FAIL" -eq 0 ] || { echo "php -l FAILED — fix the errors before using the panel."; exit 1; }
echo "Update OK. No database migration is needed for this release."
