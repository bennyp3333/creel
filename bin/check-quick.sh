#!/usr/bin/env bash
# The checks of CI's PHP and JavaScript jobs, run on this computer in about a minute: PHP's syntax,
# the coding standards, the unit tests, the licences and ShellCheck. The Git pre-push hook runs it
# (.githooks/pre-push, turned on by `git config core.hooksPath .githooks`). Without ShellCheck here,
# it runs WSL's (bin/wsl-setup.sh installs it).
#
# License: GPL-2.0-or-later

set -Eeuo pipefail
cd "$(dirname "$0")/.."

find . \( -path ./vendor -o -path ./node_modules -o -path ./.git -o -path ./.claude \) -prune -o -name '*.php' -print0 |
	xargs -0 -n 1 -P 8 php -l -n > /dev/null
composer lint
composer test
npm run --silent lint
npm run --silent check-licenses
npm test --silent

if command -v shellcheck > /dev/null; then
	shellcheck bin/*.sh install/*.sh
else
	MSYS_NO_PATHCONV=1 wsl.exe -d Debian -- shellcheck bin/*.sh install/*.sh
fi
echo "Quick checks passed."
