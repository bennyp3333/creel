#!/usr/bin/env bash
# Sets up Debian under WSL, once, for bin/wsl-check.sh: Docker Engine, ShellCheck, PHP with WP-CLI,
# Node at .nvmrc's version and what Playwright's Chromium needs. In PowerShell, in creel's folder:
#   wsl --install -d Debian       (then choose a Linux username and password, and type exit)
#   wsl -d Debian bash bin/wsl-setup.sh
#   wsl --shutdown                (WSL starts again with systemd, Docker and the docker group)
#
# License: GPL-2.0-or-later

set -Eeuo pipefail
cd "$(dirname "$0")/.."

sudo apt-get update -q
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -q --no-install-recommends \
	ca-certificates curl git xz-utils zip unzip docker.io docker-cli shellcheck \
	php-cli php-mbstring php-xml
sudo usermod --append --groups docker "$(id -un)"

# WSL starts systemd, and with it Docker, only when /etc/wsl.conf asks it to.
if ! grep -qx 'systemd=true' /etc/wsl.conf 2> /dev/null; then
	printf '[boot]\nsystemd=true\n' | sudo tee -a /etc/wsl.conf > /dev/null
fi

# Debian 13's systemd, which bin/debian-machine.sh's machines run, needs cgroup v2 alone, and WSL
# mounts v1 as well unless Windows' .wslconfig turns it off.
if [[ $(stat -fc %T /sys/fs/cgroup) != cgroup2fs ]]; then
	wslconfig=$(wslpath "$(cd /mnt/c && cmd.exe /c 'echo %USERPROFILE%' | tr -d '\r')")/.wslconfig
	if grep -qs kernelCommandLine "$wslconfig"; then
		echo "Add cgroup_no_v1=all to kernelCommandLine in $wslconfig, then run wsl --shutdown." >&2
	else
		printf '\n[wsl2]\nkernelCommandLine = cgroup_no_v1=all\n' >> "$wslconfig"
		echo "Added kernelCommandLine = cgroup_no_v1=all to $wslconfig."
	fi
fi

# Node comes from nodejs.org: Debian's is older than .nvmrc's.
node_major=$(tr -dc 0-9 < .nvmrc)
if [[ $(node --version 2> /dev/null) != "v$node_major."* ]]; then
	case $(dpkg --print-architecture) in
		amd64) arch=x64 ;;
		arm64) arch=arm64 ;;
		*) echo "nodejs.org has no Node for this machine." >&2; exit 1 ;;
	esac
	dist=https://nodejs.org/dist/latest-v$node_major.x
	sums=$(curl -fsSL "$dist/SHASUMS256.txt")
	tarball=$(grep -oE "node-v[0-9.]+-linux-$arch\.tar\.xz$" <<< "$sums")
	curl -fsSLo "/tmp/$tarball" "$dist/$tarball"
	(cd /tmp && grep " $tarball\$" <<< "$sums" | sha256sum --check --quiet)
	sudo tar -xJf "/tmp/$tarball" -C /usr/local --strip-components=1 --no-same-owner \
		--exclude='*/CHANGELOG.md' --exclude='*/README.md' --exclude='*/LICENSE'
	rm "/tmp/$tarball"
fi

if ! command -v wp > /dev/null; then
	phar=https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
	curl -fsSLo /tmp/wp-cli.phar "$phar"
	echo "$(curl -fsSL "$phar.sha512")  /tmp/wp-cli.phar" | sha512sum --check --quiet
	sudo install -m 755 /tmp/wp-cli.phar /usr/local/bin/wp
	rm /tmp/wp-cli.phar
fi

# The libraries Chromium needs, for the Playwright version package-lock.json pins.
playwright=$(node -p "require('./package-lock.json').packages['node_modules/playwright'].version")
(cd /tmp && sudo npx --yes "playwright@$playwright" install-deps chromium)

echo
echo "Done. Now restart WSL from PowerShell: wsl --shutdown"
