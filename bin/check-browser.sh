#!/usr/bin/env bash
# Runs creel's browser tests (tests/browser/) with Playwright against a real site. The install
# script builds the site, unattended, from a creel.zip on a throwaway Debian machine
# (bin/debian-machine.sh), and WP-CLI loads the tests' sample journal into it
# (tests/browser/sample-journal.php). A request may turn the site's ffmpeg off, for the tests of a
# site without it. Playwright runs on this computer and reaches the site at the
# machine's address. Options after the zip go to Playwright, such as --project=PC.
#
#   bin/check-browser.sh <12|13> <creel.zip> [Playwright's options]
#
# It needs Docker, the right to run a privileged container, npm ci's packages and Playwright's
# Chromium (npx playwright install chromium). GitHub Actions runs it on Debian 13, on amd64, with
# the newest WordPress.
#
# License: GPL-2.0-or-later

set -euo pipefail
cd "$(dirname "$0")/.."

# shellcheck source=bin/debian-machine.sh
source bin/debian-machine.sh

debian=${1:?Give the Debian version: 12 or 13.}
zip=${2:?Give the path to creel.zip.}
shift 2

start_machine "$debian" "creel-browser-check-$debian" "$zip"
address=http://$(machine_address "$machine")
run_install_script --yes --zip /root/creel.zip --url "$address"

# A test may run with ffmpeg off (fixtures.js's ffmpeg option): its pages' requests say so in a
# header, for which wp-config.php's CREEL_FFMPEG names no ffmpeg. Every other request has it.
ffmpeg=$(on wp config get CREEL_FFMPEG)
on wp config set CREEL_FFMPEG "'off' === ( \$_SERVER['HTTP_X_CREEL_TESTS_FFMPEG'] ?? '' ) ? '' : '$ffmpeg'" --raw --type=constant

echo "::group::The sample journal"
# Somewhere www-data, whom WP-CLI runs as, reads the loader.
docker cp tests "$machine:/opt/creel-tests"
on wp eval-file /opt/creel-tests/browser/sample-journal.php /srv/creel/tmp/sample-journal.json
journal=$(on cat /srv/creel/tmp/sample-journal.json)
echo "$journal"
# The files photo import uploads, a folder for each device, which Playwright picks from here.
import_samples=$(mktemp -d)
docker cp "$machine:/srv/creel/tmp/import-samples/." "$import_samples"
echo "::endgroup::"

username=$(saved_admin Username)
password=$(saved_admin Password)
WP_BASE_URL=$address WP_USERNAME=$username WP_PASSWORD=$password CREEL_SAMPLE_JOURNAL=$journal \
	CREEL_IMPORT_SAMPLES=$import_samples npx playwright test "$@"
