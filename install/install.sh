#!/usr/bin/env bash
# creel's install script. It turns a fresh machine running Debian 13 or 12, or 64-bit Raspberry Pi
# OS built on either, on amd64 or arm64, into a WordPress site running creel. Visitors reach the
# site through a proxy or tunnel on another machine, at a domain with a Let's Encrypt certificate,
# or on the home network only. It hardens the site, keeps it updated and dumps its database nightly.
#
# Run it as root from a clone of a release tag:
#
#   git clone --depth 1 --branch v0.1.0 https://github.com/bennyp3333/creel.git
#
# (Put the newest release's tag in place of v0.1.0, with no brackets around it.)
#   sudo bash creel/install/install.sh
#
# It asks all its questions first, then shows a summary and asks once whether to go ahead. The
# answers are saved in /etc/creel/install.conf. A re-run shows them, asks only whether to go ahead,
# then checks and repairs the install. Run it with --help for its options.
#
# License: GPL-2.0-or-later

set -Eeuo pipefail
shopt -s inherit_errexit

export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
export LC_ALL=C.UTF-8

readonly CREEL_REPOSITORY=bennyp3333/creel

# WP-CLI, pinned. A new version's SHA-512 is in the .sha512 file beside its phar on WP-CLI's
# GitHub release.
readonly WP_CLI_VERSION=3.0.1
readonly WP_CLI_SHA512=1483f4d6e463633adf961044b8dee3d231e74a5b44351cc37705ae42d48314262bd8f026218347211fab8b515d270f678d9665b97359de90c050403c70b6b66d

readonly SITE_DIR=/srv/creel
readonly WORDPRESS_DIR=$SITE_DIR/wordpress
readonly TEMP_DIR=$SITE_DIR/tmp
readonly BACKUPS_DIR=$SITE_DIR/backups
readonly ACME_DIR=$SITE_DIR/acme
readonly ANSWERS_FILE=/etc/creel/install.conf
readonly ANSWER_NAMES=(site_url site_access proxy_addresses site_title admin_user admin_email certificate_email
	time_zone fluentsmtp updates)
readonly NEW_SITE_MARKER=/etc/creel/new-site
readonly CREDENTIALS_FILE=/root/creel-credentials.txt
readonly LOG_FILE=/var/log/creel-install.log
readonly TOOLS_DIR=/usr/local/lib/creel
readonly WP_CLI_PHAR=$TOOLS_DIR/wp-cli.phar
readonly FFMPEG_WRAPPER=$TOOLS_DIR/ffmpeg
readonly BLOCKLIST_COMMAND=$TOOLS_DIR/nginx-blocklist
readonly BACKUP_COMMAND=$TOOLS_DIR/backup
readonly WP_COMMAND=/usr/local/bin/wp
readonly THEME_UPDATES_PLUGIN=$WORDPRESS_DIR/wp-content/mu-plugins/creel-theme-updates.php
readonly NGINX_SITE=/etc/nginx/sites-available/creel
readonly BLOCKLIST=/etc/nginx/creel-blocked.conf
readonly DB_NAME=creel
readonly DB_USER=creel
readonly KEPT_BACKUPS=14

# Below these it warns, and never refuses. A 2 GB machine reports a little less memory than 2 GB,
# as the kernel and firmware keep some.
readonly ENOUGH_MEMORY_KB=1800000
readonly ENOUGH_DISK_KB=$(( 10 * 1024 * 1024 ))

# The options.
assume_yes=0
force=0
url_option=
zip_option=

# The answers.
site_url=
site_access=
proxy_addresses=
site_title=
admin_user=
admin_email=
certificate_email=
time_zone=
fluentsmtp=
updates=

rerun=0
saved_site_url=
script_dir=
php_version=
db_password=
admin_password=
work_dir=
log_pid=
current_step='starting'

usage() {
	cat <<'EOF'
Usage: sudo bash install/install.sh [options]

Turns this machine into a WordPress site running creel. It asks its questions first, then asks once
whether to go ahead. A re-run checks and repairs the install.

Options:
  --yes         Don't ask anything: take the saved answers, or else each question's default.
  --url <url>   The site's address, such as http://192.168.1.20 or https://journal.example.com.
                On a re-run it moves the site there and rewrites the addresses stored in it.
  --zip <file>  Install creel from this creel.zip rather than its GitHub release (for testing).
  --force       Go on with a system the script doesn't support, or one that already has a web
                server, a WordPress site or databases it didn't make.
  --help        Show this help.
EOF
}

say() {
	printf '%s\n' "$@"
}

warn() {
	printf 'Warning: %s\n' "$*" >&2
}

# Stops the install, saying why, and once its log has started, during which step and where the log is.
die() {
	printf '\n%s\n' "$*" >&2
	if [[ -n $log_pid ]]; then
		printf 'creel'\''s install stopped while %s. The log is %s.\n' "$current_step" "$LOG_FILE" >&2
	fi
	exit 1
}

# A refusal that --force overrides.
refuse() {
	if (( force )); then
		warn "$* Going on anyway, as --force was given."
	else
		die "$* Run it with --force to go on anyway."
	fi
}

step() {
	current_step=${1,}
	printf '\n== %s\n' "$1"
}

on_error() {
	local status=$?
	# A failure inside $(...) is reported once, by the command that ran it.
	if (( BASH_SUBSHELL > 0 )); then
		exit "$status"
	fi
	trap - ERR
	printf '\ncreel'\''s install stopped with an error while %s. The log is %s.\n' "$current_step" "$LOG_FILE" >&2
	exit "$status"
}

on_exit() {
	if [[ -n $work_dir ]]; then
		rm -rf "$work_dir"
	fi
	stop_log
}

# Everything the script and its commands write goes to the terminal and to the log. File
# descriptors 3 and 4 keep the terminal, for what must stay out of the log.
start_log() {
	touch "$LOG_FILE"
	chmod 600 "$LOG_FILE"
	exec 3>&1 4>&2
	exec > >(tee -a "$LOG_FILE") 2>&1
	log_pid=$!
	printf '\n==== %s: install/install.sh %s\n' "$(date --iso-8601=seconds)" "$*"
}

stop_log() {
	if [[ -z $log_pid ]]; then
		return 0
	fi
	exec 1>&3 2>&4
	# tee ends once it has written everything; it's given a few seconds.
	local tries=0
	while kill -0 "$log_pid" 2> /dev/null && (( tries < 50 )); do
		sleep 0.1
		tries=$(( tries + 1 ))
	done
	log_pid=
}

parse_arguments() {
	while (( $# )); do
		case $1 in
			--yes | -y) assume_yes=1 ;;
			--force) force=1 ;;
			--url)
				(( $# > 1 )) || die "--url needs an address."
				url_option=$2
				shift
				;;
			--url=*) url_option=${1#*=} ;;
			--zip)
				(( $# > 1 )) || die "--zip needs a file."
				zip_option=$2
				shift
				;;
			--zip=*) zip_option=${1#*=} ;;
			--help | -h)
				usage
				exit 0
				;;
			*) die "There's no option $1. Run it with --help to see its options." ;;
		esac
		shift
	done

	if [[ -n $zip_option ]]; then
		[[ -f $zip_option ]] || die "There's no file $zip_option to install creel from."
		zip_option=$(realpath -- "$zip_option")
	fi
}

# A value from /etc/os-release, such as ID or VERSION_ID.
os_release() {
	local line
	while IFS= read -r line; do
		if [[ $line == "$1="* ]]; then
			line=${line#*=}
			line=${line#[\"\']}
			printf '%s' "${line%[\"\']}"
			return 0
		fi
	done < /etc/os-release
}

package_installed() {
	[[ $(dpkg-query --show --showformat='${Status}' "$1" 2> /dev/null || true) == 'install ok installed' ]]
}

check_system() {
	step "Checking this machine"
	[[ -d /run/systemd/system ]] || die "This machine doesn't run systemd, which creel's install script needs."
	if ! command -v apt-get > /dev/null || [[ ! -r /etc/os-release ]]; then
		die "This isn't Debian or a system built on it, so creel's install script can't set it up."
	fi

	local system architecture
	system=$(os_release PRETTY_NAME)
	architecture=$(dpkg --print-architecture)
	say "This is ${system:-an unknown system}, on $architecture."
	if [[ ! ( $(os_release ID) == debian && $(os_release VERSION_ID) =~ ^(12|13)$ ) ]]; then
		refuse "creel's install script supports Debian 13 and 12, and 64-bit Raspberry Pi OS built on them."
	fi
	if [[ ! $architecture =~ ^(amd64|arm64)$ ]]; then
		refuse "creel's install script supports amd64 and arm64 machines, and 64-bit Raspberry Pi OS."
	fi
	if [[ -f /etc/rpi-issue ]]; then
		say "This is Raspberry Pi OS: creel should work on it, but it isn't tested there."
	fi

	check_for_others

	local memory disk
	memory=$(awk '/^MemTotal:/ { print $2 }' /proc/meminfo)
	if (( memory < ENOUGH_MEMORY_KB )); then
		warn "This machine has $(( memory / 1024 )) MB of memory. creel's site runs best with 2 GB or more."
	fi
	disk=$(df --output=avail -k /srv | tail -n 1)
	if (( disk < ENOUGH_DISK_KB )); then
		warn "This machine has $(( disk / 1024 / 1024 )) GB of free disk. Photos and videos need room: 10 GB is the least to start with."
	fi
}

# Stops if the machine already has a web server, a WordPress site or databases the script didn't
# make: it's meant for a machine of its own.
check_for_others() {
	local found=() package path database
	for package in apache2 lighttpd caddy nginx mysql-server mysql-community-server; do
		if [[ $package == nginx ]] && (( rerun )); then
			continue
		fi
		if package_installed "$package"; then
			found+=("the $package package")
		fi
	done
	if (( ! rerun )) && command -v ss > /dev/null && [[ -n $(ss -H -l -t -n '( sport = :80 or sport = :443 )') ]]; then
		found+=("a server on port 80 or 443")
	fi
	while IFS= read -r -d '' path; do
		if [[ $path == "$WORDPRESS_DIR/wp-config.php" ]] && (( rerun )); then
			continue
		fi
		found+=("a WordPress site in ${path%/wp-config.php}")
	done < <(find /var/www /srv /home -maxdepth 4 -name wp-config.php -print0 2> /dev/null || true)
	if [[ -d /var/lib/mysql ]]; then
		while IFS= read -r -d '' path; do
			database=${path##*/}
			case $database in
				mysql | performance_schema | sys | lost+found | '#'*) continue ;;
			esac
			if [[ $database == "$DB_NAME" ]] && (( rerun )); then
				continue
			fi
			found+=("the database $database")
		done < <(find /var/lib/mysql -mindepth 1 -maxdepth 1 -type d -print0)
	fi

	if (( ${#found[@]} )); then
		say "This machine already has:"
		printf '  - %s\n' "${found[@]}"
		refuse "creel's install script sets up a machine of its own, and could break what's there."
	fi
}

# The machine's address on the network: the one it reaches the internet from.
machine_address() {
	local address=
	if command -v ip > /dev/null; then
		address=$(ip -4 -o route get 1.1.1.1 2> /dev/null | sed -n 's/.* src \([0-9.]*\).*/\1/p' || true)
	fi
	if [[ -z $address ]] && command -v hostname > /dev/null; then
		address=$(hostname -I 2> /dev/null | awk '{ print $1 }' || true)
	fi
	printf '%s' "${address:-127.0.0.1}"
}

machine_time_zone() {
	local zone=
	if [[ -L /etc/localtime ]]; then
		zone=$(readlink /etc/localtime)
		zone=${zone#*/zoneinfo/}
	fi
	if [[ -z $zone && -r /etc/timezone ]]; then
		zone=$(< /etc/timezone)
	fi
	printf '%s' "${zone:-UTC}"
}

# The checks on each answer. Each prints the answer as it's kept, or else what's wrong with it and
# fails.

check_site_url() {
	local url=${1,,}
	url=${url%/}
	if [[ $url != *://* ]]; then
		url=http://$url
	fi
	if [[ ! $url =~ ^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ ]]; then
		say "Give the address visitors use, such as http://192.168.1.20 or https://journal.example.com, with nothing after it."
		return 1
	fi
	say "$url"
}

# The site address's machine name or IP address.
site_host() {
	printf '%s' "${site_url#*://}"
}

# How visitors reach the site, which must fit its address (site_url, checked first).
check_site_access() {
	local access host
	access=$(check_access_word "$1") || { say "$access"; return 1; }
	host=$(site_host)
	case $access in
		domain)
			if [[ $site_url != https://* ]]; then
				say "With a Let's Encrypt certificate, the site's address starts with https://."
				return 1
			fi
			if [[ $host != *.* || $host =~ ^[0-9.]+$ ]]; then
				say "Let's Encrypt certifies a domain name, such as journal.example.com, not an IP address or a machine's name."
				return 1
			fi
			;;
		home)
			if [[ $site_url != http://* ]]; then
				say "On the home network only, the site is reached over plain HTTP, so its address starts with http://."
				return 1
			fi
			;;
	esac
	say "$access"
}

# The IP addresses or ranges of the proxies or tunnels that visitors come through, kept only when they
# do (site_access, checked first).
check_proxy_addresses() {
	if [[ $site_access != proxy ]]; then
		return 0
	fi
	local addresses=() address
	read -r -a addresses <<< "${1//,/ }"
	if (( ! ${#addresses[@]} )); then
		say "Give the IP address of each machine that runs a proxy or tunnel to the site, such as 192.168.1.10."
		return 1
	fi
	for address in "${addresses[@]}"; do
		if ! is_ip_address "$address"; then
			say "$address isn't an IP address, such as 192.168.1.10, or a range, such as 192.168.1.0/24."
			return 1
		fi
	done
	say "${addresses[*]}"
}

# An IPv4 or IPv6 address, or a range of them such as 192.168.1.0/24.
is_ip_address() {
	local address=${1%/*} prefix=-1 most=32 part parts=()
	if [[ $1 == */* ]]; then
		[[ ${1##*/} =~ ^[0-9]{1,3}$ ]] || return 1
		prefix=$(( 10#${1##*/} ))
	fi
	if [[ $address == *:* ]]; then
		most=128
		is_ipv6_address "$address" || return 1
	else
		[[ $address =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]] || return 1
		IFS=. read -r -a parts <<< "$address"
		for part in "${parts[@]}"; do
			(( 10#$part <= 255 )) || return 1
		done
	fi
	(( prefix <= most ))
}

# Eight groups of up to four hex digits, or fewer around one :: that stands for groups of zeros.
is_ipv6_address() {
	local address=$1 head tail groups=() group most=8
	[[ $address =~ ^[0-9A-Fa-f:]+$ ]] || return 1
	if [[ $address == *::* ]]; then
		head=${address%%::*}
		tail=${address#*::}
		[[ $tail != *::* && $head != *: && $tail != :* ]] || return 1
		address=$head${head:+${tail:+:}}$tail
		most=7
	fi
	if [[ -n $address ]]; then
		IFS=: read -r -a groups <<< "$address:"
	fi
	(( ${#groups[@]} <= most )) && { (( most == 7 )) || (( ${#groups[@]} == 8 )); } || return 1
	for group in "${groups[@]}"; do
		[[ $group =~ ^[0-9A-Fa-f]{1,4}$ ]] || return 1
	done
}

check_site_title() {
	if [[ -z ${1//[[:space:]]/} ]]; then
		say "The site needs a title."
		return 1
	fi
	say "$1"
}

check_admin_user() {
	if [[ ${1,,} == admin ]]; then
		say "\"admin\" is the first username attackers try: choose another."
		return 1
	fi
	if [[ ! $1 =~ ^[A-Za-z0-9._@-]{1,60}$ ]]; then
		say "Use up to 60 letters, digits, dots, dashes, underscores or @ signs, with no spaces."
		return 1
	fi
	say "$1"
}

check_admin_email() {
	if [[ ! $1 =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]]; then
		say "That isn't an email address."
		return 1
	fi
	say "$1"
}

# The email Let's Encrypt knows the site's certificate by, kept only when the site has one
# (site_access, checked first). It defaults to the admin's.
check_certificate_email() {
	if [[ $site_access != domain ]]; then
		return 0
	fi
	check_admin_email "${1:-$admin_email}"
}

check_time_zone() {
	case $1 in
		UTC | Etc/UTC | Etc/Universal | Universal | Etc/Zulu | Zulu | GMT | Etc/GMT)
			say UTC
			return 0
			;;
	esac
	if [[ $1 =~ ^[A-Za-z_]+(/[A-Za-z0-9_+-]+){1,2}$ ]] && [[ ! -d /usr/share/zoneinfo || -f /usr/share/zoneinfo/$1 ]]; then
		say "$1"
		return 0
	fi
	say "That isn't a time zone. Give one such as Europe/London or America/Chicago."
	return 1
}

check_fluentsmtp() {
	case ${1,,} in
		y | yes) say yes ;;
		n | no) say no ;;
		*)
			say "Answer yes or no."
			return 1
			;;
	esac
}

check_updates() {
	case ${1,,} in
		security | everything | off) say "${1,,}" ;;
		*)
			say "Answer security, everything or off."
			return 1
			;;
	esac
}

default_answers() {
	site_url=http://$(machine_address)
	site_access=home
	proxy_addresses=
	site_title='My fishing journal'
	admin_user=angler
	admin_email=
	certificate_email=
	time_zone=$(machine_time_zone)
	fluentsmtp=yes
	updates=security
}

load_answers() {
	local key value
	while IFS='=' read -r key value; do
		if [[ $key =~ ^[a-z_]+$ && " ${ANSWER_NAMES[*]} " == *" $key "* ]]; then
			printf -v "$key" '%s' "$value"
		fi
	done < "$ANSWERS_FILE"
	saved_site_url=$site_url
}

save_answers() {
	local name
	mkdir -p "${ANSWERS_FILE%/*}"
	{
		say "# The answers given to creel's install script (install/install.sh), which a re-run reads." \
			"# It saves them on every run. Passwords are never kept here."
		for name in "${ANSWER_NAMES[@]}"; do
			printf '%s=%s\n' "$name" "${!name}"
		done
	} > "$ANSWERS_FILE.new"
	chmod 600 "$ANSWERS_FILE.new"
	mv "$ANSWERS_FILE.new" "$ANSWERS_FILE"
}

# Asks a question until its check passes. The variable named holds the default, and gets the answer.
ask() {
	local name=$1 question=$2 check=$3 answer value default=
	while :; do
		if [[ -n ${!name} ]]; then
			default=" [${!name}]"
		fi
		read -r -p "$question$default: " answer || die "There was no answer to \"$question\", so nothing was changed."
		if value=$("$check" "${answer:-${!name}}"); then
			printf -v "$name" '%s' "$value"
			return 0
		fi
		say "  $value"
	done
}

# The site's address and how visitors reach it, asked again together until they fit.
ask_site_address() {
	local problem
	ask site_url "Site address" check_site_url
	if [[ $site_url == https://* ]]; then
		site_access=proxy
	fi
	while :; do
		say "" "How do visitors reach the site?" \
			"  proxy   through a proxy or tunnel on another machine, such as a Cloudflare Tunnel" \
			"  domain  at a domain name pointed at this machine, with a certificate from Let's Encrypt" \
			"  home    on your home network only, over plain HTTP"
		ask site_access "How visitors reach it" check_access_word
		if problem=$(check_site_access "$site_access"); then
			return 0
		fi
		say "  $problem" ""
		ask site_url "Site address" check_site_url
	done
}

# proxy, domain or home, whatever the address.
check_access_word() {
	case ${1,,} in
		proxy | domain | home) say "${1,,}" ;;
		*)
			say "Answer proxy, domain or home."
			return 1
			;;
	esac
}

ask_questions() {
	step "Questions"
	ask_site_address
	if [[ $site_access == proxy ]]; then
		say "" "Only requests from the proxies' addresses may say which visitor they carry and that the visitor used HTTPS."
		ask proxy_addresses "The proxies' IP addresses" check_proxy_addresses
	fi
	say ""
	ask site_title "Site title" check_site_title
	ask admin_user "Admin username" check_admin_user
	admin_email=${admin_email:-$admin_user@example.com}
	ask admin_email "Admin email" check_admin_email
	if [[ $site_access == domain ]]; then
		certificate_email=${certificate_email:-$admin_email}
		ask certificate_email "Email for Let's Encrypt" check_certificate_email
	fi
	ask time_zone "Time zone" check_time_zone

	say "" "WordPress sends email, such as password resets and comment notices, through FluentSMTP once it's set up in wp-admin."
	ask fluentsmtp "Install the FluentSMTP email plugin?" check_fluentsmtp

	say "" "Automatic updates:" \
		"  security    Debian's security updates and WordPress's minor releases" \
		"  everything  Debian's point releases too, Raspberry Pi OS's kernel and firmware, every WordPress release" \
		"              and themes' updates, restarting the machine at 04:00 when an update needs it" \
		"  off         none" \
		"creel itself is always updated by hand."
	ask updates "Automatic updates" check_updates
}

# Checks every answer, as given with --url or --yes, or saved by an earlier run.
check_answers() {
	admin_email=${admin_email:-$admin_user@example.com}
	local name check value change=
	if (( rerun )); then
		change=" Change it in $ANSWERS_FILE, then run the script again."
	elif (( assume_yes )); then
		change=" Run the script without --yes to answer its questions."
	fi
	for name in "${ANSWER_NAMES[@]}"; do
		check=check_$name
		value=$("$check" "${!name}") || die "The answer for $name, ${!name:-nothing}, won't do: $value$change"
		printf -v "$name" '%s' "$value"
	done
}

# The release tag checked out, if the script runs from a clone of one.
checked_out_tag() {
	local repository=${script_dir%/*}
	if command -v git > /dev/null; then
		git -C "$repository" -c safe.directory="$repository" describe --tags --exact-match HEAD 2> /dev/null || true
	fi
}

show_summary() {
	step "Summary"
	if (( rerun )); then
		say "creel's install script has set up this machine before, with these answers:"
	else
		say "creel will be installed with these answers:"
	fi
	local access email_plugin=none automatic_updates
	case $site_access in
		proxy) access="through a proxy or tunnel at ${proxy_addresses// /, }" ;;
		domain) access="at its domain, with a certificate from Let's Encrypt, registered to $certificate_email" ;;
		home) access="on the home network only, over plain HTTP" ;;
	esac
	if [[ $fluentsmtp == yes ]]; then
		email_plugin="FluentSMTP, to set up in wp-admin"
	fi
	case $updates in
		security) automatic_updates="security fixes only" ;;
		everything) automatic_updates="everything, restarting the machine at 04:00 when an update needs it" ;;
		off) automatic_updates="off" ;;
	esac
	printf '  %-19s %s\n' \
		"Site address:" "$site_url" \
		"Visitors reach it:" "$access" \
		"Site title:" "$site_title" \
		"Admin username:" "$admin_user" \
		"Admin email:" "$admin_email" \
		"Time zone:" "$time_zone" \
		"Email plugin:" "$email_plugin" \
		"Automatic updates:" "$automatic_updates"

	local tag
	tag=$(checked_out_tag)
	if [[ -n $zip_option ]]; then
		printf '  %-19s %s\n' "creel:" "$zip_option, as given with --zip"
	elif [[ -n $tag ]]; then
		printf '  %-19s %s\n' "creel:" "the release for $tag, checked against GitHub's SHA-256 digest, and updated by hand"
	else
		printf '  %-19s %s\n' "creel:" "the latest release, checked against GitHub's SHA-256 digest, and updated by hand"
	fi

	say ""
	if (( rerun )); then
		if [[ $site_url != "$saved_site_url" ]]; then
			say "The site moves from $saved_site_url to $site_url, and the addresses stored in it are rewritten."
		fi
		say "Going ahead checks and repairs the install. It never replaces creel with an older version."
	fi
	warn_plain_http
}

# Shown before going ahead and again at the end.
warn_plain_http() {
	if [[ $site_access != home ]]; then
		return 0
	fi
	say "Visitors reach the site on your home network only, over plain HTTP." \
		"Warning: passwords, yours included, cross the network unencrypted, so anyone on it could read them."
}

confirm() {
	if (( assume_yes )); then
		return 0
	fi
	local answer
	say ""
	read -r -p "Go ahead? [Y/n] " answer || die "There was no answer, so nothing was changed."
	case ${answer,,} in
		'' | y | yes) ;;
		*)
			say "Nothing was changed."
			exit 0
			;;
	esac
}

random_password() {
	local characters
	characters=$(head -c 400 /dev/urandom | tr -dc 'A-Za-z0-9')
	printf '%s' "${characters:0:24}"
}

sha512_matches() {
	[[ -f $1 && $(sha512sum < "$1") == "$2  -" ]]
}

# Whether apt knows a package by this name.
apt_has() {
	apt-cache show "$1" > /dev/null 2>&1
}

install_packages() {
	step "Installing Debian's packages"
	export DEBIAN_FRONTEND=noninteractive
	apt-get update -q -o Acquire::Retries=3

	local version
	for version in 8.4 8.2; do
		if apt_has "php$version-fpm"; then
			php_version=$version
			break
		fi
	done
	[[ -n $php_version ]] || die "Neither PHP 8.4 nor PHP 8.2 is available from this machine's package sources."

	# PHP's extensions are those WordPress's hosting handbook lists, Imagick included. The bare php
	# package is never named: it would bring Apache.
	local packages=(
		nginx mariadb-server ffmpeg curl ca-certificates tzdata
		"php$php_version-fpm" "php$php_version-cli" "php$php_version-mysql" "php$php_version-curl"
		"php$php_version-xml" "php$php_version-mbstring" "php$php_version-intl" "php$php_version-zip"
		"php$php_version-gd" "php$php_version-bcmath" "php$php_version-opcache"
		php-imagick php-igbinary php-apcu
		fail2ban unattended-upgrades
	)
	# Debian 13 moved the old time zone names WordPress still lists into their own package.
	if apt_has tzdata-legacy; then
		packages+=(tzdata-legacy)
	fi
	if [[ $site_access == domain ]]; then
		packages+=(certbot)
	fi
	# A configuration file already on the machine is kept, rather than asked about.
	apt-get install -y -q --no-install-recommends -o Acquire::Retries=3 \
		-o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold "${packages[@]}"
}

make_folders() {
	step "Making creel's folders"
	mkdir -p "$SITE_DIR" "$WORDPRESS_DIR" "$TEMP_DIR" "$BACKUPS_DIR" "$TOOLS_DIR" "$ACME_DIR"
	chown root:root "$SITE_DIR" "$BACKUPS_DIR" "$TOOLS_DIR" "$ACME_DIR"
	chmod 755 "$SITE_DIR" "$TOOLS_DIR" "$ACME_DIR"
	chmod 700 "$BACKUPS_DIR"
	chown -R www-data:www-data "$WORDPRESS_DIR" "$TEMP_DIR"
	chmod 755 "$WORDPRESS_DIR"
	chmod 700 "$TEMP_DIR"
}

configure_php() {
	step "Setting PHP's limits"
	cat > "/etc/php/$php_version/fpm/conf.d/90-creel.ini" <<-EOF
		; creel's PHP settings, written by creel's install script (install/install.sh) on every run.
		memory_limit = 256M
		upload_max_filesize = 128M
		post_max_size = 128M
		; Debian 13 keeps /tmp in memory, so uploads wait on the disk instead.
		upload_tmp_dir = $TEMP_DIR
	EOF
	systemctl enable "php$php_version-fpm"
	systemctl restart "php$php_version-fpm"
}

install_tools() {
	step "Installing WP-CLI $WP_CLI_VERSION and creel's ffmpeg"
	if ! sha512_matches "$WP_CLI_PHAR" "$WP_CLI_SHA512"; then
		curl -fsSL --retry 3 -o "$work_dir/wp-cli.phar" \
			"https://github.com/wp-cli/wp-cli/releases/download/v$WP_CLI_VERSION/wp-cli-$WP_CLI_VERSION.phar"
		sha512_matches "$work_dir/wp-cli.phar" "$WP_CLI_SHA512" \
			|| die "The WP-CLI download doesn't match its pinned SHA-512, so it wasn't installed."
		install -m 644 -o root -g root "$work_dir/wp-cli.phar" "$WP_CLI_PHAR"
	fi

	cat > "$WP_COMMAND" <<-EOF
		#!/bin/sh
		# WP-CLI on creel's site, written by creel's install script (install/install.sh) on every run.
		# It runs the pinned WP-CLI as www-data, which owns the site's files. Run it as root, such as:
		# wp plugin list
		cd / || exit 1
		export WP_CLI_CACHE_DIR=$TEMP_DIR/wp-cli
		if [ "\$(id -u)" = 0 ]; then
		    exec runuser -u www-data -- env WP_CLI_CACHE_DIR="\$WP_CLI_CACHE_DIR" php $WP_CLI_PHAR --path=$WORDPRESS_DIR "\$@"
		fi
		if [ "\$(id -un)" = www-data ]; then
		    exec php $WP_CLI_PHAR --path=$WORDPRESS_DIR "\$@"
		fi
		echo "Run wp as root." >&2
		exit 1
	EOF
	chmod 755 "$WP_COMMAND"

	# creel runs ffmpeg through this, as CREEL_FFMPEG in wp-config.php names it.
	cat > "$FFMPEG_WRAPPER" <<-'EOF'
		#!/bin/bash
		# ffmpeg for creel, written by creel's install script (install/install.sh) on every run.
		# wp-config.php names it as CREEL_FFMPEG. It runs Debian's ffmpeg at the lowest priority and
		# on at most half the machine's processors, so making a video's web version never slows the
		# site's pages.
		PATH=/usr/sbin:/usr/bin:/sbin:/bin
		threads=$(( $(nproc) / 2 ))
		if (( threads < 1 )); then
		    threads=1
		fi
		# A file's -threads goes just before it: before an input (-i), it limits the decoder, and
		# before the output, the encoder. creel always names its output file last.
		arguments=()
		position=0
		previous=
		for argument in "$@"; do
		    position=$(( position + 1 ))
		    if [[ $argument == -i ]] || { (( position == $# )) && [[ $argument != -* && $previous != -i ]]; }; then
		        arguments+=(-threads "$threads")
		    fi
		    arguments+=("$argument")
		    previous=$argument
		done
		exec nice -n 19 ffmpeg -filter_threads "$threads" "${arguments[@]}"
	EOF
	chmod 755 "$FFMPEG_WRAPPER"
}

wp() {
	"$WP_COMMAND" "$@"
}

# A string as MariaDB reads it between single quotes.
sql_string() {
	local value=${1//\\/\\\\}
	printf '%s' "${value//\'/\'\'}"
}

set_up_database() {
	step "Setting up the database"
	systemctl enable --now mariadb

	# The password lives only in wp-config.php, so a re-run reads it there.
	if [[ -f $WORDPRESS_DIR/wp-config.php ]]; then
		db_password=$(wp config get DB_PASSWORD)
	fi
	if [[ -z $db_password ]]; then
		db_password=$(random_password)
	fi
	local password
	password=$(sql_string "$db_password")
	# MariaDB's root signs in through its socket. The statements go through standard input, so the
	# password never shows in a command line.
	mariadb <<-EOF
		CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4;
		CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$password';
		ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$password';
		GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
	EOF
}

install_wordpress() {
	step "Installing WordPress"
	if [[ ! -f $WORDPRESS_DIR/wp-includes/version.php ]]; then
		wp core download --locale=en_US --force
	fi
	if [[ ! -f $WORDPRESS_DIR/wp-config.php ]]; then
		# WP-CLI writes a stand-in for the password, which the shell replaces: the password never
		# shows in a command line or the log. (WP-CLI's --prompt prints the command, password and all.)
		wp config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass=creel-password-stand-in \
			--dbhost=localhost --dbcharset=utf8mb4 --skip-check
		local config
		config=$(< "$WORDPRESS_DIR/wp-config.php")
		[[ $config == *"'creel-password-stand-in'"* ]] || die "WP-CLI wrote a wp-config.php without the database password's stand-in."
		printf '%s\n' "${config/"'creel-password-stand-in'"/"'$db_password'"}" > "$WORDPRESS_DIR/wp-config.php"
	fi
	# A timer runs scheduled jobs (WP-Cron) every minute, rather than visits to the site.
	wp config set DISABLE_WP_CRON true --raw --type=constant
	wp config set WP_TEMP_DIR "$TEMP_DIR" --type=constant
	wp config set CREEL_FFMPEG "$FFMPEG_WRAPPER" --type=constant
	# No editing themes' and plugins' code in wp-admin: whoever steals a sign-in can't run their own.
	wp config set DISALLOW_FILE_EDIT true --raw --type=constant
	chmod 640 "$WORDPRESS_DIR/wp-config.php"

	# A new site's first steps are marked as undone until they're all done, so a run that stops among
	# them leaves them for the next run.
	if ! wp core is-installed; then
		touch "$NEW_SITE_MARKER"
		# The admin gets a stand-in password, then the real one through standard input, so that one
		# never shows in a command line or the log.
		wp core install --url="$site_url" --title="$site_title" --admin_user="$admin_user" \
			--admin_email="$admin_email" --admin_password="$(random_password)" --skip-email
	fi
	if [[ -f $NEW_SITE_MARKER ]]; then
		admin_password=$(random_password)
		local user_id
		user_id=$(wp user get "$admin_user" --field=ID)
		wp eval "wp_set_password( trim( fgets( STDIN ) ), $user_id );" <<< "$admin_password"
		save_credentials
		remove_samples
		wp option update timezone_string "$time_zone"
		wp rewrite structure '/%postname%/'
		rm "$NEW_SITE_MARKER"
	fi
}

save_credentials() {
	(
		umask 077
		cat > "$CREDENTIALS_FILE" <<-EOF
			# creel's site: the WordPress admin password that creel's install script made. Keep it private.
			Username: $admin_user
			Password: $admin_password
		EOF
	)
	chmod 600 "$CREDENTIALS_FILE"
}

# WordPress's sample post, page and comment, Hello Dolly and Akismet.
remove_samples() {
	local ids plugin
	ids=$(wp post list --post_type=post,page --post_status=any --post_name__in=hello-world,sample-page --format=ids)
	if [[ -n $ids ]]; then
		# shellcheck disable=SC2086 # One argument per ID.
		wp post delete $ids --force
	fi
	ids=$(wp comment list --format=ids)
	if [[ -n $ids ]]; then
		# shellcheck disable=SC2086 # One argument per ID.
		wp comment delete $ids --force
	fi
	for plugin in hello akismet; do
		if wp plugin is-installed "$plugin"; then
			wp plugin delete "$plugin"
		fi
	done
}

# Rewrites one address everywhere WordPress stores it, but not where it's only the start of a
# longer one (http://192.168.1.5 in http://192.168.1.50).
replace_address() {
	local to=${2//\\/\\\\}
	wp search-replace "\\Q$1\\E(?![A-Za-z0-9.-])" "${to//\$/\\\$}" --regex --regex-delimiter='~' \
		--skip-columns=guid --report-changed-only
}

move_site() {
	local old
	old=$(wp option get home)
	if [[ $old == "$site_url" ]]; then
		return 0
	fi
	step "Moving the site from $old to $site_url"
	replace_address "$old" "$site_url"
	# As JSON writes it, in blocks' attributes.
	replace_address "${old//\//\\/}" "${site_url//\//\\/}"
	wp option update home "$site_url"
	wp option update siteurl "$site_url"
}

# Downloads creel.zip from the release for the checked-out tag, or else the latest release, and
# checks it against the SHA-256 digest GitHub publishes for it.
download_release() {
	local destination=$1 tag api release fields name url digest
	tag=$(checked_out_tag)
	if [[ -n $tag ]]; then
		api=https://api.github.com/repos/$CREEL_REPOSITORY/releases/tags/$tag
	else
		api=https://api.github.com/repos/$CREEL_REPOSITORY/releases/latest
	fi
	if ! release=$(curl -fsSL --retry 3 -H 'Accept: application/vnd.github+json' "$api"); then
		if [[ -n $tag ]]; then
			die "GitHub has no release of creel for the checked-out tag $tag."
		fi
		die "creel has no release on GitHub yet, so there's nothing to install. A creel.zip can be installed with --zip."
	fi
	# shellcheck disable=SC2016 # PHP code, with PHP's variables.
	fields=$(php -r '
		$release = json_decode( stream_get_contents( STDIN ), true );
		foreach ( $release["assets"] ?? array() as $asset ) {
			if ( "creel.zip" === $asset["name"] ) {
				echo $release["tag_name"], " ", $asset["browser_download_url"], " ", $asset["digest"] ?? "-";
				exit( 0 );
			}
		}
		exit( 1 );' <<< "$release") || die "The creel release on GitHub has no creel.zip."
	read -r name url digest <<< "$fields"
	[[ $digest == sha256:* ]] || die "GitHub publishes no SHA-256 digest for creel.zip in release $name, so it can't be checked."

	say "Downloading creel.zip from release $name."
	curl -fsSL --retry 3 -o "$destination" "$url"
	[[ $(sha256sum < "$destination") == "${digest#sha256:}  -" ]] \
		|| die "The creel.zip downloaded doesn't match the SHA-256 digest GitHub publishes for it, so it wasn't installed."
}

# The version in a creel.zip's plugin header.
zip_version() {
	# shellcheck disable=SC2016 # PHP code, with PHP's variables.
	php -r '
		$zip = new ZipArchive();
		if ( true !== $zip->open( $argv[1] ) ) {
			exit( 1 );
		}
		$main = $zip->getFromName( "creel/creel.php" );
		if ( false === $main || ! preg_match( "/^[ \t\/*#@]*Version:[ \t]*(\S+)/mi", $main, $match ) ) {
			exit( 1 );
		}
		echo $match[1];' -- "$1"
}

version_newer() {
	# shellcheck disable=SC2016 # PHP code, with PHP's variables.
	php -r 'exit( version_compare( $argv[1], $argv[2], ">" ) ? 0 : 1 );' -- "$1" "$2"
}

install_creel() {
	step "Installing creel"
	local zip=$work_dir/creel.zip origin=$zip_option version installed=
	if [[ -n $zip_option ]]; then
		cp -- "$zip_option" "$zip"
	else
		origin="The release's creel.zip"
		download_release "$zip"
	fi
	version=$(zip_version "$zip") || die "$origin isn't a creel.zip: it has no creel/creel.php with a version."

	if wp plugin is-installed creel; then
		installed=$(wp plugin get creel --field=version)
	fi
	if [[ -n $installed ]] && version_newer "$installed" "$version"; then
		say "creel $installed is installed, which is newer than $version, so it's kept."
	else
		install -m 600 -o www-data -g www-data "$zip" "$TEMP_DIR/creel.zip"
		wp plugin install "$TEMP_DIR/creel.zip" --force
		rm -f "$TEMP_DIR/creel.zip"
	fi
	if ! wp plugin is-active creel; then
		wp plugin activate creel
	fi
	wp rewrite flush
}

# FluentSMTP, installed and switched on once, to be set up in wp-admin. A re-run leaves it as the
# owner left it, unless it's gone.
install_fluentsmtp() {
	if [[ $fluentsmtp != yes ]] || wp plugin is-installed fluent-smtp; then
		return 0
	fi
	step "Installing the FluentSMTP email plugin"
	wp plugin install fluent-smtp --activate
}

# nginx serves the site the way visitors reach it (site_access), hardened, with limits on signing
# in and liking, and turning away the visitors fail2ban blocks.
configure_nginx() {
	step "Setting up nginx"
	if [[ ! -f $BLOCKLIST ]]; then
		blocklist_header > "$BLOCKLIST"
		chmod 644 "$BLOCKLIST"
	fi
	write_nginx_site
	ln -sfn "$NGINX_SITE" /etc/nginx/sites-enabled/creel
	rm -f /etc/nginx/sites-enabled/default
	nginx -t
	systemctl enable nginx
	systemctl reload-or-restart nginx
}

# At a domain, the site is served over HTTPS once it has a certificate, and until then only
# answers Let's Encrypt's checks.
write_nginx_site() {
	local domain
	domain=$(site_host)
	{
		nginx_head
		if [[ $site_access == proxy ]]; then
			nginx_proxy_trust
		fi
		if [[ $site_access != domain ]]; then
			nginx_site_server 80 _
		else
			nginx_redirect_server "$domain"
			if [[ -f /etc/letsencrypt/live/$domain/fullchain.pem ]]; then
				nginx_site_server 443 "$domain"
			fi
		fi
	} > "$NGINX_SITE.new"
	mv "$NGINX_SITE.new" "$NGINX_SITE"
}

# The site's settings that come before its servers: the limits' zones and the visitors fail2ban blocks.
nginx_head() {
	cat <<-EOF
		# creel's site, written by creel's install script (install/install.sh) on every run, from the
		# answers in $ANSWERS_FILE.

		# Signing in (a POST to wp-login.php): a few tries in a row from each visitor, then one every
		# 10 seconds. fail2ban blocks a visitor turned away 10 times in 10 minutes
		# (/etc/fail2ban/jail.d/creel.local).
		map "\$request_method \$uri" \$creel_sign_in {
		    "POST /wp-login.php" \$binary_remote_addr;
		    default "";
		}
		limit_req_zone \$creel_sign_in zone=creel_login:10m rate=6r/m;

		# Liking and unliking (creel/v1/likes/<id>, which takes nothing but POST and DELETE): about 30
		# a minute from each visitor, however the request names it, in its path or its query, and
		# whatever its method says, as WordPress lets a request say it's another.
		map "\$uri?\$args" \$creel_like {
		    "~*creel(/|%2F)v1(/|%2F)likes(/|%2F)[0-9]" \$binary_remote_addr;
		    default "";
		}
		limit_req_zone \$creel_like zone=creel_likes:10m rate=30r/m;

		# The visitors fail2ban blocks, whom every page turns away.
		geo \$creel_blocked {
		    default 0;
		    include $BLOCKLIST;
		}
	EOF
}

# Only the proxies (proxy_addresses) may say which visitor a request carries, in X-Forwarded-For,
# and that the visitor used HTTPS, in X-Forwarded-Proto.
nginx_proxy_trust() {
	local address addresses=()
	read -r -a addresses <<< "$proxy_addresses"
	cat <<-EOF

		# Requests from the proxies or tunnels that visitors come through.
		geo \$realip_remote_addr \$creel_from_proxy {
		    default 0;
	EOF
	for address in "${addresses[@]}"; do
		printf '    %s 1;\n' "$address"
	done
	cat <<-EOF
		}
		map "\$creel_from_proxy \$http_x_forwarded_proto" \$creel_https {
		    "~*^1 https" on;
		    default "";
		}
	EOF
}

nginx_listen() {
	printf '    listen %s default_server;\n' "$1"
	if [[ -e /proc/net/if_inet6 ]]; then
		printf '    listen [::]:%s default_server;\n' "$1"
	fi
}

# Whether nginx takes "http2 on;", which nginx 1.25.1 brought in for "listen ... http2".
nginx_takes_http2_directive() {
	local version
	version=$(nginx -v 2>&1)
	dpkg --compare-versions "${version##*/}" ge 1.25.1
}

# At a domain, plain HTTP answers Let's Encrypt's checks and sends everything else to HTTPS.
nginx_redirect_server() {
	printf '\nserver {\n'
	nginx_listen 80
	cat <<-EOF
		    server_name _;

		    if (\$creel_blocked) {
		        return 403;
		    }

		    # Let's Encrypt checks that the domain is this machine's by fetching a file certbot puts here.
		    location ^~ /.well-known/acme-challenge/ {
		        root $ACME_DIR;
		        default_type text/plain;
		    }

		    location / {
		        return 301 https://$1\$request_uri;
		    }
		}
	EOF
}

# The site, over plain HTTP (port 80, any name) or HTTPS (port 443, the domain's certificate).
nginx_site_server() {
	local port=$1 name=$2 address addresses=()
	printf '\nserver {\n'
	if [[ $port == 443 ]]; then
		if nginx_takes_http2_directive; then
			nginx_listen '443 ssl'
			say '    http2 on;'
		else
			nginx_listen '443 ssl http2'
		fi
		cat <<-EOF
			    server_name $name;

			    ssl_certificate /etc/letsencrypt/live/$name/fullchain.pem;
			    ssl_certificate_key /etc/letsencrypt/live/$name/privkey.pem;
			    ssl_protocols TLSv1.2 TLSv1.3;
			    ssl_session_cache shared:creel_tls:10m;
			    ssl_session_timeout 1d;
		EOF
	else
		nginx_listen "$port"
		say "    server_name $name;"
	fi

	if [[ $site_access == proxy ]]; then
		read -r -a addresses <<< "$proxy_addresses"
		say "" "    # The visitor a proxy's request carries is the one nginx sees, limits and blocks."
		for address in "${addresses[@]}"; do
			printf '    set_real_ip_from %s;\n' "$address"
		done
		say '    real_ip_header X-Forwarded-For;' '    real_ip_recursive on;'
	fi

	cat <<-EOF

		    if (\$creel_blocked) {
		        return 403;
		    }

		    root $WORDPRESS_DIR;
		    index index.php;

		    # Uploads up to PHP's limit.
		    client_max_body_size 128m;

		    # Text is sent compressed, creel's species list (JSON) included.
		    gzip_vary on;
		    gzip_types text/css text/plain text/xml application/javascript application/json application/xml application/rss+xml image/svg+xml;

		    limit_req zone=creel_login burst=5 nodelay;
		    limit_req zone=creel_likes burst=10 nodelay;
		    limit_req_status 429;

		    # Kept video originals still hold where they were filmed.
		    location ^~ /wp-content/uploads/creel-originals/ {
		        deny all;
		    }

		    # Hidden files, such as .git and .env, are never served.
		    location ~ /\. {
		        deny all;
		    }

		    # Nor are PHP files among uploads, which are never run either.
		    location ~* ^/wp-content/uploads/.*\.(php[0-9]*|phtml|phar)\$ {
		        deny all;
		    }

		    # WordPress's XML-RPC, which creel doesn't use and attackers guess passwords through.
		    location = /xmlrpc.php {
		        deny all;
		    }

		    location / {
		        try_files \$uri \$uri/ /index.php?\$args;
		    }

		    location ~ \.php\$ {
		        include snippets/fastcgi-php.conf;
		        fastcgi_pass unix:/run/php/php$php_version-fpm.sock;
	EOF
	if [[ $site_access == proxy ]]; then
		cat <<-EOF
			        # HTTPS when a proxy says the visitor used it.
			        fastcgi_param HTTPS \$creel_https if_not_empty;
		EOF
	fi
	say '    }' '}'
}

# A certificate from Let's Encrypt for the site's domain, which Debian's certbot.timer renews,
# reloading nginx after.
get_certificate() {
	if [[ $site_access != domain ]]; then
		forget_old_certificate
		return 0
	fi
	step "Getting a certificate from Let's Encrypt"
	local domain old
	domain=$(site_host)
	mkdir -p /etc/letsencrypt/renewal-hooks/deploy
	cat > /etc/letsencrypt/renewal-hooks/deploy/creel-nginx <<-'EOF'
		#!/bin/sh
		# nginx takes up a renewed certificate. Written by creel's install script (install/install.sh)
		# on every run.
		exec systemctl reload nginx
	EOF
	chmod 755 /etc/letsencrypt/renewal-hooks/deploy/creel-nginx

	if ! certbot certonly --non-interactive --agree-tos --no-eff-email --email "$certificate_email" \
		--webroot --webroot-path "$ACME_DIR" --cert-name "$domain" --domain "$domain" --keep-until-expiring; then
		die "Let's Encrypt gave no certificate for $domain. Check that the domain points at this machine's public" \
			"address and that your router forwards ports 80 and 443 to this machine, then run the script again."
	fi
	systemctl enable --now certbot.timer
	forget_old_certificate

	write_nginx_site
	nginx -t
	systemctl reload nginx
}

# The certificate for the domain the site was at, which certbot would go on trying to renew once
# the site has moved, or is no longer reached at its domain.
forget_old_certificate() {
	local old=${saved_site_url#*://}
	if [[ $saved_site_url != https://* || ! -d /etc/letsencrypt/live/$old ]]; then
		return 0
	fi
	if [[ $site_access != domain || $old != "$(site_host)" ]]; then
		certbot delete --non-interactive --cert-name "$old"
	fi
}

# The header of the list of visitors fail2ban blocks, which its command keeps.
blocklist_header() {
	say "# The visitors fail2ban blocks, whom nginx turns away: a line each, \"<address> 1;\"." \
		"# Written by $BLOCKLIST_COMMAND, which fail2ban runs. Lift every block with: fail2ban-client unban --all"
}

# fail2ban blocks a visitor whom nginx's sign-in limit turned away 10 times within 10 minutes, for an
# hour. nginx enforces the block, so it works behind proxies, which are never blocked.
set_up_fail2ban() {
	step "Setting up fail2ban"
	cat > "$BLOCKLIST_COMMAND" <<-EOF
		#!/bin/bash
		# The visitors fail2ban blocks, in $BLOCKLIST, whom nginx turns away. Written by creel's
		# install script (install/install.sh) on every run. fail2ban runs it as root:
		# add <address>, remove <address> or clear. It keeps the list's comments.
		list=$BLOCKLIST
	EOF
	cat >> "$BLOCKLIST_COMMAND" <<-'EOF'
		set -euo pipefail
		PATH=/usr/sbin:/usr/bin:/sbin:/bin
		exec 9> /run/creel-blocklist.lock
		flock 9
		case ${1-} in
		    add | remove)
		        if [[ ! ${2-} =~ ^[0-9A-Fa-f.:]+$ ]]; then
		            echo "Not an IP address: ${2-}" >&2
		            exit 1
		        fi
		        { grep -vxF -- "$2 1;" "$list" || true; } > "$list.new"
		        if [[ $1 == add ]]; then
		            printf '%s 1;\n' "$2" >> "$list.new"
		        fi
		        ;;
		    clear) { grep '^#' "$list" || true; } > "$list.new" ;;
		    *)
		        echo "Usage: $0 add <address>, $0 remove <address> or $0 clear" >&2
		        exit 1
		        ;;
		esac
		chmod 644 "$list.new"
		mv "$list.new" "$list"
		systemctl try-reload-or-restart nginx
	EOF
	chmod 755 "$BLOCKLIST_COMMAND"

	cat > /etc/fail2ban/action.d/creel-nginx.conf <<-EOF
		# Blocks a visitor in nginx. Written by creel's install script (install/install.sh) on every run.
		[Definition]
		actionstart = $BLOCKLIST_COMMAND clear
		actionstop = $BLOCKLIST_COMMAND clear
		actioncheck =
		actionban = $BLOCKLIST_COMMAND add <ip>
		actionunban = $BLOCKLIST_COMMAND remove <ip>
	EOF
	cat > /etc/fail2ban/jail.d/creel.local <<-EOF
		# Written by creel's install script (install/install.sh) on every run, from the answers in
		# $ANSWERS_FILE.

		# fail2ban guards the site's sign-in alone. Debian's own jail for SSH is off: it would block in
		# a firewall the script doesn't install, and its log is missing on Debian 12, which stops
		# fail2ban starting.
		[sshd]
		enabled = false

		# A visitor whom nginx's sign-in limit turns away 10 times within 10 minutes is blocked for an
		# hour, by nginx, so that it works behind proxies. This machine and the proxies never are.
		[creel-login]
		enabled = true
		backend = polling
		filter = nginx-limit-req[ngx_limit_req_zones=creel_login]
		logpath = /var/log/nginx/error.log
		maxretry = 10
		findtime = 10m
		bantime = 1h
		ignoreip = 127.0.0.1/8 ::1 $proxy_addresses
		action = creel-nginx
	EOF
	systemctl enable fail2ban
	systemctl restart fail2ban
	local tries=0
	until fail2ban-client status creel-login > /dev/null 2>&1; do
		(( ++tries < 30 )) || die "fail2ban didn't start. journalctl -u fail2ban says why."
		sleep 1
	done
}

# Automatic updates (updates), Debian's through unattended-upgrades and WordPress's own. creel
# itself is always updated by hand: its auto-update is never turned on.
set_up_updates() {
	step "Setting up automatic updates"
	local periodic=1 reboot=false core=minor
	# shellcheck disable=SC2016 # unattended-upgrades fills in ${distro_codename} itself.
	local patterns=(
		'origin=Debian,codename=${distro_codename},label=Debian-Security'
		'origin=Debian,codename=${distro_codename}-security,label=Debian-Security'
	)
	case $updates in
		everything)
			reboot=true
			core=true
			# shellcheck disable=SC2016 # unattended-upgrades fills in ${distro_codename} itself.
			patterns+=(
				'origin=Debian,codename=${distro_codename},label=Debian'
				'origin=Raspberry Pi Foundation,codename=${distro_codename},label=Raspberry Pi Foundation'
			)
			;;
		off)
			periodic=0
			core=false
			;;
	esac

	{
		say "// creel's automatic updates ($updates). Written by creel's install script (install/install.sh)" \
			"// on every run, from the answers in $ANSWERS_FILE." \
			"APT::Periodic::Update-Package-Lists \"$periodic\";" \
			"APT::Periodic::Unattended-Upgrade \"$periodic\";" \
			'#clear Unattended-Upgrade::Origins-Pattern;' \
			'Unattended-Upgrade::Origins-Pattern {'
		printf '    "%s";\n' "${patterns[@]}"
		say '};' \
			"Unattended-Upgrade::Automatic-Reboot \"$reboot\";" \
			'Unattended-Upgrade::Automatic-Reboot-Time "04:00";'
	} > /etc/apt/apt.conf.d/52creel-updates

	if [[ $core == minor ]]; then
		wp config set WP_AUTO_UPDATE_CORE minor --type=constant
	else
		wp config set WP_AUTO_UPDATE_CORE "$core" --raw --type=constant
	fi

	# Every theme updates itself, one installed later too, through a must-use plugin. Otherwise
	# themes' auto-updates are as the owner sets them in wp-admin.
	if [[ $updates == everything ]]; then
		install -d -o www-data -g www-data "${THEME_UPDATES_PLUGIN%/*}"
		cat > "$THEME_UPDATES_PLUGIN" <<-'EOF'
			<?php
			/**
			 * Plugin Name: creel's theme updates
			 * Description: Every theme updates itself, as creel's install script (install/install.sh) was answered. It writes this file on every run, or deletes it.
			 */

			add_filter( 'auto_update_theme', '__return_true' );
		EOF
		chown www-data:www-data "$THEME_UPDATES_PLUGIN"
	else
		rm -f "$THEME_UPDATES_PLUGIN"
	fi
}

set_up_scheduled_jobs() {
	step "Setting up scheduled jobs"
	cat > /etc/systemd/system/creel-cron.service <<-EOF
		# Written by creel's install script (install/install.sh) on every run.
		[Unit]
		Description=Run the due scheduled jobs (WP-Cron) of creel's site
		After=mariadb.service

		[Service]
		Type=oneshot
		User=www-data
		Group=www-data
		ExecStart=$WP_COMMAND cron event run --due-now --quiet
	EOF
	cat > /etc/systemd/system/creel-cron.timer <<-EOF
		# Written by creel's install script (install/install.sh) on every run.
		[Unit]
		Description=Run the due scheduled jobs (WP-Cron) of creel's site every minute

		[Timer]
		OnCalendar=minutely
		AccuracySec=5s

		[Install]
		WantedBy=timers.target
	EOF
	systemctl daemon-reload
	systemctl enable --now creel-cron.timer
}

# A compressed dump of the database every night, of which the newest 14 are kept in BACKUPS_DIR,
# which only root reads.
set_up_backups() {
	step "Setting up nightly backups"
	cat > "$BACKUP_COMMAND" <<-EOF
		#!/bin/bash
		# Dumps the database of creel's site into $BACKUPS_DIR, compressed, and keeps the newest
		# $KEPT_BACKUPS dumps. Written by creel's install script (install/install.sh) on every run.
		# creel-backup.timer runs it every night. For a dump now, such as before an update, run as
		# root: systemctl start creel-backup
		backups=$BACKUPS_DIR
		database=$DB_NAME
		kept=$KEPT_BACKUPS
	EOF
	cat >> "$BACKUP_COMMAND" <<-'EOF'
		set -euo pipefail
		PATH=/usr/sbin:/usr/bin:/sbin:/bin
		umask 077
		cd "$backups"
		name=creel-$(date +%Y-%m-%d-%H%M%S).sql.gz
		trap 'rm -f -- ".$name.partial"' EXIT
		mariadb-dump --single-transaction --quick --default-character-set=utf8mb4 "$database" | gzip > ".$name.partial"
		mv -- ".$name.partial" "$name"
		find . -maxdepth 1 -name 'creel-*.sql.gz' -printf '%f\n' | sort -r | tail -n "+$(( kept + 1 ))" | xargs -r rm --
	EOF
	chmod 700 "$BACKUP_COMMAND"

	cat > /etc/systemd/system/creel-backup.service <<-EOF
		# Written by creel's install script (install/install.sh) on every run.
		[Unit]
		Description=Dump the database of creel's site into $BACKUPS_DIR
		After=mariadb.service

		[Service]
		Type=oneshot
		ExecStart=$BACKUP_COMMAND
		Nice=10
		IOSchedulingClass=idle
	EOF
	cat > /etc/systemd/system/creel-backup.timer <<-EOF
		# Written by creel's install script (install/install.sh) on every run.
		[Unit]
		Description=Dump the database of creel's site every night

		[Timer]
		OnCalendar=*-*-* 03:00:00
		Persistent=true

		[Install]
		WantedBy=timers.target
	EOF
	systemctl daemon-reload
	systemctl enable --now creel-backup.timer
}

finish() {
	step "Done"
	if (( rerun )); then
		say "creel's site is checked and repaired."
	else
		say "creel's site is ready."
	fi
	say "" \
		"  Site:      $site_url" \
		"  Sign in:   $site_url/wp-admin/ as $admin_user" \
		""
	warn_plain_http
	case $site_access in
		proxy)
			say "Point the proxy or tunnel at http://$(machine_address), passing on the Host, X-Forwarded-For" \
				"and X-Forwarded-Proto headers. creel's README has a recipe for a Cloudflare Tunnel."
			;;
		domain) say "Let's Encrypt's certificate renews itself." ;;
	esac
	if [[ $fluentsmtp == yes ]]; then
		say "Set up FluentSMTP in wp-admin (Settings › FluentSMTP), so that the site can send email."
	fi
	say "The database is dumped every night into $BACKUPS_DIR: copy the dumps to another machine too."
	if [[ -z $admin_password ]]; then
		if [[ -f $CREDENTIALS_FILE ]]; then
			say "The admin password is in $CREDENTIALS_FILE."
		fi
		return 0
	fi
	say "The admin password is shown on the screen only, never in this log."
	stop_log
	printf '\n  Password:  %s\n\nIt isn'\''t shown again. It'\''s saved in %s, which only root can read.\n' \
		"$admin_password" "$CREDENTIALS_FILE"
}

main() {
	parse_arguments "$@"
	[[ $EUID -eq 0 ]] || die "Run creel's install script as root, such as: sudo bash $0"
	script_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
	cd /

	exec 9> /run/creel-install.lock
	flock -n 9 || die "creel's install script is already running."

	trap on_exit EXIT
	start_log "$@"
	trap on_error ERR

	if [[ -f $ANSWERS_FILE ]]; then
		rerun=1
	fi
	check_system

	default_answers
	if (( rerun )); then
		load_answers
	fi
	if [[ -n $url_option ]]; then
		site_url=$url_option
	fi
	if (( ! rerun && ! assume_yes )); then
		ask_questions
	fi
	check_answers
	show_summary
	confirm
	save_answers

	work_dir=$(mktemp -d)
	install_packages
	make_folders
	configure_php
	install_tools
	set_up_database
	install_wordpress
	move_site
	install_creel
	install_fluentsmtp
	configure_nginx
	get_certificate
	set_up_fail2ban
	set_up_updates
	set_up_scheduled_jobs
	set_up_backups
	finish
}

main "$@"
