#!/usr/bin/env bash
#
# Runs the load test with limits that fit the machine: a slow one gets higher limits, a fast one lower. For GitHub
# Actions, where the machines differ by two. Takes the variables and the arguments of run.sh.

set -euo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"
speed() { php "$dir/machine-speed.php" "$@"; }

before="$(speed measure)"
factor="$(speed factor "$before" "${LIMIT_FACTOR:-1}")"

status=0
LIMIT_FACTOR="$factor" "$dir/run.sh" "$@" || status=$?

# Also after a failure: it says whether the failure can be trusted.
speed compare "$before" "$(speed measure)" || status=1

exit "$status"
