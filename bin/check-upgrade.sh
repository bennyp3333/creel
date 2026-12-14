#!/usr/bin/env bash
# Checks that a journal made with creel's last release upgrades to a new build, as an angler's site
# does when they update. It installs WordPress with the last release's zip and loads a sample
# journal with that release's own loader (made-up catches, fake GPS). Then it updates creel from the
# new zip, loads a page and runs WP-Cron until creel has upgraded the journal, and checks the data
# and pages with the new build's checker. The loader and checker are in tests/upgrade/.
#
# Usage: bin/check-upgrade.sh <last release's creel.zip> <last release's source folder> <new creel.zip>
#
# Needs WP-CLI (wp), PHP with mysqli, gd and exif, curl, and an empty MySQL or MariaDB database
# named by DB_NAME, DB_USER, DB_PASSWORD and DB_HOST. The site is made in a temporary folder and
# served at http://127.0.0.1:$PORT (8889 unless set) while the check runs. GitHub Actions runs it
# in the "Upgrade from the last release" job.
#
# License: GPL-2.0-or-later

set -euo pipefail

if [ "$#" -ne 3 ]; then
	echo "Usage: $0 <last release's creel.zip> <last release's source folder> <new creel.zip>" >&2
	exit 2
fi
: "${DB_NAME:?Set DB_NAME, DB_USER, DB_PASSWORD and DB_HOST to an empty database.}"
: "${DB_USER:?Set DB_USER.}" "${DB_PASSWORD:?Set DB_PASSWORD.}" "${DB_HOST:?Set DB_HOST.}"

last_zip=$(realpath "$1")
last_source=$(realpath "$2")
new_zip=$(realpath "$3")
checks=$(cd "$(dirname "$0")/../tests/upgrade" && pwd)
port=${PORT:-8889}
url="http://127.0.0.1:$port"
site=$(mktemp -d)
server=

finish() {
	status=$?
	if [ "$status" -ne 0 ] && [ -s "$site/server.log" ]; then
		echo "The PHP server's log:" >&2
		cat "$site/server.log" >&2
	fi
	if [ -n "$server" ]; then
		kill "$server" 2> /dev/null || true
	fi
	rm -rf "$site"
}
trap finish EXIT

# WP-CLI on the check's site.
site_wp() {
	wp --path="$site/wordpress" "$@"
}

echo "Setting up a WordPress site..."
wp core download --path="$site/wordpress" --quiet
site_wp config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASSWORD" --dbhost="$DB_HOST" --skip-check --quiet
# WP-Cron runs only when this script runs it, so the upgrade's background batches run below.
site_wp config set DISABLE_WP_CRON true --raw --quiet
site_wp core install --url="$url" --title="creel upgrade check" --admin_user=angler \
	--admin_password="$(openssl rand -hex 16)" --admin_email=angler@example.com --skip-email --quiet
site_wp rewrite structure '/%postname%/' --quiet

echo "Installing the last release and loading a sample journal..."
site_wp plugin install "$last_zip" --activate --quiet
site_wp eval-file "$last_source/tests/upgrade/load-sample-journal.php" "$site/journal.json"

echo "Updating creel to the new build..."
site_wp plugin install "$new_zip" --force --quiet

php -S "127.0.0.1:$port" -t "$site/wordpress" "$checks/router.php" > "$site/server.log" 2>&1 &
server=$!
for _ in $(seq 1 50); do
	if curl -fsS -o /dev/null "$url/wp-login.php" 2> /dev/null; then
		break
	fi
	sleep 0.2
done

echo "Loading the first page after the update..."
curl -fsS -o /dev/null "$url/"

echo "Running creel's background jobs until the upgrade is done..."
for _ in $(seq 1 100); do
	if [ "$(site_wp cron event list --hook=creel_upgrade_journal --format=count)" -eq 0 ]; then
		break
	fi
	site_wp cron event run creel_upgrade_journal --quiet
done

echo "Checking the journal..."
site_wp eval-file "$checks/check-journal.php" "$site/journal.json"
