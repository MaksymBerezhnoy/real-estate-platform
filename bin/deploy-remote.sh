#!/usr/bin/env bash
#
# Runs on the server after bin/deploy-upload.sh, sent to bash over SSH by .github/workflows/deploy.yml:
# bash -s -- <site folder> <PHP binary> <WP-CLI phar> < bin/deploy-remote.sh
#
set -euo pipefail

folder=$1
php=$2
wp_cli=$3

cd "$folder"

# The script itself comes through standard input: a command must not read it.
wp() {
	"$php" "$wp_cli" --no-color "$@" < /dev/null
}

# Composer has replaced the files of WordPress, the database follows here.
wp core update-db

# The translation of WordPress is updated only when its version has changed: the command needs wordpress.org.
version="$(wp core version)"
marker=.deployed-wordpress-version
if [ "$version" != "$(cat "$marker" 2> /dev/null || true)" ]; then
	wp language core update
	echo "$version" > "$marker"
fi

# It prints the addresses of the pages it creates, and the log is public. Its warnings stay.
wp mbre pages setup 2>&1 | sed -E 's#https?://[^[:space:]]+#(address)#g'
wp mbre index rebuild
wp cache flush
