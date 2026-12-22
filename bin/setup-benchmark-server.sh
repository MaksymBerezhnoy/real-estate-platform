#!/usr/bin/env bash
#
# Prepares a new, empty Ubuntu 24.04 server for bin/benchmark-scaling.sh: nginx, PHP-FPM, MariaDB, Redis
# and the site of this checkout. Run as root. The steps are in docs/benchmarks/vps.md.
#
#   bin/setup-benchmark-server.sh --throwaway-server
#
# Nothing listens to the outside: the script on the server is the only visitor. Do not run it on a server
# that is used for anything else, and delete the server after the benchmark.

set -euo pipefail
# MariaDB ignores a configuration file that anybody can write.
umask 022

root="$(cd "$(dirname "$0")/.." && pwd)"
marker=/etc/mbre-benchmark-server
# The major version is the one of .nvmrc.
node_version=24.24.0

fail() {
	echo "$1" >&2
	exit 1
}

[ "$(id -u)" = 0 ] || fail 'Run it as root.'
grep -q '^VERSION_ID="24.04"' /etc/os-release || fail 'It needs Ubuntu 24.04.'
[ "${1:-}" = --throwaway-server ] || fail 'This takes the whole server over. If it is new and will be deleted afterwards, add --throwaway-server.'
[ "${node_version%%.*}" = "$(cat "$root/web/app/plugins/mb-real-estate/.nvmrc")" ] || fail 'The version of Node.js here and in .nvmrc differ.'

# The marker is left by an earlier run of this script.
if [ ! -e "$marker" ]; then
	for file in .env .env.local; do
		[ ! -e "$root/$file" ] || fail "This checkout already has $file, so it is a site: clone the repository into a new directory."
	done
	for path in /etc/{nginx,apache2,mysql,postgresql,redis} /var/lib/{mysql,postgresql,redis}; do
		[ ! -e "$path" ] || fail "There is $path: use a new, empty server."
	done
	# From the kernel, because a small system may have no "ss". 0A is a listening socket, the ports are hexadecimal.
	ports="$(awk '$4 == "0A" { sub( /.*:/, "", $2 ); print $2 }' /proc/net/tcp /proc/net/tcp6 2> /dev/null || true)"
	for port in 80 443 3306 5432 6379; do
		! grep -qx "$(printf '%04X' "$port")" <<< "$ports" || fail "Something already listens to port $port: use a new, empty server."
	done
fi
[[ "$root" != /root* ]] || fail 'The web server cannot read /root: clone into /var/www.'
touch "$marker"

export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -qy --no-install-recommends ca-certificates curl git jq sudo unzip xz-utils \
	mariadb-server redis-server composer php8.3-{cli,curl,fpm,gd,intl,mbstring,mysql,redis,xml,zip}

# Ubuntu starts nginx with a public page. It stops at once and gets its configuration before anything else can fail.
apt-get install -qy --no-install-recommends nginx
service nginx stop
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

tools="$(mktemp -d)"
trap 'rm -rf "$tools"' EXIT

# The version and the checksum of WP-CLI are kept in one place, the action of the CI.
action="$root/.github/actions/wp-cli/action.yml"
curl -sSfL -o "$tools/wp" "$(sed -n 's/^ *WP_CLI_URL: //p' "$action")"
echo "$(sed -n 's/^ *WP_CLI_SHA512: //p' "$action")  $tools/wp" | sha512sum -c -
install -m 755 "$tools/wp" /usr/local/bin/wp

# Node.js only builds the blocks.
# The checksums are those of https://nodejs.org/dist/v24.24.0/SHASUMS256.txt.
case "$(uname -m)" in
	x86_64) machine=x64 checksum=e18f625c59096773a08eabc889e41a9b44a265478ca3ad36441b66f8216dde17 ;;
	aarch64) machine=arm64 checksum=1d72b6c0f94bed300f455af7a57c373b1b899cf6768c51176b336a200db5de31 ;;
	*) fail 'There is no Node.js for this processor.' ;;
esac
curl -sSf -o "$tools/node.tar.xz" "https://nodejs.org/dist/v$node_version/node-v$node_version-linux-$machine.tar.xz"
echo "$checksum  $tools/node.tar.xz" | sha256sum -c -
mkdir "$tools/node"
tar -xJf "$tools/node.tar.xz" -C "$tools/node" --strip-components=1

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

for service in redis-server php8.3-fpm nginx; do
	service "$service" restart
done

echo 'The server is ready. Next: "Measuring" in docs/benchmarks/vps.md.'
