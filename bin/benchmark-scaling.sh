#!/usr/bin/env bash
#
# Fills a separate database with 10, 50 and 100 thousand properties, measures the search and the pages
# on each and writes docs/benchmarks/data/scaling-<count>.json and the report.
#
#   bin/benchmark-scaling.sh                      Every volume, about the time given in docs/benchmarks/scaling.md.
#   bin/benchmark-scaling.sh 10000                One volume; the report takes the files of the others as they are.
#
# Run it where the site is (with DDEV: inside the web container). The database must exist and must have been
# made for this: every property in it is deleted first, with its gallery. Never use a copy of a real site.
# The name must contain "bench", whatever .env says.
#
# BENCH_DB              One database for every volume instead of mbre_bench_<count>.
# BENCH_REDIS_DATABASE  Redis database to use and empty, 1 by default. It must not be the one of a site.
# BENCH_URL             Time the pages of this server, for example nginx, instead of PHP's own one. It must
#                       serve the same database.
# BENCH_PORT            Port of PHP's own server, 8099.
# BENCH_RUNS            Measured runs after one warm-up run, 21.
# BENCH_MACHINE         Description of the computer for the report.
# BENCH_OUT             Another directory for the results instead of docs/benchmarks.
# BENCH_SKIP_PHOTOS     1 for properties without galleries, for a trial without the photo set.

set -euo pipefail
export LC_ALL=C.UTF-8

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"

fail() {
	echo "$1" >&2
	exit 1
}

# The options win over wp-cli.local.yml and the global configuration of WP-CLI, which could lead to another site.
# After a rebuild Redis holds every property, and emptying it takes seconds: the plugin waits for one second only.
site() {
	wp --ssh= --path="$root/web/wp" --exec='define( "WP_REDIS_READ_TIMEOUT", 120 );' "$@"
}

[ $# -gt 0 ] || set -- 10000 50000 100000

port="${BENCH_PORT:-8099}"
redis="${BENCH_REDIS_DATABASE:-1}"
out="${BENCH_OUT:-docs/benchmarks}"
photos=''
[[ "$redis" =~ ^[1-9][0-9]*$ ]] || fail 'BENCH_REDIS_DATABASE must be above 0: the benchmark empties it.'
[ "${BENCH_SKIP_PHOTOS:-0}" = 0 ] || photos=skip-photos

# Prints the database and the Redis number of the site of this checkout, as its own configuration sees them. PHP and
# Redis take "1 " for 1, so the number is compared as a number.
configured() {
	env "$@" php -r 'require "vendor/autoload.php"; require "config/application.php";
		echo "\n", DB_NAME, " ", defined( "WP_REDIS_DATABASE" ) ? (int) WP_REDIS_DATABASE : "none";' | tail -n 1
}

# Read before the exports below replace it, and twice: a variable of this shell wins over .env here, but the web server
# of the site does not see it. The same number is right only on a server whose .env, not this shell, names a benchmark
# database: there the site is the benchmark itself.
unreadable='The configuration of the site cannot be read. Was "composer install" run?'
here="$(configured)" || fail "$unreadable"
files="$(configured -u DB_NAME -u DATABASE_URL -u WP_REDIS_HOST -u WP_REDIS_DATABASE)" || fail "$unreadable"
[[ "${files% *}" == *bench* || ( "${here##* }" != "$redis" && "${files##* }" != "$redis" ) ]] \
	|| fail "The site uses the Redis database $redis, and the benchmark would empty it: set BENCH_REDIS_DATABASE to another number."

# These win over .env, also in the checks below. Production: no SAVEQUERIES and no WP_DEBUG.
export WP_ENV=production DISABLE_WP_CRON=true WP_REDIS_DATABASE="$redis"
export WP_HOME="http://127.0.0.1:$port" WP_SITEURL="http://127.0.0.1:$port/wp"
export MBRE_BENCH_RUNS="${BENCH_RUNS:-21}" MBRE_BENCH_WP_QUERY=1

# Everything is checked for every volume before the first change. fill.php checks the database once more.
for count in "$@"; do
	[[ "$count" =~ ^[1-9][0-9]*$ ]] || fail "The number of properties must be a whole number: $count"
	database="${BENCH_DB:-mbre_bench_$count}"
	[[ "$database" =~ ^[A-Za-z0-9_]*bench[A-Za-z0-9_]*$ ]] || fail "The database name must contain \"bench\": $database"
	# DATABASE_URL in .env would win over DB_NAME. The last line: PHP may print notices before it.
	actual="$(DB_NAME="$database" site config get DB_NAME | tail -n 1)"
	[ "$actual" = "$database" ] || fail "WP-CLI would use the database \"$actual\" instead of \"$database\"."
done

# Now, not hours later, after the generator. Before the installation the site may answer with any status.
[ -z "${BENCH_URL:-}" ] || curl -sS -o /dev/null "$BENCH_URL/" || fail "BENCH_URL does not answer: $BENCH_URL"
# A server that an interrupted run has left there would be measured instead of the new one.
# shellcheck disable=SC2016 # A variable of PHP.
php -r 'exit( @stream_socket_server( "tcp://127.0.0.1:$argv[1]" ) ? 0 : 1 );' "$port" \
	|| fail "Port $port is not free: stop the program that listens to it, or set BENCH_PORT."

mkdir -p "$out/data"
[ -e "$out/scaling.md" ] || cp docs/benchmarks/scaling.md "$out/scaling.md"
work="$(mktemp -d "${TMPDIR:-/tmp}/mbre-bench.XXXXXX")"
server=''
# The server may be dead already: a failed "kill" must not skip the rest.
trap '[ -z "$server" ] || kill "$server" 2> /dev/null || true; rm -rf "$work"' EXIT

for count in "$@"; do
	export DB_NAME="${BENCH_DB:-mbre_bench_$count}"
	export WP_REDIS_PREFIX="$DB_NAME:"
	echo "== $count properties in $DB_NAME" >&2

	# Without Redis: it may remember the options of a deleted database with this name.
	if ! WP_REDIS_HOST='' site core is-installed 2> /dev/null; then
		WP_REDIS_HOST='' site core install --url="$WP_HOME" --title='Benchmark' --skip-email --admin_user=admin \
			--admin_email=admin@example.com --admin_password="$(php -r 'echo bin2hex( random_bytes( 32 ) );')"
	fi
	site cache flush
	site plugin activate mb-real-estate
	site theme activate mb-real-estate-theme
	site rewrite structure '/%postname%/'

	site eval-file bin/benchmark/fill.php generate "$work/generate.json" "$count" $photos >&2
	site eval-file bin/benchmark/fill.php rebuild "$work/rebuild.json" >&2

	MBRE_BENCH_JSON="$work/search.json" site eval-file bin/benchmark-index.php >&2
	site eval-file bin/benchmark/listings.php > "$work/listings.json"

	php -S "127.0.0.1:$port" -t web bin/benchmark/router.php > "$work/server.log" 2>&1 &
	server=$!
	site eval-file bin/benchmark/pages.php "$WP_HOME" "${BENCH_URL:-$WP_HOME}" > "$work/pages.json" || { tail -5 "$work/server.log" >&2; exit 1; }
	kill "$server" 2> /dev/null || true
	wait "$server" || true
	server=''

	jq -n --argjson count "$count" --arg date "$(date -u +%F)" --arg photos "$photos" \
		--arg commit "$(git rev-parse --short HEAD 2> /dev/null || echo unknown)" \
		--arg machine "${BENCH_MACHINE:-$(uname -sm), $(getconf _NPROCESSORS_ONLN) CPUs}" \
		--slurpfile generate "$work/generate.json" --slurpfile rebuild "$work/rebuild.json" \
		--slurpfile search "$work/search.json" --slurpfile listings "$work/listings.json" --slurpfile pages "$work/pages.json" \
		'{ $count, $date, $commit, $machine, without_photos: ($photos != ""), search: $search[0], pages: $pages[0] }
			+ $generate[0] + $rebuild[0] + $listings[0]' > "$work/result.json"
	mv "$work/result.json" "$out/data/scaling-$count.json"
done

php bin/benchmark/report.php "$out"
