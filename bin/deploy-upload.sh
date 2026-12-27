#!/usr/bin/env bash
#
# Uploads the built site from the runner of .github/workflows/deploy.yml. Run from the root of the checkout,
# after "composer install --no-dev" and "npm run build": bin/deploy-upload.sh <ssh host> <site folder on the server>
#
set -euo pipefail

host=$1
folder=${2%/}
[ -n "$folder" ] || { echo '::error::The secret DEPLOY_PATH is empty.'; exit 1; }

plugin=web/app/plugins/mb-real-estate

# With --delete an incomplete build would remove the working files of the server.
for file in vendor/autoload.php web/wp/wp-includes/version.php web/app/plugins/polylang/polylang.php \
	"$plugin/vendor/autoload.php" "$plugin/build/admin/index-page.asset.php" \
	"$plugin/build/editor/property-panel.asset.php" "$plugin/build/property-grid/view.asset.php"; do
	[ -f "$file" ] || { echo "::error::$file is missing, nothing was uploaded."; exit 1; }
done
[ ! -e vendor/phpunit ] || { echo '::error::The development packages are installed, nothing was uploaded.'; exit 1; }

# Only what is listed here is sent, and files are deleted only inside the listed folders. So the files of
# the server that are not in Git are out of reach: .env, web/.htaccess, web/app/uploads/, web/app/languages/
# and web/app/object-cache.php. A plugin or theme that Composer does not install would be deleted.
sources=(
	composer.json composer.lock wp-cli.yml
	config/ vendor/
	web/index.php web/wp-config.php
	web/wp/ web/app/mu-plugins/ web/app/plugins/ web/app/themes/
)

# New files first, deletions last. The web server reads folders with 755 and files with 644 only.
rsync --recursive --links --times --perms --chmod=D755,F644 --compress --relative \
	--delete-after --delete-excluded --delay-updates \
	--exclude="/$plugin/tests/" --exclude='node_modules/' \
	${DEPLOY_DRY_RUN:+--dry-run --itemize-changes} \
	"${sources[@]}" "$host:$folder/"
