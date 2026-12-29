#!/usr/bin/env bash
# Sets creel's version, such as 0.3.0, everywhere it's written: the Version in creel.php's header,
# readme.txt's Stable tag, package.json with package-lock.json, and the release tag in the clone
# and reinstall commands in README.md and install/install.sh's header. The new version must be newer
# than the current one. The Release workflow (.github/workflows/release.yml) runs it.
#
# Usage: bin/set-version.sh <version>
#
# License: GPL-2.0-or-later

set -euo pipefail
cd "$(dirname "$0")/.."

version=${1:-}
if [[ ! $version =~ ^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]; then
	echo "Give a version such as 0.3.0, not \"$version\"." >&2
	exit 1
fi

current=$(sed -n -E 's/^ \* Version: +([^ ]+)$/\1/p' creel.php | tr -d '\r')
newest=$(printf '%s\n%s\n' "$current" "$version" | sort -V | tail -n 1)
if [ "$version" = "$current" ] || [ "$newest" != "$version" ]; then
	echo "$version isn't newer than creel's current version, $current." >&2
	exit 1
fi

sed -i -E "s/^( \* Version: +).*/\1$version/" creel.php
sed -i -E "s/^(Stable tag: ).*/\1$version/" readme.txt
sed -i -E "s/(--branch )v[0-9]+\.[0-9]+\.[0-9]+/\1v$version/g; s/(releases\/download\/)v[0-9]+\.[0-9]+\.[0-9]+/\1v$version/g; s/(in place of )\`v[0-9]+\.[0-9]+\.[0-9]+\`/\1\`v$version\`/g" README.md
sed -i -E "s/(--branch )v[0-9]+\.[0-9]+\.[0-9]+/\1v$version/g; s/(in place of )v[0-9]+\.[0-9]+\.[0-9]+/\1v$version/g" install/install.sh
npm version "$version" --no-git-tag-version > /dev/null

echo "creel's version is now $version."
