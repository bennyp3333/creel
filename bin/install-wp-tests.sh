#!/usr/bin/env bash
# Sets up WordPress and WordPress's own PHPUnit test library for creel's integration tests.
#
# Usage: bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
#
#   db-host     localhost by default. Add a port as host:port, for example 127.0.0.1:10004.
#   wp-version  latest (the default), nightly, a branch such as 7.0 (its newest release),
#               or an exact release such as 7.0.3.
#
# WordPress goes to $WP_CORE_DIR and the test library to $WP_TESTS_DIR, both under the
# temp folder unless set. Run `composer test:integration` with the same WP_TESTS_DIR.
#
# The database must already exist. The tests empty it on every run, so never give it
# a real site's database.
#
# License: GPL-2.0-or-later

set -euo pipefail

if [ $# -lt 3 ]; then
	echo "Usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version]" >&2
	exit 1
fi

db_name=$1
db_user=$2
db_pass=$3
db_host=${4:-localhost}
wp_version=${5:-latest}

tmp_root=${TMPDIR:-/tmp}
WP_CORE_DIR=${WP_CORE_DIR:-${tmp_root%/}/wordpress}
WP_TESTS_DIR=${WP_TESTS_DIR:-${tmp_root%/}/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR%/}
WP_TESTS_DIR=${WP_TESTS_DIR%/}

# This script only replaces folders it made itself, which it marks with this file.
marker=.creel-installed-version

# Works out which WordPress to download, and which ref of wordpress-develop holds its test library.
resolve_version() {
	case $wp_version in
		nightly | trunk)
			version=nightly
			core_url=https://wordpress.org/nightly-builds/wordpress-latest.zip
			tests_ref=refs/heads/trunk
			return
			;;
	esac

	local releases
	releases=$(curl -fsSL https://api.wordpress.org/core/version-check/1.7/ | grep -o '"version":"[^"]*"' | cut -d '"' -f 4)

	case $wp_version in
		latest)
			version=$(printf '%s\n' "$releases" | head -n 1)
			;;
		[0-9]*.[0-9]*.[0-9]*)
			version=$wp_version
			;;
		[0-9]*.[0-9]*)
			version=$(printf '%s\n' "$releases" | grep -E "^${wp_version//./\\.}(\\.|$)" | sort -V | tail -n 1 || true)
			version=${version:-$wp_version}
			;;
		*)
			echo "Unknown WordPress version: $wp_version (use latest, nightly, 7.0 or 7.0.3)" >&2
			exit 1
			;;
	esac

	# wordpress.org names a branch's first release 7.2, and wordpress-develop tags it 7.2.0.
	local core_version tag
	case $version in
		*.*.*)
			core_version=${version%.0}
			tag=$version
			;;
		*)
			core_version=$version
			tag=$version.0
			;;
	esac

	core_url=https://wordpress.org/wordpress-$core_version.tar.gz
	tests_ref=refs/tags/$tag
}

# Empties a folder for a fresh install, refusing any folder this script didn't make.
prepare_dir() {
	local dir=$1
	if [ -e "$dir" ] && [ ! -f "$dir/$marker" ]; then
		echo "$dir already exists and wasn't made by this script. Remove it or choose another folder." >&2
		exit 1
	fi
	rm -rf "$dir"
	mkdir -p "$dir"
	# Marked at once, so a run that fails halfway can still be redone.
	echo incomplete > "$dir/$marker"
}

# True when a folder already holds this version, except nightly, which is always fetched again.
is_current() {
	[ "$version" != nightly ] && [ -f "$1/$marker" ] && [ "$(cat "$1/$marker")" = "$version" ]
}

install_core() {
	if is_current "$WP_CORE_DIR"; then
		echo "WordPress $version is already in $WP_CORE_DIR"
		return
	fi

	echo "Downloading WordPress $version"
	local work
	work=$(mktemp -d)
	case $core_url in
		*.zip)
			curl -fsSL "$core_url" -o "$work/wordpress.zip"
			unzip -q "$work/wordpress.zip" -d "$work"
			;;
		*)
			curl -fsSL "$core_url" | tar -xz -C "$work"
			;;
	esac

	prepare_dir "$WP_CORE_DIR"
	cp -R "$work/wordpress/." "$WP_CORE_DIR/"
	rm -rf "$work"
	echo "$version" > "$WP_CORE_DIR/$marker"
}

# The WordPress Importer, which the tests of moving a journal run as Tools › Import and `wp import`
# do. Pinned and hash-checked, in WordPress's plugins folder.
importer_version=0.9.7
importer_sha256=d1b4d5c516351a5433fd98a58e1ff965c7822048d63de38840b6c7c506f422a6

install_importer() {
	local dir=$WP_CORE_DIR/wp-content/plugins/wordpress-importer
	if [ -f "$dir/$marker" ] && [ "$(cat "$dir/$marker")" = "$importer_version" ]; then
		echo "WordPress Importer $importer_version is already in $dir"
		return
	fi

	echo "Downloading WordPress Importer $importer_version"
	local work
	work=$(mktemp -d)
	curl -fsSL "https://downloads.wordpress.org/plugin/wordpress-importer.$importer_version.zip" -o "$work/importer.zip"
	if ! echo "$importer_sha256  $work/importer.zip" | sha256sum -c --status; then
		echo "The WordPress Importer download doesn't match its SHA-256 digest." >&2
		exit 1
	fi
	unzip -q "$work/importer.zip" -d "$work"

	prepare_dir "$dir"
	cp -R "$work/wordpress-importer/." "$dir/"
	rm -rf "$work"
	echo "$importer_version" > "$dir/$marker"
}

install_test_library() {
	if is_current "$WP_TESTS_DIR"; then
		echo "WordPress $version's test library is already in $WP_TESTS_DIR"
		return
	fi

	echo "Downloading WordPress $version's test library"
	local work
	work=$(mktemp -d)
	git -C "$work" init -q
	git -C "$work" remote add origin https://github.com/WordPress/wordpress-develop.git
	# No leading slashes: Git Bash on Windows would turn them into C:/Program Files/Git/...
	# Patterns with a slash in the middle are anchored to the repository's root anyway.
	git -C "$work" sparse-checkout set --no-cone tests/phpunit/includes/ tests/phpunit/data/ wp-tests-config-sample.php
	git -C "$work" fetch -q --depth 1 --filter=blob:none origin "$tests_ref"
	git -C "$work" -c advice.detachedHead=false checkout -q FETCH_HEAD

	prepare_dir "$WP_TESTS_DIR"
	mv "$work/tests/phpunit/includes" "$work/tests/phpunit/data" "$work/wp-tests-config-sample.php" "$WP_TESTS_DIR/"
	rm -rf "$work"
	echo "$version" > "$WP_TESTS_DIR/$marker"
}

# Escapes a value for the right-hand side of a sed s||| command.
sed_escape() {
	printf '%s' "$1" | sed -e 's/[\\&|]/\\&/g'
}

write_config() {
	# PHP on Windows needs C:\... rather than Git Bash's /c/... paths. It's written with backslashes,
	# as on a real Windows site: WordPress takes C:/... for a relative path in places, such as when
	# it deletes an image's smaller sizes.
	local core_dir=$WP_CORE_DIR
	if command -v cygpath > /dev/null; then
		core_dir=$(cygpath -w "$WP_CORE_DIR")
	fi

	sed \
		-e "s|dirname( __FILE__ ) . '/src/'|'$(sed_escape "$core_dir")/'|" \
		-e "s|__DIR__ . '/src/'|'$(sed_escape "$core_dir")/'|" \
		-e "s|youremptytestdbnamehere|$(sed_escape "$db_name")|" \
		-e "s|yourusernamehere|$(sed_escape "$db_user")|" \
		-e "s|yourpasswordhere|$(sed_escape "$db_pass")|" \
		-e "s|'localhost'|'$(sed_escape "$db_host")'|" \
		"$WP_TESTS_DIR/wp-tests-config-sample.php" > "$WP_TESTS_DIR/wp-tests-config.php"

	if ! grep -qF "'$core_dir/'" "$WP_TESTS_DIR/wp-tests-config.php"; then
		echo "Couldn't point wp-tests-config.php at WordPress: its sample file has changed shape." >&2
		exit 1
	fi
}

resolve_version
install_core
install_importer
install_test_library
write_config
echo "Ready: WordPress $version in $WP_CORE_DIR, test library in $WP_TESTS_DIR"
