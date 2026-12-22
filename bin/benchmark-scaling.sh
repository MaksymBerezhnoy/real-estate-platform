#!/usr/bin/env bash
#
# Fills a separate database with 10, 50 and 100 thousand properties, measures the search and the pages
# on each and writes docs/benchmarks/data/scaling-<count>.json and the report.
#
#   bin/benchmark-scaling.sh                      Every volume, about the time given in docs/benchmarks/scaling.md.
#   bin/benchmark-scaling.sh 10000                One volume; the report takes the files of the others as they are.
#
# Run it where the site is (with DDEV: inside the web container). The database must exist. Its name must
# contain "bench", whatever .env says: every property in it is deleted first.
#
# BENCH_DB              One database for every volume instead of mbre_bench_<count>.
# BENCH_REDIS_DATABASE  Redis database to use and empty, 1 by default. 0 is the one of the site.
# BENCH_URL             Time the pages of this server, for example nginx, instead of PHP's own one. It must
#                       serve the same database.
# BENCH_PORT            Port of PHP's own server, 8099.
# BENCH_RUNS            Measured runs after one warm-up run, 21.
# BENCH_MACHINE         Description of the computer for the report.
# BENCH_OUT             Another directory for the results instead of docs/benchmarks.
# BENCH_GENERATE_FLAGS  More flags for "wp mbre generate", for example --skip-photos.

set -euo pipefail
export LC_ALL=C.UTF-8

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"

fail() {
	echo "$1" >&2
	exit 1
}

[ $# -gt 0 ] || set -- 10000 50000 100000

# Everything is checked for every volume before the first change.
for count in "$@"; do
	[[ "$count" =~ ^[1-9][0-9]*$ ]] || fail "The number of properties must be a whole number: $count"
	database="${BENCH_DB:-mbre_bench_$count}"
	[[ "$database" =~ ^[A-Za-z0-9_]*bench[A-Za-z0-9_]*$ ]] || fail "The database name must contain \"bench\": $database"
	# DATABASE_URL in .env would win over DB_NAME.
	actual="$(DB_NAME="$database" php -r 'require "vendor/autoload.php"; require "config/application.php"; echo DB_NAME;')"
	[ "$actual" = "$database" ] || fail "The site would use the database \"$actual\" instead of \"$database\"."
done

port="${BENCH_PORT:-8099}"
redis="${BENCH_REDIS_DATABASE:-1}"
out="${BENCH_OUT:-docs/benchmarks}"
[[ "$redis" =~ ^[1-9][0-9]*$ ]] || fail 'BENCH_REDIS_DATABASE must be above 0: the benchmark empties it.'
# Now, not hours later, after the generator. Before the installation the site may answer with any status.
[ -z "${BENCH_URL:-}" ] || curl -sS -o /dev/null "$BENCH_URL/" || fail "BENCH_URL does not answer: $BENCH_URL"

# These win over .env. Production: no SAVEQUERIES and no WP_DEBUG.
export WP_ENV=production DISABLE_WP_CRON=true WP_REDIS_DATABASE="$redis"
export WP_HOME="http://127.0.0.1:$port" WP_SITEURL="http://127.0.0.1:$port/wp"
export MBRE_BENCH_RUNS="${BENCH_RUNS:-21}" MBRE_BENCH_WP_QUERY=1

mkdir -p "$out/data"
[ -e "$out/scaling.md" ] || cp docs/benchmarks/scaling.md "$out/scaling.md"
work="$(mktemp -d)"
server=''
trap '[ -z "$server" ] || kill "$server"; rm -rf "$work"' EXIT

# Prints how many seconds a command took. Its output goes to the terminal.
seconds() {
	local started="$EPOCHREALTIME"
	"$@" >&2
	php -r 'printf( "%.1f", $argv[2] - $argv[1] );' "$started" "$EPOCHREALTIME"
}

for count in "$@"; do
	export DB_NAME="${BENCH_DB:-mbre_bench_$count}"
	export WP_REDIS_PREFIX="$DB_NAME:"
	echo "== $count properties in $DB_NAME" >&2

	# Without Redis: it may remember the options of a deleted database with this name.
	if ! WP_REDIS_HOST='' wp core is-installed 2> /dev/null; then
		WP_REDIS_HOST='' wp core install --url="$WP_HOME" --title='Benchmark' --skip-email --admin_user=admin \
			--admin_email=admin@example.com --admin_password="$(php -r 'echo bin2hex( random_bytes( 32 ) );')"
	fi
	wp cache flush
	wp plugin activate mb-real-estate
	wp theme activate mb-real-estate-theme
	wp rewrite structure '/%postname%/'

	read -ra flags <<< "${BENCH_GENERATE_FLAGS:-}"
	# The empty array needs the "+" form before Bash 4.4.
	generate="$(seconds wp mbre generate --count="$count" --seed=42 --today=2026-12-01 --reset --yes ${flags[@]+"${flags[@]}"})"
	rebuild="$(seconds wp mbre index rebuild)"

	MBRE_BENCH_JSON="$work/search.json" wp eval-file bin/benchmark-index.php >&2
	wp eval-file bin/benchmark/listings.php > "$work/listings.json"

	php -S "127.0.0.1:$port" -t web bin/benchmark/router.php > "$work/server.log" 2>&1 &
	server=$!
	wp eval-file bin/benchmark/pages.php "$WP_HOME" "${BENCH_URL:-$WP_HOME}" > "$work/pages.json" || { tail -5 "$work/server.log" >&2; exit 1; }
	kill "$server"
	wait "$server" || true
	server=''

	jq -n --argjson count "$count" --argjson generate "$generate" --argjson rebuild "$rebuild" \
		--arg date "$(date -u +%F)" --arg commit "$(git rev-parse --short HEAD 2> /dev/null || echo unknown)" \
		--arg machine "${BENCH_MACHINE:-$(uname -sm), $(nproc) CPUs}" --arg flags "${BENCH_GENERATE_FLAGS:-}" \
		--slurpfile search "$work/search.json" --slurpfile listings "$work/listings.json" --slurpfile pages "$work/pages.json" \
		'{ $count, $date, $commit, $machine, generate_flags: $flags, generate_seconds: $generate, rebuild_seconds: $rebuild,
			search: $search[0], pages: $pages[0] } + $listings[0]' > "$work/result.json"
	mv "$work/result.json" "$out/data/scaling-$count.json"
done

php bin/benchmark/report.php "$out"
