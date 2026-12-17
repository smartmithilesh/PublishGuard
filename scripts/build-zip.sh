#!/usr/bin/env bash
# Build the Free candidate ZIP: dist/publishguard-<version>.zip with a single
# publishguard/ root. Only files from plugins/publishguard/ that git tracks
# (no dotfiles, tests, vendor or node_modules). Entries are sorted and dated
# from the last commit, so the same commit always gives the same bytes.
# Prints the SHA-256 and the file list. Does not touch WordPress.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
if [ -n "$(git status --porcelain -- plugins/publishguard)" ]; then
	echo "plugins/publishguard has uncommitted changes; commit first so the ZIP matches a commit." >&2
	exit 2
fi
version="$(sed -n "s/^const VERSION *= *'\([^']*\)';/\1/p" plugins/publishguard/publishguard.php)"
[ -n "$version" ] || { echo "VERSION constant not found" >&2; exit 2; }
mkdir -p dist
out="dist/publishguard-${version}.zip"
epoch="$(git log -1 --format=%ct -- plugins/publishguard)"
git ls-files -z -- plugins/publishguard | python3 -c '
import sys, zipfile, time, os
out, epoch = sys.argv[1], int(sys.argv[2])
files = sorted(f for f in sys.stdin.read().split("\0") if f)
stamp = time.gmtime(epoch)[:6]
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for f in files:
        rel = f[len("plugins/"):]
        if any(part.startswith(".") for part in rel.split("/")):
            continue
        info = zipfile.ZipInfo(rel, date_time=stamp)
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o644 << 16
        with open(f, "rb") as fh:
            z.writestr(info, fh.read())
' "$out" "$epoch"
sha256sum "$out"
python3 -c 'import sys, zipfile; z = zipfile.ZipFile(sys.argv[1]); n = z.namelist(); print(len(n), "files,", sum(i.file_size for i in z.infolist()), "bytes uncompressed"); [print("  " + x) for x in n]' "$out"
