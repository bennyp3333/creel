#!/usr/bin/env bash
# Runs creel's Linux-only checks on a Windows PC, in Debian under WSL, with the scripts CI runs:
#   bin/wsl-check.sh browser [Playwright's arguments]  the browser tests, on a site the install script built
#   bin/wsl-check.sh install [12|13]                    the install script's checks (Debian 13 if not given)
#   bin/wsl-check.sh integration [7.0|latest|nightly]   the integration tests, on Debian 13 and MariaDB 11.8
# It checks the working copy as it stands, changes not yet committed included. It runs them on a copy
# on WSL's own disk (~/creel), so Linux's node_modules and the builds stay out of the Windows folder.
# One run at a time, as each resets that copy. Only amd64: the arm64 runs stay in CI.
# Set WSL up once first, with bin/wsl-setup.sh.
#
# License: GPL-2.0-or-later

set -Eeuo pipefail
cd "$(dirname "$0")/.."

# On Windows: saves the working copy as a commit on a private ref, then runs this script in WSL.
start_in_wsl() {
	local index tree
	index=$(mktemp)
	cp "$(git rev-parse --git-path index)" "$index"
	GIT_INDEX_FILE=$index git add --all
	tree=$(GIT_INDEX_FILE=$index git write-tree)
	rm "$index"
	git update-ref refs/wsl-check/snapshot "$(git commit-tree -p HEAD -m 'Working copy for bin/wsl-check.sh' "$tree")"
	MSYS_NO_PATHCONV=1 exec wsl.exe -d Debian --cd "$(pwd -W)" -- bash bin/wsl-check.sh --in-wsl "$@"
}

# In WSL: brings the copy up to the snapshot, then runs the check named.
check_in_wsl() {
	local check=${1:?Name the check: browser, install or integration.} copy=$HOME/creel
	shift
	if ! docker info > /dev/null 2>&1; then
		echo "Docker isn't running in WSL. Run bin/wsl-setup.sh, then wsl --shutdown, then try again." >&2
		exit 1
	fi

	# The copy keeps node_modules and vendor between runs, and rebuilds the rest.
	git init --quiet "$copy"
	git -C "$copy" fetch --quiet "$PWD" refs/wsl-check/snapshot
	git -C "$copy" checkout --quiet --force --detach FETCH_HEAD
	git -C "$copy" clean --quiet -ffdx -e node_modules -e vendor
	cd "$copy"

	case $check in
		browser)
			build_zip
			npx playwright install chromium
			bash bin/check-browser.sh 13 creel.zip "$@"
			;;
		install)
			build_zip
			bash bin/check-install.sh "${1:-13}" creel.zip
			;;
		integration)
			integration "$@"
			;;
		*)
			echo "Unknown check: $check. Name browser, install or integration." >&2
			exit 1
			;;
	esac
}

# Builds creel.zip as CI's zip job does.
build_zip() {
	local lock
	lock=$(sha256sum package-lock.json)
	if [[ $(cat node_modules/.wsl-check-lock 2> /dev/null) != "$lock" ]]; then
		npm ci --no-audit --no-fund
		echo "$lock" > node_modules/.wsl-check-lock
	fi
	npm run build
	wp i18n make-pot . languages/creel.pot --exclude=bin,node_modules,src,tests,vendor \
		--headers='{"Report-Msgid-Bugs-To":"https://github.com/bennyp3333/creel/issues"}'
	bash bin/build-zip.sh
}

# Runs the integration tests as CI's integration job does, in a Debian container beside a MariaDB one.
# The network and database stay global: the trap that removes them runs once the function has returned.
integration() {
	local wp=${1:-latest} image=creel-integration:debian-13
	network=creel-wsl-check database=creel-wsl-check-db
	docker build --quiet --tag "$image" - > /dev/null <<-'EOF'
		FROM mirror.gcr.io/library/debian:13
		# The packages CI's integration job installs.
		RUN apt-get update \
			&& DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
				ca-certificates curl git unzip \
				php-cli php-curl php-gd php-imagick php-intl php-mbstring php-mysql php-xml php-zip \
				composer ffmpeg \
			&& rm -rf /var/lib/apt/lists/*
	EOF
	docker rm --force "$database" > /dev/null 2>&1 || true
	docker network rm "$network" > /dev/null 2>&1 || true
	trap 'docker rm --force "$database" > /dev/null 2>&1; docker network rm "$network" > /dev/null 2>&1' EXIT
	docker network create "$network" > /dev/null
	docker run --detach --name "$database" --network "$network" --network-alias db \
		--env MARIADB_ROOT_PASSWORD=root --env MARIADB_DATABASE=wordpress_tests \
		mirror.gcr.io/library/mariadb:11.8 > /dev/null
	for _ in {1..60}; do
		docker exec "$database" healthcheck.sh --connect --innodb_initialized > /dev/null 2>&1 && break
		sleep 1
	done
	docker run --rm --network "$network" --user "$(id -u):$(id -g)" --volume "$PWD:/creel" --workdir /creel \
		--env HOME=/tmp --env WP_CORE_DIR=/tmp/wordpress --env WP_TESTS_DIR=/tmp/wordpress-tests-lib \
		--env CREEL_TESTS_NEED_HEIC=1 --env CREEL_TESTS_NEED_FFMPEG=1 \
		"$image" bash -ec "
			composer install --no-interaction --no-progress --quiet
			bash bin/install-wp-tests.sh wordpress_tests root root db $wp
			composer test:integration"
}

# Bash reads a script as it runs it, and the working copy, this file included, may change during a
# check: this last command is read whole, and exits, before any of it runs.
if [[ ${1-} == --in-wsl ]]; then
	shift
	check_in_wsl "$@"
	exit
else
	start_in_wsl "$@"
fi
