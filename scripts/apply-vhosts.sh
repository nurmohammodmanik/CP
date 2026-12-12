#!/bin/bash
# 19IO Panel — apply script (run as ROOT on the VPS).
# Copies the vhost files the panel wrote under storage/vhosts/ into Apache,
# enables them, and reloads Apache. Also installs exported cron files
# (storage/cron/<user>.txt) into each user's crontab.
#
# WARNING: this script needs root because it writes /etc/apache2 and runs
# `systemctl reload apache2` and `crontab -u <user>`. It touches ONLY the
# 19io-* vhost files and the exported cron files — it never touches Hestia
# or any other site. Run it with --check first to see what it would do.
set -e
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
VHOST_SRC="$APP_DIR/storage/vhosts"
CRON_SRC="$APP_DIR/storage/cron"
APACHE_DIR="/etc/apache2/sites-available"

usage() {
  echo "Usage: $0 [--check] [--vhosts-only] [--cron-only]"
  echo "  --check        show what would change, change nothing"
  echo "  --vhosts-only  apply vhosts only, skip cron"
  echo "  --cron-only    install cron files only, skip vhosts"
  exit 0
}
CHECK=0; DO_VHOSTS=1; DO_CRON=1
for a in "$@"; do
  case "$a" in
    --check) CHECK=1 ;;
    --vhosts-only) DO_CRON=0 ;;
    --cron-only) DO_VHOSTS=0 ;;
    -h|--help) usage ;;
    *) echo "Unknown option: $a"; usage ;;
  esac
done

if [ "$CHECK" -eq 0 ] && [ "$(id -u)" -ne 0 ]; then
  echo "ERROR: run this script as root (sudo $0). --check works without root."
  exit 1
fi

# ---------- vhosts ----------
if [ "$DO_VHOSTS" -eq 1 ]; then
  if [ ! -d "$VHOST_SRC" ]; then echo "No storage/vhosts/ directory — nothing to apply."; else
    shopt -s nullglob
    for f in "$VHOST_SRC"/*.conf; do
      name="$(basename "$f" .conf)"
      dest="$APACHE_DIR/19io-$name.conf"
      if [ "$CHECK" -eq 1 ]; then
        if [ -f "$dest" ] && cmp -s "$f" "$dest"; then echo "vhost OK (unchanged): 19io-$name.conf";
        else echo "vhost WOULD APPLY: $f -> $dest"; fi
      else
        cp "$f" "$dest"
        a2ensite "19io-$name.conf" >/dev/null
        echo "vhost applied: 19io-$name.conf"
      fi
    done
    if [ "$CHECK" -eq 0 ]; then
      apache2ctl configtest
      systemctl reload apache2
      echo "Apache reloaded."
      touch "$VHOST_SRC/.applied"
    fi
  fi
fi

# ---------- cron ----------
if [ "$DO_CRON" -eq 1 ]; then
  if [ ! -d "$CRON_SRC" ]; then echo "No storage/cron/ directory — nothing to install."; else
    shopt -s nullglob
    for f in "$CRON_SRC"/*.txt; do
      user="$(basename "$f" .txt)"
      if ! id "$user" >/dev/null 2>&1; then
        echo "cron SKIP: OS user '$user' does not exist yet — create the OS user first, or leave the export for later."
        continue
      fi
      if [ "$CHECK" -eq 1 ]; then echo "cron WOULD INSTALL: $f -> crontab of user $user";
      else
        crontab -u "$user" "$f"
        echo "cron installed for user $user"
      fi
    done
  fi
fi

echo "Done."
