#!/usr/bin/env bash
#
# Runs the load test with limits that fit the machine: a slow one gets higher limits, a fast one lower. For GitHub
# Actions, where the slowest machines need about twice the time of the fastest. Takes the variables and the arguments
# of run.sh.

set -euo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"
read -ra wp <<< "${WP:-wp}"
speed() { php "$dir/machine-speed.php" "$@"; }

before="$(speed measure "${wp[@]}")"
factor="$(speed factor "$before" "${LIMIT_FACTOR:-1}")"

status=0
LIMIT_FACTOR="$factor" "$dir/run.sh" "$@" || status=$?

# Also after a failure: it says whether the failure can be trusted.
speed compare "$before" "$(speed measure "${wp[@]}")" || status=1

exit "$status"
