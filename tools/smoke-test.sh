#!/bin/bash
# Starts PocketMine-MP.phar (Axolotl-PM) with Border-PM5.phar, runs /border commands from the console and checks the
# server log. Used by CI and setup.sh --test; needs a PocketMine-MP PHP binary on the PATH.
#
# Usage: tools/smoke-test.sh <PocketMine-MP.phar> <Border-PM5.phar>
set -u

SERVER_PHAR="$(realpath "$1")"
PLUGIN_PHAR="$(realpath "$2")"
DATA_DIR="$(pwd)/smoke-test"
PLUGINS_DIR="$DATA_DIR/plugins"
LOG="$DATA_DIR/server.log"
#replies to console commands are printed, not logged
CONSOLE="$DATA_DIR/console.log"

rm -rf "$DATA_DIR"
mkdir -p "$PLUGINS_DIR"
cp "$PLUGIN_PHAR" "$PLUGINS_DIR/"

console() {
	#wait for the server to start
	for _ in $(seq 1 180); do
		if grep -q "Done (" "$LOG" 2> /dev/null; then
			break
		fi
		sleep 1
	done
	for command in \
		"border help" \
		"border list" \
		"border info" \
		"border radius 60" \
		"border shape circle" \
		"border wall stained_glass blue" \
		"border schedule add 2s 40 3s" \
		"border schedule" \
		"border start" \
		"border pregen" \
		"border reload"; do
		echo "$command"
		sleep 1
	done
	#the schedule and pre-generation finish in a few seconds
	sleep 15
	echo "border info"
	echo "border schedule"
	echo "border create world_that_does_not_exist"
	echo "border stop"
	sleep 2
	echo "stop"
}

#stop the server if it hangs (macOS has no timeout command)
if command -v timeout > /dev/null; then
	TIMEOUT=(timeout 300)
else
	TIMEOUT=(perl -e 'alarm shift; exec @ARGV' 300)
fi

console | "${TIMEOUT[@]}" php "$SERVER_PHAR" \
	--no-wizard \
	--disable-ansi \
	--disable-readline \
	--debug.level=2 \
	--data="$DATA_DIR" \
	--plugins="$PLUGINS_DIR" \
	--anonymous-statistics.enabled=0 \
	--auto-report.enabled=0 2>&1 | tee "$CONSOLE"
status=${PIPESTATUS[1]}

failed=0
check() {
	if ! cat "$LOG" "$CONSOLE" | grep -q -- "$1"; then
		echo "::error::Expected \"$1\" in the server output ($2)"
		failed=1
	fi
}

if [ "$status" -ne 0 ]; then
	echo "::error::The server exited with status $status"
	failed=1
fi
check "Enabling Border-PM5" "the plugin loads"
check "Created a 101 x 101 border around the spawn" "a border is created on the first start"
check "Shrink or grow over time" "/border help works"
check "is now 121 x 121" "/border radius works"
check "is now Round" "/border shape works"
check "Started the shrink schedule" "/border start works"
check "Pre-generating" "/border pregen works"
check "Finished pre-generating" "pre-generation finishes"
check "Reloaded config.yml" "/border reload works"
check "radius 40)" "the shrink schedule ran"
check "There is no world called" "errors are reported to the sender"
if grep -E "/(ERROR|CRITICAL|EMERGENCY)\]" "$LOG"; then
	echo "::error::The server log has errors"
	failed=1
fi
if [ -d "$DATA_DIR/crashdumps" ] && [ -n "$(ls -A "$DATA_DIR/crashdumps")" ]; then
	echo "::error::The server crashed"
	cat "$DATA_DIR"/crashdumps/*
	failed=1
fi

if [ $failed -ne 0 ]; then
	echo "--- server.log ---"
	cat "$LOG"
	exit 1
fi
echo "Smoke test passed"
