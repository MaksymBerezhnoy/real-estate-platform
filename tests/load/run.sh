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

# From the standard input: the path in the container is another one.
writer() {
	"${wp[@]}" eval-file - "$@" < "$dir/writer.php"
}

# Also after Ctrl+C: the writer checks the index, puts the old values back and ends.
finish() {
	local status=$?
	trap - EXIT
	trap '' INT TERM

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

	exit "$status"
}

writer restore
checksum="$(writer checksum)"
trap finish EXIT
trap 'exit 130' INT TERM

if [[ "$write_pause" != 0 ]]; then
	writer run 900 "$write_pause" &
	writer_pid=$!
fi

k6 run "$@" "$dir/catalog.js"
