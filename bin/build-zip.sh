#!/usr/bin/env bash
# Builds creel.zip, the release zip: one top folder, creel/, holding creel's PHP, its blocks,
# layouts and patterns, its built JavaScript, its species list, its images (the placeholder poster)
# and its translation template, and none of the development files.
#
# Run `npm run build` and make languages/creel.pot first. GitHub Actions does both:
#   wp i18n make-pot . languages/creel.pot --exclude=bin,node_modules,src,tests,vendor
#
# License: GPL-2.0-or-later

set -euo pipefail
cd "$(dirname "$0")/.."

# Everything that goes in the zip. Anything not listed here stays out.
release_files=(creel.php uninstall.php includes blocks templates patterns build data images languages readme.txt LICENSE)

if [ -z "$(ls -A build 2> /dev/null)" ]; then
	echo "build/ is missing or empty: run npm run build first." >&2
	exit 1
fi
if [ ! -f languages/creel.pot ]; then
	echo "languages/creel.pot is missing: make the translation template first." >&2
	exit 1
fi

stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

mkdir "$stage/creel"
cp -R "${release_files[@]}" "$stage/creel/"

rm -f creel.zip
(cd "$stage" && zip -qr - creel) > creel.zip
echo "Built creel.zip"
