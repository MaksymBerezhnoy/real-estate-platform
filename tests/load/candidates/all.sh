#!/usr/bin/env bash
# Prints "name processes median" for every candidate.
set -euo pipefail
dir="$(cd "$(dirname "$0")" && pwd)"
run() {
	local name=$1 count=$2; shift 2
	for processes in 1 4; do
		echo "$name $processes $(for _ in $(seq "$processes"); do php "$dir/loop.php" "$count" "$@" & done | cat | sort -n | awk '{ a[NR] = $1 } END { print a[int((NR + 1) / 2)] }')"
	done
}
echo "fixed 4 $(php "$dir/../machine-speed.php" measure)"
run start 30 php -r ''
run compile 12 php "$dir/compile.php"
run mixed 12 php "$dir/compile.php" mixed
run core 8 wp --skip-plugins --skip-themes eval 'echo strlen( do_blocks( str_repeat( "<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->", 300 ) ) ), count( get_posts() );'
run sql 8 php -r '( new mysqli( "127.0.0.1", "db", "db", "db" ) )->query( "SELECT BENCHMARK( 3000000, MD5( 1 ) )" );'
