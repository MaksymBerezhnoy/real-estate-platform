#!/usr/bin/env bash
#
# Runs the load test against the local site: visitors, saves in the background and a check that the data
# is the same afterwards. The parameters are in the README; the arguments go to "k6 run".
#
#   tests/load/run.sh
#   RATE=2 DURATION=30 WRITE_PAUSE=0 tests/load/run.sh --summary-export=summary.json

set -euo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"
read -ra wp <<< "${WP:-ddev exec wp}"     # How to run WP-CLI. "ddev wp" would wait for the file synchronization.
write_pause="${WRITE_PAUSE:-1}"           # Seconds between two saves, 0 for no saves.
writer_pid=''
pid_file=/tmp/mbre-load-test.pid          # The same for every checkout: they share the site.

# From the standard input: the path in the container is another one.
writer() {
	"${wp[@]}" eval-file - "$@" < "$dir/writer.php"
}

# Also after Ctrl+C: the writer checks the index, puts the old values back and ends.
finish() {
	local status=$?
	trap - EXIT
	trap '' INT TERM
	[[ "$status" != 105 ]] || status=130    # The code of k6 for Ctrl+C.

	if [[ -n "$writer_pid" ]]; then
		# Again if it was still starting and had nothing to stop.
		while kill -0 "$writer_pid" 2> /dev/null; do
			writer stop || status=1
		done
		wait "$writer_pid" || status=1
	fi

	if [[ "$(writer checksum)" == "$checksum" ]]; then
		echo 'The properties and the index are the same as before.'
	else
		echo 'The properties or the index differ from before.' >&2
		status=1
	fi

	rm -f "$pid_file"
	exit "$status"
}

trap 'exit 130' INT TERM

for name in DURATION START_DELAY; do
	if [[ ! "${!name:-0}" =~ ^(0|[1-9][0-9]*)$ ]]; then
		echo "$name must be a whole number of seconds." >&2
		exit 1
	fi
done
if [[ ! "$write_pause" =~ ^[0-9]+(\.[0-9]+)?$ ]]; then
	echo 'WRITE_PAUSE must be a number of seconds.' >&2
	exit 1
fi
[[ "$write_pause" =~ [1-9] ]] || write_pause=0

if [[ -n "${BASE_URL:-}" && -z "${WP:-}" && "$write_pause" != 0 ]]; then
	echo 'BASE_URL without WP: the saves would go to the DDEV site. Set WP, or WRITE_PAUSE=0.' >&2
	exit 1
fi

other="$(cat "$pid_file" 2> /dev/null || true)"
if [[ -n "$other" && "$(ps -o command= -p "$other" || true)" == *run.sh* ]]; then
	echo "Another load test is running, process $other." >&2
	exit 1
fi
echo $$ > "$pid_file"

# A killed run leaves its writer running, or only the values of a killed writer.
writer stop
writer restore
checksum="$(writer checksum)"
trap finish EXIT

if [[ "$write_pause" != 0 ]]; then
	# Longer than any run: the last visitors get a minute after DURATION, and with CONCURRENCY 15 minutes in all.
	write_time=$(( ${START_DELAY:-0} + ${DURATION:-0} + 1000 ))
	# Only the script itself may run finish.
	(trap - EXIT; writer run "$write_time" "$write_pause") &
	writer_pid=$!
fi

k6 run "$@" "$dir/catalog.js"
