#!/usr/bin/env bash
#
# Prepares a new, empty Ubuntu 24.04 server for bin/benchmark-scaling.sh: nginx, PHP-FPM, MariaDB, Redis
# and the site of this checkout. Run as root. The steps are in docs/benchmarks/vps.md.
#
# Nothing listens to the outside: the script on the server is the only visitor. Do not run it on a server
# that is used for anything else, and delete the server after the benchmark.

set -euo pipefail
# MariaDB ignores a configuration file that anybody can write.
umask 022

root="$(cd "$(dirname "$0")/.." && pwd)"
marker=/etc/mbre-benchmark-server
node_version="$(cat "$root/web/app/plugins/mb-real-estate/.nvmrc")"

fail() {
	echo "$1" >&2
	exit 1
}

[ "$(id -u)" = 0 ] || fail 'Run it as root.'
grep -q '^VERSION_ID="24.04"' /etc/os-release || fail 'It needs Ubuntu 24.04.'
if [ ! -e "$marker" ] && { [ -e /etc/nginx ] || [ -e /etc/mysql/mariadb.conf.d ]; }; then
	fail 'There is a web server or a database here: use a new, empty server.'
fi
[[ "$root" != /root* ]] || fail 'The web server cannot read /root: clone into /var/www.'
touch "$marker"

export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -qy --no-install-recommends ca-certificates curl git jq sudo unzip xz-utils \
	nginx mariadb-server redis-server composer php8.3-{cli,curl,fpm,gd,intl,mbstring,mysql,redis,xml,zip}

tools="$(mktemp -d)"
trap 'rm -rf "$tools"' EXIT

# The version and the checksum of WP-CLI are kept in one place, the action of the CI.
action="$root/.github/actions/wp-cli/action.yml"
curl -sSfL -o "$tools/wp" "$(sed -n 's/^ *WP_CLI_URL: //p' "$action")"
echo "$(sed -n 's/^ *WP_CLI_SHA512: //p' "$action")  $tools/wp" | sha512sum -c -
install -m 755 "$tools/wp" /usr/local/bin/wp

# Node.js only builds the blocks.
machine="$(uname -m | sed 's/x86_64/x64/; s/aarch64/arm64/')"
base="https://nodejs.org/dist/latest-v$node_version.x"
curl -sSf -o "$tools/SHASUMS256.txt" "$base/SHASUMS256.txt"
archive="$(grep -o "node-v[0-9.]*-linux-$machine.tar.xz" "$tools/SHASUMS256.txt")"
curl -sSf -o "$tools/$archive" "$base/$archive"
(cd "$tools" && grep " $archive\$" SHASUMS256.txt | sha256sum -c -)
mkdir "$tools/node"
tar -xJf "$tools/$archive" -C "$tools/node" --strip-components=1

chown -R www-data:www-data "$root"
install -d -o www-data -g www-data /var/cache/mbre-benchmark
as_site=(sudo -u www-data env HOME=/var/cache/mbre-benchmark "PATH=$tools/node/bin:$PATH")
chmod 755 "$tools"
cd "$root"
"${as_site[@]}" composer install --no-dev --no-interaction --no-progress
(cd web/app/plugins/mb-real-estate && "${as_site[@]}" npm ci && "${as_site[@]}" npm run build)
"${as_site[@]}" bin/download-photos.sh
"${as_site[@]}" cp web/app/plugins/redis-cache/includes/object-cache.php web/app/object-cache.php

# Half of the memory for the database: a common choice for one server with everything on it. The log goes to the
# disk once a second, as in DDEV, and not after every write: otherwise the generator takes hours. Reads do not change.
memory="$(awk '/^MemTotal/ { print int( $2 / 2048 ) }' /proc/meminfo)"
printf '[mysqld]\ninnodb_buffer_pool_size = %sM\ninnodb_flush_log_at_trx_commit = 2\n' "$memory" > /etc/mysql/mariadb.conf.d/90-benchmark.cnf
service mariadb restart

password="$(openssl rand -hex 24)"
mysql -e "CREATE DATABASE IF NOT EXISTS mbre_bench;
	CREATE USER IF NOT EXISTS mbre_bench@localhost;
	ALTER USER mbre_bench@localhost IDENTIFIED BY '$password';
	GRANT ALL ON mbre_bench.* TO mbre_bench@localhost;"

{
	printf "DB_NAME='mbre_bench'\nDB_USER='mbre_bench'\nDB_PASSWORD='%s'\nDB_HOST='localhost'\n" "$password"
	printf "WP_ENV='production'\nWP_HOME='http://127.0.0.1'\nWP_SITEURL='http://127.0.0.1/wp'\nDISABLE_WP_CRON=true\n"
	# As in bin/benchmark-scaling.sh, which empties this cache: Redis database 1, the name of the database as the prefix.
	printf "WP_REDIS_HOST='127.0.0.1'\nWP_REDIS_DATABASE=1\nWP_REDIS_PREFIX='mbre_bench:'\n"
	for key in {AUTH,SECURE_AUTH,LOGGED_IN,NONCE}_{KEY,SALT}; do
		echo "$key='$(openssl rand -hex 32)'"
	done
} | install -o www-data -g www-data -m 600 /dev/stdin .env

cat > /etc/nginx/sites-available/default <<NGINX
server {
	listen 127.0.0.1:80 default_server;
	root $root/web;
	index index.php;

	location / {
		try_files \$uri \$uri/ /index.php?\$args;
	}

	location ~ \.php\$ {
		include snippets/fastcgi-php.conf;
		fastcgi_pass unix:/run/php/php8.3-fpm.sock;
	}
}
NGINX

for service in redis-server php8.3-fpm nginx; do
	service "$service" restart
done

echo 'The server is ready. Next: "Measuring" in docs/benchmarks/vps.md.'
