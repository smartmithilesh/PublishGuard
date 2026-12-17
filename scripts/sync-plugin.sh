#!/usr/bin/env sh
# Copy plugins/publishguard into the local WordPress install for testing.
#
#   scripts/sync-plugin.sh            # copy (rsync --delete inside the plugin folder only)
#   scripts/sync-plugin.sh --dry-run  # show what would change
#
# PUBLISHGUARD_WP_PATH sets the WordPress root (default /opt/lampp/htdocs/wordpress).
#
# A copy is used instead of a symlink on purpose: WordPress' Plugins > Delete
# on a symlinked plugin deletes recursively through the link, which would
# wipe this repository's source. Only wp-content/plugins/publishguard is touched.
set -eu

ROOT=$(cd "$(dirname "$0")/.." && pwd)
WP_PATH="${PUBLISHGUARD_WP_PATH:-/opt/lampp/htdocs/wordpress}"
SRC="$ROOT/plugins/publishguard/"
PLUGINS_DIR="$WP_PATH/wp-content/plugins"
DEST="$PLUGINS_DIR/publishguard"

if [ ! -f "$WP_PATH/wp-load.php" ] || [ ! -d "$PLUGINS_DIR" ]; then
	echo "sync-plugin: not a WordPress root with wp-content/plugins: $WP_PATH" >&2
	exit 1
fi

if [ -L "$DEST" ]; then
	echo "sync-plugin: refusing to write through a symlink: $DEST" >&2
	exit 1
fi

DRY_RUN=""
if [ "${1:-}" = "--dry-run" ]; then
	DRY_RUN="--dry-run"
fi

[ -n "$DRY_RUN" ] || mkdir -p "$DEST"

# World-readable modes: XAMPP's PHP-FPM runs as a different user (daemon).
rsync -a --delete --itemize-changes $DRY_RUN \
	--chmod=D755,F644 \
	--exclude='.DS_Store' \
	"$SRC" "$DEST/"

echo "sync-plugin: ${DRY_RUN:+(dry run) }$SRC -> $DEST"
