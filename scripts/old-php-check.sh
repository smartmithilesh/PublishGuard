#!/usr/bin/env bash
# PHP versions below the plugin's minimum (8.2): the main file and uninstall.php
# must parse, and uninstalling must not fatal (WordPress would then refuse to
# delete the plugin). Uses whichever of php7.2 ... php8.1 are installed.
# Writes nothing: the uninstall run is inside a rolled-back transaction.
set -u
root="$(cd "$(dirname "$0")/.." && pwd)"
wp="${WP_ROOT:-/opt/lampp/htdocs/wordpress}"
plugin="$root/plugins/publishguard"
status=0
found=0
for v in 7.2 7.3 7.4 8.0 8.1; do
	bin="$(command -v "php$v" || true)"
	[ -n "$bin" ] || continue
	found=1
	for f in publishguard.php uninstall.php; do
		if ! "$bin" -l "$plugin/$f" >/dev/null 2>&1; then echo "php$v: $f does not parse"; status=1; fi
	done
	for mode in default optin; do
		out="$("$bin" "$root/tests/compat/uninstall-old-php.php" "$wp" "$mode" 2>&1 | grep -v -i 'deprecated' | tail -1)"
		rc=${PIPESTATUS[0]}
		echo "php$v uninstall ($mode): $out"
		[ "$rc" -eq 0 ] || status=1
	done
done
[ "$found" -eq 1 ] || { echo "No PHP below 8.2 found (php7.2 ... php8.1); nothing checked."; exit 2; }
exit $status
