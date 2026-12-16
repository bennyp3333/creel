#!/usr/bin/env bash
# Checks creel's install script (install/install.sh) on throwaway machines: Debian containers that
# run systemd, as an LXC or a VM does (bin/debian-machine.sh).
#
# On the first machine, the script installs creel from a zip, unattended, for visitors on the home
# network. The check makes sure the site and creel respond, the site is hardened, fail2ban's blocks
# work, and the backups and automatic updates are set up. Then the script runs again, which must
# keep everything working, and once more with --url, which must move the site and its stored
# addresses.
#
# On the second, the script's questions are answered for a site behind a proxy, which this
# computer plays. Then the site moves to its domain with a certificate, as far as CI can take it:
# from Pebble, Let's Encrypt's test server, rather than Let's Encrypt.
#
#   bin/check-install.sh <12|13> <creel.zip>
#
# It needs Docker and the right to run a privileged container (bin/debian-machine.sh). GitHub Actions
# runs it on Debian 12 and 13, on amd64 and arm64.
#
# License: GPL-2.0-or-later

set -euo pipefail
cd "$(dirname "$0")/.."

# shellcheck source=bin/debian-machine.sh
source bin/debian-machine.sh

debian=${1:?Give the Debian version: 12 or 13.}
zip=${2:?Give the path to creel.zip.}
title='My fishing journal'
domain=journal.example.test

# How the checks reach the site, as its visitors do: home (on the home network, from the machine
# itself), proxy (through the proxy this computer plays, for the visitor named) or domain (over
# HTTPS, from the machine, which takes the domain for its own).
site_access=home
address=
machine_ip=
visitor=198.51.100.1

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

not() {
	! "$@"
}

# Tries a check every second, for a minute at most, until it passes.
eventually() {
	local tries=0
	until "$@"; do
		(( ++tries < 60 )) || return 1
		sleep 1
	done
}

# curl, as a visitor reaching the site the way the install script set it up (site_access). The page's
# path comes last, after curl's options.
visit() {
	local path=${*: -1}
	local options=("${@:1:$#-1}")
	case $site_access in
		home) on curl -sS --max-time 60 "${options[@]}" "$address$path" ;;
		proxy)
			curl -sS --max-time 60 -H "Host: $domain" -H 'X-Forwarded-Proto: https' -H "X-Forwarded-For: $visitor" \
				"${options[@]}" "http://$machine_ip$path"
			;;
		domain)
			on curl -sS --max-time 60 --resolve "$domain:443:127.0.0.1" --cacert /root/pebble-root.pem \
				"${options[@]}" "$address$path"
			;;
	esac
}

# curl from this computer, straight to the machine's address, as a visitor on the home network or
# the proxy itself. The page's path comes last.
from_here() {
	curl -sS --max-time 60 "${@:1:$#-1}" "http://$machine_ip${*: -1}"
}

# What a page sends: the page, then its status code on a line of its own.
fetch() {
	visit -o - -w '\n%{http_code}' "$@"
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
	headers=$(visit -o /dev/null -D - -H 'Accept-Encoding: gzip' "$1")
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

takes_100_mb() {
	local status
	if [[ $site_access == proxy ]]; then
		status=$(head -c 100000000 /dev/zero | visit -o /dev/null -w '%{http_code}' \
			-H 'Content-Type: application/octet-stream' --data-binary @- /wp-admin/admin-ajax.php)
	else
		status=$(visit -o /dev/null -w '%{http_code}' \
			-H 'Content-Type: application/octet-stream' --data-binary @/srv/creel/tmp/100mb /wp-admin/admin-ajax.php)
	fi
	[[ $status == 400 ]]
}

# What every install must do: answer, run creel, sign the admin in, make videos and run jobs.
check_site() {
	local password db_password
	address=$(on wp option get home)
	echo "The site is at $address."

	expect "the front page shows the site's title" page_holds / "$title"
	expect "creel is active" on wp plugin is-active creel
	expect "creel's Gear page, made when creel was activated, answers" responds_with 200 /gear/
	expect "creel's REST routes answer" page_holds /wp-json/ '"creel\/v1"'
	expect "creel's species list is sent compressed" \
		headers_hold /wp-content/plugins/creel/data/species-list.json 'Content-Encoding: gzip'
	expect "creel finds an ffmpeg with libx264" on wp eval 'exit( \Creel\Ffmpeg::available() ? 0 : 1 );'
	expect "creel's ffmpeg makes a video as www-data" \
		on runuser -u www-data -- /usr/local/lib/creel/ffmpeg -nostdin -loglevel error -y -f lavfi \
		-i testsrc=duration=1:size=320x240 -c:v libx264 -f mp4 /srv/creel/tmp/check.mp4
	expect "kept video originals are never served" responds_with 403 /wp-content/uploads/creel-originals/clip.mp4
	expect "PHP-FPM takes 128 MB uploads, into /srv/creel/tmp, with 256 MB of memory" php_fpm_has \
		'upload_max_filesize => 128M' 'post_max_size => 128M' 'upload_tmp_dir => /srv/creel/tmp' 'memory_limit => 256M'
	expect "nginx lets a 100 MB request through to WordPress" takes_100_mb
	expect "WP-Cron runs from the timer, not from visits" on wp eval 'exit( true === DISABLE_WP_CRON ? 0 : 1 );'
	expect "the timer is on" on systemctl is-active --quiet creel-cron.timer
	expect "the timer's job runs due events as www-data" on systemctl start creel-cron.service

	password=$(saved_admin Password)
	expect "the admin password is saved for root alone" [ "$(on stat -c %a /root/creel-credentials.txt)" = 600 ]
	expect "the admin signs in with it" signs_in angler "$password"
	db_password=$(on wp config get DB_PASSWORD)
	expect "no password is in the log or the saved answers" no_passwords_kept "$password" "$db_password"
	expect "the database password is in wp-config.php alone" lacks "$db_password" "$(on cat /root/creel-credentials.txt)"
}

signs_in() {
	local status
	status=$(visit -o /dev/null -w '%{http_code} %{redirect_url}' --cookie 'wordpress_test_cookie=WP%20Cookie%20check' \
		--data-urlencode "log=$1" --data-urlencode "pwd=$2" --data 'testcookie=1' /wp-login.php)
	[[ $status == "302 $address/wp-admin/" ]]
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

check_hardening() {
	on bash -c 'cd /srv/creel/wordpress && printf "SECRET=1\n" > .env && mkdir -p .git wp-content/uploads/2026 \
		&& printf "[core]\n" > .git/config && printf "<?php echo \"ran\";\n" > wp-content/uploads/2026/upload.php \
		&& cp wp-content/uploads/2026/upload.php wp-content/uploads/2026/upload.PHP'
	expect "the theme and plugin editors are off" on wp eval 'exit( true === DISALLOW_FILE_EDIT ? 0 : 1 );'
	expect "hidden files, such as .env, are never served" responds_with 403 /.env
	expect "nor is .git" responds_with 403 /.git/config
	expect "a PHP file among uploads is neither run nor served" responds_with 403 /wp-content/uploads/2026/upload.php
	expect "nor is one whose name is in capitals" responds_with 403 /wp-content/uploads/2026/upload.PHP
	expect "xmlrpc.php is blocked" responds_with 403 -X POST /xmlrpc.php
	on rm -rf /srv/creel/wordpress/.env /srv/creel/wordpress/.git /srv/creel/wordpress/wp-content/uploads/2026
}

# 20 wrong sign-ins in a row, through the function given (visit or from_here), and their status
# codes, a line each.
wrong_sign_ins() {
	for _ in {1..20}; do
		"$@" -o /dev/null -w '%{http_code}\n' --data 'log=nobody&pwd=wrong' /wp-login.php
	done
}

first_line_isnt() {
	[[ ${2%%$'\n'*} != "$1" ]]
}

check_fail2ban_settings() {
	expect "fail2ban watches nginx's sign-in limit" on fail2ban-client status creel-login
	expect "it blocks for an hour" [ "$(on fail2ban-client get creel-login bantime)" = 3600 ]
	expect "after 10 tries turned away" [ "$(on fail2ban-client get creel-login maxretry)" = 10 ]
	expect "within 10 minutes" [ "$(on fail2ban-client get creel-login findtime)" = 600 ]
}

# On the home network, this computer is the visitor nginx limits and fail2ban blocks.
check_blocking_at_home() {
	local statuses
	check_fail2ban_settings
	statuses=$(wrong_sign_ins from_here)
	expect "nginx lets a visitor's first wrong sign-ins through" first_line_isnt 429 "$statuses"
	expect "nginx turns away the rest" grep -qx 429 <<< "$statuses"
	expect "fail2ban then blocks the visitor, whom nginx turns away from every page" \
		eventually from_here_responds_with 403 /
	on fail2ban-client unban --all > /dev/null
	expect "the block ends when fail2ban lifts it" eventually from_here_responds_with 200 /
}

# <status> [curl's options] <path>
from_here_responds_with() {
	local status=$1
	shift
	[[ $(from_here -o /dev/null -w '%{http_code}' "$@") == "$status" ]]
}

# Behind the proxy, nginx limits and fail2ban blocks the visitor a proxy's request carries, never the
# proxy, and only the proxy may say who the visitor is and that they used HTTPS.
check_proxy() {
	local statuses
	expect "the proxy may say the visitor used HTTPS" responds_with 200 /wp-login.php
	expect "others may not" [ "$(on curl -sS -o /dev/null -w '%{http_code} %{redirect_url}' -H "Host: $domain" \
		-H 'X-Forwarded-Proto: https' http://127.0.0.1/wp-login.php)" = "302 https://$domain/wp-login.php" ]

	check_fail2ban_settings
	statuses=$(wrong_sign_ins from_here -H "Host: $domain" -H 'X-Forwarded-Proto: https')
	expect "nginx limits the proxy's own wrong sign-ins" grep -qx 429 <<< "$statuses"
	visitor=198.51.100.7
	statuses=$(wrong_sign_ins visit)
	expect "nginx lets a visitor's first wrong sign-ins through" first_line_isnt 429 "$statuses"
	expect "nginx turns away the rest" grep -qx 429 <<< "$statuses"
	expect "fail2ban then blocks the visitor, whom nginx turns away from every page" eventually responds_with 403 /
	visitor=198.51.100.8
	expect "another visitor through the proxy still gets in" responds_with 200 /
	expect "the proxy itself is never blocked" \
		from_here_responds_with 200 -H "Host: $domain" -H 'X-Forwarded-Proto: https' /
	expect "a request from elsewhere can't say it carries a blocked visitor" not [ "$(on curl -sS -o /dev/null \
		-w '%{http_code}' -H "Host: $domain" -H 'X-Forwarded-For: 198.51.100.7' http://127.0.0.1/)" = 403 ]
	on fail2ban-client unban --all > /dev/null
	visitor=198.51.100.7
	expect "the block ends when fail2ban lifts it" eventually responds_with 200 /
}

# About 30 likes a minute from each visitor, at either of the REST API's addresses.
check_likes_limit() {
	local statuses
	visitor=198.51.100.20
	statuses=$(likes -X POST /wp-json/creel/v1/likes/999999)
	expect "nginx lets a visitor's first likes through" first_line_isnt 429 "$statuses"
	expect "nginx caps the rest" grep -qx 429 <<< "$statuses"
	visitor=198.51.100.21
	statuses=$(likes -X DELETE '/?rest_route=/creel/v1/likes/999999')
	expect "and unlikes at the REST API's other address" grep -qx 429 <<< "$statuses"
	visitor=198.51.100.23
	statuses=$(likes '/index.php/wp-json/Creel/v1/likes/999999?_method=DELETE')
	expect "and likes however the request names them" grep -qx 429 <<< "$statuses"
	visitor=198.51.100.22
	statuses=$(likes '/wp-json/creel/v1/likes?ids=1')
	expect "reading the counts isn't capped" not grep -qx 429 <<< "$statuses"
	visitor=198.51.100.1
}

# 40 like requests in a row and their status codes, a line each.
likes() {
	for _ in {1..40}; do
		visit -o /dev/null -w '%{http_code}\n' "$@"
	done
}

check_backups() {
	# shellcheck disable=SC2016 # The machine's shell expands it.
	on bash -c 'for day in 01 02 03 04 05 06 07 08 09 10 11 12 13 14 15; do
		: > /srv/creel/backups/creel-2000-01-$day-000000.sql.gz; done'
	expect "the nightly backups' timer is on" on systemctl is-active --quiet creel-backup.timer
	expect "a backup runs" on systemctl start creel-backup.service
	expect "the newest 14 dumps are kept" [ "$(on bash -c 'ls /srv/creel/backups | wc -l')" = 14 ]
	expect "the oldest are deleted" on test ! -e /srv/creel/backups/creel-2000-01-02-000000.sql.gz
	# shellcheck disable=SC2016 # The machine's shell expands it.
	expect "a dump holds the site's database, compressed" on bash -c \
		'zcat "$(ls /srv/creel/backups/creel-*.sql.gz | tail -n 1)" | grep -qF "CREATE TABLE \`wp_posts\`"'
	expect "only root reads the backups" [ "$(on stat -c '%U %a' /srv/creel/backups)" = 'root 700' ]
}

apt_takes() {
	local setting configuration
	configuration=$(on apt-config dump)
	for setting in "$@"; do
		grep -qF -- "$setting" <<< "$configuration" || return 1
	done
}

themes_update_themselves() {
	on wp eval 'exit( apply_filters( "auto_update_theme", false, (object) array( "theme" => get_stylesheet() ) ) ? 0 : 1 );'
}

# What the answer to "Automatic updates" sets up: <security|everything>.
check_updates() {
	# shellcheck disable=SC2016 # unattended-upgrades fills in ${distro_codename} itself.
	local security='"origin=Debian,codename=${distro_codename}-security,label=Debian-Security";' \
		point_releases='"origin=Debian,codename=${distro_codename},label=Debian";'
	expect "unattended-upgrades runs" apt_takes 'APT::Periodic::Unattended-Upgrade "1";'
	expect "it takes Debian's security updates" apt_takes "$security"
	if [[ $1 == security ]]; then
		expect "and those alone" not apt_takes "$point_releases"
		expect "it never restarts the machine" apt_takes 'Unattended-Upgrade::Automatic-Reboot "false";'
		expect "WordPress updates itself to minor releases" \
			on wp eval 'exit( "minor" === WP_AUTO_UPDATE_CORE ? 0 : 1 );'
		expect "themes don't update themselves" not themes_update_themselves
	else
		expect "and Debian's point releases" apt_takes "$point_releases"
		expect "and Raspberry Pi OS's own" apt_takes 'label=Raspberry Pi Foundation";'
		expect "it restarts the machine at 04:00 when an update needs it" apt_takes \
			'Unattended-Upgrade::Automatic-Reboot "true";' 'Unattended-Upgrade::Automatic-Reboot-Time "04:00";'
		expect "WordPress updates itself to every release" on wp eval 'exit( true === WP_AUTO_UPDATE_CORE ? 0 : 1 );'
		expect "themes update themselves" themes_update_themselves
	fi
	expect "creel never updates itself" not on wp eval \
		'exit( in_array( "creel/creel.php", (array) get_site_option( "auto_update_plugins", array() ), true ) ? 0 : 1 );'
}

# A 100 MB file on the machine, for takes_100_mb.
make_100_mb() {
	on bash -c 'head -c 100000000 /dev/zero > /srv/creel/tmp/100mb'
}

# The serial number of the certificate nginx serves at the domain.
served_serial() {
	on bash -c "openssl s_client -connect 127.0.0.1:443 -servername $domain < /dev/null 2> /dev/null \
		| openssl x509 -noout -serial"
}

serial_isnt() {
	[[ $(served_serial) != "$1" ]]
}

echo "== A first install, unattended, for visitors on the home network"
start_machine "$debian" "creel-install-check-$debian" "$zip"
machine_ip=$(machine_address)
run_install_script --yes --zip /root/creel.zip
make_100_mb
check_site
check_hardening
check_blocking_at_home
check_backups
check_updates security
expect "FluentSMTP is installed, to set up" on wp plugin is-active fluent-smtp

echo "== A re-run"
password=$(saved_admin Password)
run_install_script --yes --zip /root/creel.zip
check_site
expect "the re-run kept the admin password" [ "$(saved_admin Password)" = "$password" ]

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
docker rm --force "$machine" > /dev/null

echo "== A first install with the questions answered, for visitors through a proxy"
start_machine "$debian" "creel-proxy-check-$debian" "$zip"
machine_ip=$(machine_address)
# The answers, in the order the questions come. An empty one takes the question's default.
answers=(
	"https://$domain"         # Site address
	''                        # How visitors reach it: proxy, for an https:// address
	"$(this_computers_address)" # The proxies' IP addresses
	''                        # Site title
	''                        # Admin username
	''                        # Admin email
	''                        # Time zone
	no                        # Install the FluentSMTP email plugin?
	everything                # Automatic updates
	''                        # Go ahead?
)
echo "::group::install/install.sh, answering its questions"
printf '%s\n' "${answers[@]}" | docker exec -i "$machine" bash /root/creel/install/install.sh --zip /root/creel.zip
echo "::endgroup::"
site_access=proxy
check_site
check_proxy
check_likes_limit
check_updates everything
expect "FluentSMTP isn't installed, as answered" not on wp plugin is-installed fluent-smtp

echo "== A move to the domain, with a certificate from Pebble, Let's Encrypt's test server"
pebble=creel-pebble-$debian
start_container "$pebble" --env PEBBLE_VA_ALWAYS_VALID=1 --env PEBBLE_VA_NOSLEEP=1 --env PEBBLE_WFE_NONCEREJECT=0 \
	ghcr.io/letsencrypt/pebble:latest
pebble_address=$(machine_address "$pebble")
expect "Pebble answers" eventually on curl -sSfk -o /root/pebble-root.pem "https://$pebble_address:15000/roots/0"
on bash -c "mkdir -p /etc/letsencrypt && printf '%s\n' 'server = https://$pebble_address:14000/dir' 'no-verify-ssl = true' \
	> /etc/letsencrypt/cli.ini"
on sed -i 's/^site_access=.*/site_access=domain/' /etc/creel/install.conf
run_install_script --yes --zip /root/creel.zip
site_access=domain
make_100_mb
check_site
expect "plain HTTP sends visitors to HTTPS" [ "$(on curl -sS -o /dev/null -w '%{http_code} %{redirect_url}' \
	-H "Host: $domain" http://127.0.0.1/gear/)" = "301 https://$domain/gear/" ]
on bash -c 'mkdir -p /srv/creel/acme/.well-known/acme-challenge && echo answer > /srv/creel/acme/.well-known/acme-challenge/check'
expect "Let's Encrypt's checks are answered over plain HTTP" \
	[ "$(on curl -sS -H "Host: $domain" http://127.0.0.1/.well-known/acme-challenge/check)" = answer ]
expect "certbot's timer renews the certificate" on systemctl is-active --quiet certbot.timer
serial=$(served_serial)
# Run without a terminal, certbot renew first sleeps up to 8 minutes, to spread the load on Let's Encrypt.
on certbot renew --force-renewal --no-random-sleep-on-renew --quiet
expect "nginx serves the renewed certificate" eventually serial_isnt "$serial"
check_site

echo "The install script works on Debian $debian."
