#!/usr/bin/env bash
# Checks creel's install script (install/install.sh) on a throwaway machine: a Debian container
# that runs systemd, as an LXC or a VM does. The script installs creel from a zip, unattended, and
# the check makes sure the site and creel respond. Then the script runs again, which must keep
# everything working, and once more with --url, which must move the site and its stored addresses.
#
#   bin/check-install.sh <12|13> <creel.zip>
#
# It needs Docker and the right to run a privileged container. GitHub Actions runs it on Debian 12
# and 13, on amd64 and arm64.
#
# License: GPL-2.0-or-later

set -euo pipefail
cd "$(dirname "$0")/.."

debian=${1:?Give the Debian version: 12 or 13.}
zip=${2:?Give the path to creel.zip.}
machine=creel-install-check-$debian
image=creel-install-check:debian-$debian
title='My fishing journal'

# A fresh Debian machine, as near as a container gets: systemd is its first process.
docker build --quiet --tag "$image" - <<EOF
FROM debian:$debian
ENV container=docker
# Docker's Debian images stop packages starting their services, which a real machine lets them do.
RUN apt-get update \
	&& DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends systemd systemd-sysv \
	&& rm -rf /var/lib/apt/lists/* /usr/sbin/policy-rc.d
STOPSIGNAL SIGRTMIN+3
CMD ["/sbin/init"]
EOF

docker rm --force "$machine" > /dev/null 2>&1 || true
docker run --detach --name "$machine" --privileged --cgroupns=host \
	--volume /sys/fs/cgroup:/sys/fs/cgroup:rw --tmpfs /run --tmpfs /run/lock "$image" > /dev/null

on_exit() {
	local status=$?
	if (( status != 0 )); then
		echo "::group::What the machine logged"
		docker exec "$machine" tail -n 100 /var/log/creel-install.log || true
		docker exec "$machine" journalctl --no-pager -n 60 -u nginx -u 'php*-fpm' -u mariadb -u creel-cron || true
		docker exec "$machine" tail -n 30 /var/log/nginx/error.log || true
		echo "::endgroup::"
	fi
	docker rm --force "$machine" > /dev/null 2>&1 || true
	exit "$status"
}
trap on_exit EXIT

# Runs a command on the machine.
on() {
	docker exec "$machine" "$@"
}

expect() {
	local description=$1
	shift
	if "$@"; then
		echo "ok: $description"
	else
		echo "::error::Not so: $description"
		return 1
	fi
}

# What a page sends: the page, then its status code on a line of its own.
fetch() {
	on curl -sS --max-time 60 -o - -w '\n%{http_code}' "$@"
}

# The admin password the install script saved.
saved_admin_password() {
	on sed -n 's/^Password: //p' /root/creel-credentials.txt
}

responds_with() {
	local status=$1
	shift
	[[ $(fetch "$@" | tail -n 1) == "$status" ]]
}

page_holds() {
	local page
	page=$(fetch "$1")
	grep -qF -- "$2" <<< "$page"
}

headers_hold() {
	local headers
	headers=$(on curl -sS --max-time 60 -o /dev/null -D - -H 'Accept-Encoding: gzip' "$1")
	grep -qiF -- "$2" <<< "$headers"
}

lacks() {
	! grep -qF -- "$1" <<< "$2"
}

php_fpm_has() {
	local settings setting
	settings=$(on bash -c '/usr/sbin/php-fpm* -i')
	for setting in "$@"; do
		grep -qF -- "$setting" <<< "$settings" || return 1
	done
}

# What every install must do: answer, run creel, sign the admin in, make videos and run jobs.
check_site() {
	local address password db_password
	address=$(on wp option get home)
	echo "The site is at $address."

	expect "the front page shows the site's title" page_holds "$address/" "$title"
	expect "creel is active" on wp plugin is-active creel
	expect "creel's Gear page, made when creel was activated, answers" responds_with 200 "$address/gear/"
	expect "creel's REST routes answer" page_holds "$address/wp-json/" '"creel\/v1"'
	expect "creel's species list is sent compressed" \
		headers_hold "$address/wp-content/plugins/creel/data/species-list.json" 'Content-Encoding: gzip'
	expect "creel finds an ffmpeg with libx264" on wp eval 'exit( \Creel\Ffmpeg::available() ? 0 : 1 );'
	expect "creel's ffmpeg makes a video as www-data" \
		on runuser -u www-data -- /usr/local/lib/creel/ffmpeg -nostdin -loglevel error -y -f lavfi \
		-i testsrc=duration=1:size=320x240 -c:v libx264 -f mp4 /srv/creel/tmp/check.mp4
	expect "kept video originals are never served" \
		responds_with 403 "$address/wp-content/uploads/creel-originals/clip.mp4"
	expect "PHP-FPM takes 128 MB uploads, into /srv/creel/tmp, with 256 MB of memory" php_fpm_has \
		'upload_max_filesize => 128M' 'post_max_size => 128M' 'upload_tmp_dir => /srv/creel/tmp' 'memory_limit => 256M'
	expect "nginx lets a 100 MB request through to WordPress" responds_with 400 \
		-H 'Content-Type: application/octet-stream' --data-binary @/srv/creel/tmp/100mb "$address/wp-admin/admin-ajax.php"
	expect "WP-Cron runs from the timer, not from visits" on wp eval 'exit( true === DISABLE_WP_CRON ? 0 : 1 );'
	expect "the timer is on" on systemctl is-active --quiet creel-cron.timer
	expect "the timer's job runs due events as www-data" on systemctl start creel-cron.service

	password=$(saved_admin_password)
	expect "the admin password is saved for root alone" [ "$(on stat -c %a /root/creel-credentials.txt)" = 600 ]
	expect "the admin signs in with it" signs_in "$address" angler "$password"
	db_password=$(on wp config get DB_PASSWORD)
	expect "no password is in the log or the saved answers" no_passwords_kept "$password" "$db_password"
	expect "the database password is in wp-config.php alone" lacks "$db_password" "$(on cat /root/creel-credentials.txt)"
}

signs_in() {
	local status
	status=$(on curl -sS -o /dev/null -w '%{http_code} %{redirect_url}' --cookie 'wordpress_test_cookie=WP%20Cookie%20check' \
		--data-urlencode "log=$2" --data-urlencode "pwd=$3" --data 'testcookie=1' "$1/wp-login.php")
	[[ $status == "302 $1/wp-admin/" ]]
}

no_passwords_kept() {
	local password
	for password in "$@"; do
		[[ -n $password ]] || return 1
		if on grep -qF -- "$password" /var/log/creel-install.log /etc/creel/install.conf; then
			return 1
		fi
	done
}

run_install_script() {
	echo "::group::install/install.sh $*"
	on bash /root/creel/install/install.sh "$@"
	echo "::endgroup::"
}

on systemctl is-system-running --wait > /dev/null || true

# The install script as a clone holds it, though without .git, and the zip.
on mkdir -p /root/creel
docker cp install "$machine:/root/creel/install"
docker cp "$zip" "$machine:/root/creel.zip"

echo "== A first install, unattended"
run_install_script --yes --zip /root/creel.zip
on bash -c 'head -c 100000000 /dev/zero > /srv/creel/tmp/100mb'
check_site

echo "== A re-run"
password=$(saved_admin_password)
run_install_script --yes --zip /root/creel.zip
check_site
expect "the re-run kept the admin password" [ "$(saved_admin_password)" = "$password" ]

echo "== A move to http://localhost"
old=$(on wp option get home)
gear=$old/gear/
# Made as the admin, whom WordPress lets store any HTML, so the post is stored as written.
post=$(on wp post create --user=angler --post_status=publish --post_title='Stored addresses' --porcelain \
	--post_content="<!-- wp:paragraph {\"url\":\"${gear//\//\\/}\"} --><p><a href=\"$gear\">Gear</a></p><!-- /wp:paragraph -->")
run_install_script --yes --zip /root/creel.zip --url http://localhost
expect "the site's address is http://localhost" [ "$(on wp option get home)" = http://localhost ]
content=$(on wp post get "$post" --field=post_content)
expect "a stored link moved with the site" grep -qF '<a href="http://localhost/gear/">' <<< "$content"
expect "a stored address in a block's attributes moved with the site" grep -qF '"url":"http:\/\/localhost\/gear\/"' <<< "$content"
expect "no stored address still points at $old" lacks "$old" "$content"
check_site

echo "The install script works on Debian $debian."
