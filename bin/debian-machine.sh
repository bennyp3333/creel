# shellcheck shell=bash
# A throwaway Debian machine for creel's install script (install/install.sh): a container that runs
# systemd, as an LXC or a VM does, so it's as near a fresh machine as a container gets. The install
# check (bin/check-install.sh) and the browser tests (bin/check-browser.sh) source it. They need
# Docker and the right to run a privileged container.
#
# License: GPL-2.0-or-later

machine=
# Every container started, all removed when the script exits.
containers=()

# Starts a fresh Debian <12|13> machine called <name>. It holds the install script as a clone holds
# it, though without .git, and <creel.zip>, at /root/creel/install and /root/creel.zip.
start_machine() {
	local debian=$1 zip=$3 image=creel-machine:debian-$1

	# mirror.gcr.io is Google's copy of Docker Hub, which sometimes refuses GitHub's runners.
	docker build --quiet --tag "$image" - <<-EOF
		FROM mirror.gcr.io/library/debian:$debian
		ENV container=docker
		# Docker's Debian images stop packages starting their services, which a real machine lets them do.
		RUN apt-get update \
			&& DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends systemd systemd-sysv \
			&& rm -rf /var/lib/apt/lists/* /usr/sbin/policy-rc.d
		STOPSIGNAL SIGRTMIN+3
		CMD ["/sbin/init"]
	EOF

	start_container "$2" --privileged --cgroupns=host \
		--volume /sys/fs/cgroup:/sys/fs/cgroup:rw --tmpfs /run --tmpfs /run/lock "$image"
	machine=$2

	on systemctl is-system-running --wait > /dev/null || true
	on mkdir -p /root/creel
	docker cp install "$machine:/root/creel/install"
	docker cp "$zip" "$machine:/root/creel.zip"
}

# Starts a container called <name> from Docker's options and image after it, such as a test server
# beside the machine.
start_container() {
	local name=$1
	shift
	docker rm --force "$name" > /dev/null 2>&1 || true
	docker run --detach --name "$name" "$@" > /dev/null
	containers+=("$name")
	trap remove_containers EXIT
}

# Shows what the machine logged if the script failed, then removes every container.
remove_containers() {
	local status=$?
	if (( status != 0 )) && [[ -n $machine ]]; then
		echo "::group::What the machine logged"
		docker exec "$machine" tail -n 100 /var/log/creel-install.log || true
		docker exec "$machine" journalctl --no-pager -n 60 -u nginx -u 'php*-fpm' -u mariadb -u creel-cron -u fail2ban || true
		docker exec "$machine" tail -n 30 /var/log/nginx/error.log || true
		docker exec "$machine" tail -n 30 /var/log/letsencrypt/letsencrypt.log || true
		echo "::endgroup::"
	fi
	docker rm --force "${containers[@]}" > /dev/null 2>&1 || true
	exit "$status"
}

# Runs a command on the machine.
on() {
	docker exec "$machine" "$@"
}

# A container's address on Docker's network, which this computer reaches it at: the machine's, or
# that of the container named.
machine_address() {
	docker inspect --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "${1:-$machine}"
}

# This computer's address on Docker's network, which the machine sees its requests come from.
this_computers_address() {
	docker inspect --format '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$machine"
}

run_install_script() {
	echo "::group::install/install.sh $*"
	on bash /root/creel/install/install.sh "$@"
	echo "::endgroup::"
}

# The admin's username or password, as the install script saved them: <Username|Password>.
saved_admin() {
	on sed -n "s/^$1: //p" /root/creel-credentials.txt
}
