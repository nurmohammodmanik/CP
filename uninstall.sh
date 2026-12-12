#!/bin/bash
# 19IO Panel — uninstall script.
# Run from the PARENT directory of the panel install (the folder that holds
# panel-combined/). It removes the panel app files + its SQLite database.
# It does NOT delete the panel home (/home/19io by default) or any website
# files — those are your users' files. Delete them by hand if you really
# want them gone. It does NOT touch Hestia or any other panel.
set -e
APP_DIR="$(cd "$(dirname "$0")" && pwd)"
echo "This will DELETE the 19IO Panel app at: $APP_DIR"
echo "Website files under the panel home are NOT touched."
if [ "$1" != "--force" ]; then
  read -r -p "Type DELETE to confirm: " CONFIRM
  [ "$CONFIRM" = "DELETE" ] || { echo "Aborted."; exit 1; }
fi
rm -rf "$APP_DIR"
echo "19IO Panel uninstalled."
