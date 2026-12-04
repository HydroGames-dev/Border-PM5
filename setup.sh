#!/usr/bin/env bash
#
# Border-PM5 setup: installs everything needed and starts a test server with the plugin.
#
#  1. Downloads the PHP binary PocketMine-MP servers need (with all its extensions).
#  2. Downloads the latest Axolotl-PM (PocketMine-MP.phar).
#  3. Builds Border-PM5.phar from this folder and puts it in the server's plugins folder.
#  4. Starts the server. Join it with Minecraft at localhost, port 19132.
#
# Everything is installed in the .server folder (ignored by git), so nothing is installed system-wide.
# Running it again reuses what is already there and rebuilds the plugin.
#
# Usage: ./setup.sh [options]
#   --no-start          Install and build only, don't start the server.
#   --update            Download the latest Axolotl-PM and PHP binary again.
#   --dev               Also install Composer and the development tools, then run PHPStan and PHPUnit.
#   --test              Instead of an interactive server, run the smoke test: start the server, run /border
#                       commands from the console and check the output (what CI does).
#   --php-version <x>   PHP version of the downloaded binary (default: 8.4).
#   --php <path>        Use this PHP binary instead of downloading one (it needs PocketMine-MP's extensions).
#   --dir <path>        Where to install the server (default: .server in this folder).
#   -h, --help          Show this help.
#
# For Linux and macOS. On Windows, use setup.cmd (or setup.ps1) instead.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SERVER_DIR="$ROOT/.server"
PHP_VERSION="8.4"
PHP=""
START=1
UPDATE=0
DEV=0
TEST=0

SERVER_URL="https://github.com/axolotl-pm/PocketMine-MP/releases/latest/download/PocketMine-MP.phar"
PHP_REPO="axolotl-pm/PHP-Binaries"
COMPOSER_INSTALLER_URL="https://getcomposer.org/installer"
COMPOSER_SIGNATURE_URL="https://composer.github.io/installer.sig"

if [ -t 1 ]; then
	BOLD=$'\e[1m'; GREEN=$'\e[32m'; YELLOW=$'\e[33m'; RED=$'\e[31m'; RESET=$'\e[0m'
else
	BOLD=""; GREEN=""; YELLOW=""; RED=""; RESET=""
fi
step() { echo "${BOLD}${GREEN}==>${RESET}${BOLD} $*${RESET}"; }
note() { echo "    $*"; }
warn() { echo "${YELLOW}warning:${RESET} $*" >&2; }
fail() { echo "${RED}error:${RESET} $*" >&2; exit 1; }

usage() {
	#the comment at the top of this file
	awk 'NR > 2 && /^#/ { sub(/^# ?/, ""); print; next } NR > 2 { exit }' "${BASH_SOURCE[0]}"
}

while [ $# -gt 0 ]; do
	case "$1" in
		--no-start) START=0 ;;
		--update) UPDATE=1 ;;
		--dev) DEV=1 ;;
		--test) TEST=1 ;;
		--php-version) [ $# -ge 2 ] || fail "--php-version needs a version, like 8.4"; PHP_VERSION="$2"; shift ;;
		--php) [ $# -ge 2 ] || fail "--php needs the path of a PHP binary"; PHP="$2"; shift ;;
		--dir) [ $# -ge 2 ] || fail "--dir needs a folder"; SERVER_DIR="$2"; shift ;;
		-h|--help) usage; exit 0 ;;
		*) usage; echo; fail "unknown option: $1" ;;
	esac
	shift
done
[[ "$PHP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]] || fail "--php-version must look like 8.4"

need() {
	command -v "$1" > /dev/null 2>&1 || fail "$1 is needed. Install it with your package manager (for example: sudo apt install $1)."
}

# Downloads a URL to a file, with retries. Uses GITHUB_TOKEN for GitHub API requests when it is set (in CI).
download() {
	local url="$1" output="$2"
	local auth=()
	if [ -n "${GITHUB_TOKEN:-}" ] && [[ "$url" == https://api.github.com/* ]]; then
		auth=(-H "Authorization: Bearer $GITHUB_TOKEN")
	fi
	curl -fsSL --retry 3 --retry-delay 2 --connect-timeout 20 ${auth[@]+"${auth[@]}"} -o "$output" "$url"
}

need curl
need tar
mkdir -p "$SERVER_DIR"
SERVER_DIR="$(cd "$SERVER_DIR" && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# --- 1. PHP binary -------------------------------------------------------------------------------------

# Returns the name PocketMine-MP's PHP binaries use for this system, like Linux-x86_64 or MacOS-arm64.
platform() {
	local os arch
	case "$(uname -s)" in
		Linux) os="Linux" ;;
		Darwin) os="MacOS" ;;
		MINGW*|MSYS*|CYGWIN*) fail "on Windows, use setup.cmd instead." ;;
		*) fail "this script works on Linux and macOS." ;;
	esac
	case "$(uname -m)" in
		x86_64|amd64) arch="x86_64" ;;
		aarch64|arm64) arch="arm64" ;;
		*) fail "there is no PocketMine-MP PHP binary for $(uname -m) processors." ;;
	esac
	echo "$os-$arch"
}

# Prints the download URL of the PHP binary for this system.
find_php_download() {
	local platform="$1" tag="pm5-php-$PHP_VERSION-latest" urls url
	#ask GitHub which files the release has, so other names (such as aarch64 instead of arm64) are found too
	if download "https://api.github.com/repos/$PHP_REPO/releases/tags/$tag" "$TMP/release.json" 2> /dev/null; then
		urls="$(grep -o '"browser_download_url": *"[^"]*"' "$TMP/release.json" | sed 's/.*"\(https[^"]*\)"$/\1/' || true)"
		local os="${platform%%-*}" arch="${platform#*-}" pattern
		case "$arch" in
			arm64) pattern="$os-(arm64|aarch64)" ;;
			*) pattern="$os-(x86_64|x64|amd64)" ;;
		esac
		url="$(echo "$urls" | grep -E "$pattern" | grep -E '\.tar\.gz$' | grep -viE 'debug|symbols' | head -n 1 || true)"
		if [ -n "$url" ]; then
			echo "$url"
			return
		fi
		if [ -n "$urls" ]; then
			echo "Files in the $tag release:" >&2
			# shellcheck disable=SC2001
			echo "$urls" | sed 's/^/    /' >&2
			fail "there is no PHP $PHP_VERSION binary for $platform. Try another --php-version, or install PHP yourself and use --php."
		fi
	fi
	#the GitHub API can be rate limited: fall back to the usual file name
	echo "https://github.com/$PHP_REPO/releases/download/$tag/PHP-$PHP_VERSION-$platform-PM5.tar.gz"
}

install_php() {
	local platform url
	platform="$(platform)"
	step "Downloading PHP $PHP_VERSION for $platform"
	url="$(find_php_download "$platform")"
	note "$url"
	download "$url" "$TMP/php.tar.gz" || fail "could not download the PHP binary from $url"
	mkdir -p "$TMP/php"
	tar -xzf "$TMP/php.tar.gz" -C "$TMP/php"
	[ -x "$TMP/php/bin/php7/bin/php" ] || fail "the download doesn't contain bin/php7/bin/php"
	rm -rf "${SERVER_DIR:?}/bin"
	mv "$TMP/php/bin" "$SERVER_DIR/bin"

	#the binary's php.ini points at the folder it was built in: point it at the extensions here instead
	local ini="$SERVER_DIR/bin/php7/bin/php.ini" extensions
	extensions="$(find "$SERVER_DIR/bin" -type d -name "*debug-zts*" | head -n 1 || true)"
	if [ -n "$extensions" ]; then
		if grep -q "^extension_dir" "$ini" 2> /dev/null; then
			sed -i.bak "s#^extension_dir=.*#extension_dir=\"$extensions\"#" "$ini"
			rm -f "$ini.bak"
		else
			echo "extension_dir=\"$extensions\"" >> "$ini"
		fi
	fi
}

if [ -z "$PHP" ]; then
	PHP="$SERVER_DIR/bin/php7/bin/php"
	if [ ! -x "$PHP" ] || [ $UPDATE -eq 1 ]; then
		install_php
	else
		step "Using the PHP binary in ${SERVER_DIR#"$ROOT/"}/bin (--update downloads the latest)"
	fi
	#the binary comes with its own php.ini; don't let a system one get in the way
	export PHPRC=""
else
	PHP="$(command -v "$PHP" || true)"
	if [ -z "$PHP" ] || [ ! -x "$PHP" ]; then
		fail "the PHP binary given with --php doesn't exist"
	fi
	#the server is started from its own folder, so the path must not be relative
	PHP="$(cd "$(dirname "$PHP")" && pwd)/$(basename "$PHP")"
	step "Using PHP from $PHP"
fi
version="$("$PHP" -r 'echo PHP_VERSION;' 2> /dev/null)" || fail "$PHP doesn't run. Run it with --update to download it again."
note "PHP $version"
modules="$("$PHP" -m)"
if ! grep -qix "pmmpthread" <<< "$modules"; then
	warn "this PHP doesn't have the extensions PocketMine-MP needs (like pmmpthread), so the server won't start with it."
	warn "Run this script without --php to download PocketMine-MP's PHP binary."
fi
#later steps (the smoke test, Composer) find this PHP first
PATH="$(dirname "$PHP"):$PATH"
export PATH

# --- 2. Axolotl-PM -------------------------------------------------------------------------------------

if [ ! -f "$SERVER_DIR/PocketMine-MP.phar" ] || [ $UPDATE -eq 1 ]; then
	step "Downloading the latest Axolotl-PM"
	note "$SERVER_URL"
	download "$SERVER_URL" "$TMP/PocketMine-MP.phar" || fail "could not download Axolotl-PM from $SERVER_URL"
	mv "$TMP/PocketMine-MP.phar" "$SERVER_DIR/PocketMine-MP.phar"
else
	step "Using the Axolotl-PM in ${SERVER_DIR#"$ROOT/"} (--update downloads the latest)"
fi

# --- 3. The plugin -------------------------------------------------------------------------------------

step "Building Border-PM5.phar"
mkdir -p "$SERVER_DIR/plugins"
"$PHP" -d phar.readonly=0 "$ROOT/tools/build-phar.php" "$SERVER_DIR/plugins/Border-PM5.phar" | sed 's/^/    /'

# --- Development tools ---------------------------------------------------------------------------------

if [ $DEV -eq 1 ]; then
	COMPOSER="$SERVER_DIR/composer.phar"
	if [ ! -f "$COMPOSER" ] || [ $UPDATE -eq 1 ]; then
		step "Installing Composer"
		download "$COMPOSER_INSTALLER_URL" "$TMP/composer-setup.php" || fail "could not download Composer"
		download "$COMPOSER_SIGNATURE_URL" "$TMP/composer-setup.sig" || fail "could not download Composer's signature"
		expected="$(tr -d '[:space:]' < "$TMP/composer-setup.sig")"
		# shellcheck disable=SC2016 # $argv is PHP's
		actual="$("$PHP" -r 'echo hash_file("sha384", $argv[1]);' "$TMP/composer-setup.php")"
		[ "$expected" = "$actual" ] || fail "the Composer installer is corrupt (its checksum doesn't match)"
		"$PHP" "$TMP/composer-setup.php" --quiet --install-dir="$SERVER_DIR" --filename=composer.phar
	fi

	step "Installing the development tools (Axolotl-PM, PHPStan, PHPUnit)"
	(cd "$ROOT/tools" && "$PHP" "$COMPOSER" install --prefer-dist --no-interaction --no-progress --ignore-platform-reqs)

	step "Running PHPStan"
	(cd "$ROOT/tools" && "$PHP" vendor/bin/phpstan analyze --no-progress --memory-limit=2G)

	step "Running PHPUnit"
	(cd "$ROOT/tools" && "$PHP" vendor/bin/phpunit)
fi

# --- 4. Run --------------------------------------------------------------------------------------------

if [ $TEST -eq 1 ]; then
	step "Running the smoke test"
	(cd "$SERVER_DIR" && "$ROOT/tools/smoke-test.sh" "$SERVER_DIR/PocketMine-MP.phar" "$SERVER_DIR/plugins/Border-PM5.phar")
	exit 0
fi

if [ $START -eq 0 ]; then
	step "Done. Start the server with: ./setup.sh"
	exit 0
fi

step "Starting the server"
cat << EOF
    Join with Minecraft: Bedrock Edition at ${BOLD}localhost${RESET}, port ${BOLD}19132${RESET} (or this computer's IP address).
    Type commands here, without a slash:
      ${BOLD}op <your name>${RESET}   let yourself use /border in-game
      ${BOLD}border help${RESET}      the border commands
      ${BOLD}stop${RESET}             stop the server
    The server's files are in ${SERVER_DIR}

EOF
cd "$SERVER_DIR"
rm -rf "$TMP"
exec "$PHP" PocketMine-MP.phar --no-wizard --anonymous-statistics.enabled=0
