#!/usr/bin/env bash
# Regenerate plugins/publishguard/languages/publishguard.pot from the PHP and
# JavaScript sources with GNU xgettext (no WP-CLI needed). WordPress.org serves
# translations as language packs; the template is for translators and checks.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
plugin="$root/plugins/publishguard"
version="$(sed -n "s/^const VERSION *= *'\([^']*\)';/\1/p" "$plugin/publishguard.php")"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cd "$plugin"
find . -name '*.php' -not -path './assets/build/*' | sort > "$tmp/php.txt"
common=(--from-code=UTF-8 --add-comments=translators: --package-name=PublishGuard --package-version="$version" --msgid-bugs-address=https://github.com/smartmithilesh/PublishGuard/issues --sort-by-file --width=200)
xgettext "${common[@]}" --language=PHP \
	--keyword=__ --keyword=_e --keyword=esc_html__ --keyword=esc_html_e --keyword=esc_attr__ --keyword=esc_attr_e \
	--keyword=_x:1,2c --keyword=esc_html_x:1,2c --keyword=esc_attr_x:1,2c --keyword=_ex:1,2c \
	--keyword=_n:1,2 --keyword=_nx:1,2,4c --keyword=_n_noop:1,2 --keyword=_nx_noop:1,2,3c \
	--files-from="$tmp/php.txt" -o "$tmp/php.pot"
xgettext "${common[@]}" --language=JavaScript --keyword=__ --keyword=_x:1,2c --keyword=_n:1,2 --keyword=_nx:1,2,4c \
	assets/src/*.js -o "$tmp/js.pot"
mkdir -p languages
# Drop strings looked up in WordPress core's text domain on purpose (the
# "tag delimiter" comma, as in core): translating them here would have no effect.
msgcat --use-first --sort-by-file --width=200 "$tmp/php.pot" "$tmp/js.pot" -o "$tmp/all.pot"
msggrep --invert-match --msgctxt --regexp='^tag delimiter$' --sort-by-file --width=200 "$tmp/all.pot" \
	| sed -e 's/^"Content-Type: text\/plain; charset=CHARSET\\n"/"Content-Type: text\/plain; charset=UTF-8\\n"/' \
	      -e '/^"POT-Creation-Date:/d' \
	      -e '1,4d' \
	| { printf '# Translation template for PublishGuard.\n# This file is distributed under the GNU General Public License v2 or later.\n'; cat; } > languages/publishguard.pot
msgfmt --check-format -o /dev/null languages/publishguard.pot
echo "languages/publishguard.pot: $(grep -c '^msgid "' languages/publishguard.pot) entries (including the header)"
