#!/usr/bin/env bash
set -euo pipefail

repo_dir="$(cd "$(dirname "$0")/.." && pwd)"
stage_dir="$(mktemp -d)"
trap 'rm -rf "$stage_dir"' EXIT
package_dir="$stage_dir/pan-india-hostinger"
private_dir="$package_dir/app"
web_dir="$package_dir/public_html"
output_dir="$repo_dir/dist"
archive="$output_dir/pan-india-hostinger-phase6.zip"

if [ ! -f "$repo_dir/public/build/manifest.json" ]; then
    echo 'Missing compiled assets. Run npm ci && npm run build first.' >&2
    exit 1
fi

mkdir -p "$private_dir" "$web_dir" "$output_dir"
for item in app bootstrap config routes resources/views database/migrations; do
    mkdir -p "$private_dir/$(dirname "$item")"
    rsync -a --exclude=.DS_Store "$repo_dir/$item" "$private_dir/$(dirname "$item")/"
done
cp "$repo_dir/artisan" "$repo_dir/composer.json" "$repo_dir/composer.lock" "$private_dir/"
mkdir -p "$private_dir/deploy" "$private_dir/public/build" "$private_dir/storage/app/private" "$private_dir/storage/app/public" "$private_dir/storage/framework/cache/data" "$private_dir/storage/framework/sessions" "$private_dir/storage/framework/views" "$private_dir/storage/logs"
cp "$repo_dir/deploy/create-admin.php" "$repo_dir/deploy/check-production.php" "$private_dir/deploy/"
cp "$repo_dir/deploy/production.env.template" "$private_dir/deploy/"
rsync -a "$repo_dir/public/build/" "$private_dir/public/build/"
rsync -a --exclude=hot --exclude=storage "$repo_dir/public/" "$web_dir/"
cp "$repo_dir/deploy/public-index.php" "$web_dir/index.php"
cp "$repo_dir/deploy/public.htaccess" "$web_dir/.htaccess"
rm -f "$private_dir/bootstrap/cache/"*.php

composer install --working-dir="$private_dir" --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-scripts
APP_ENV=production APP_DEBUG=false php "$private_dir/artisan" package:discover --ansi
composer check-platform-reqs --working-dir="$private_dir" --no-dev

# Verify production flags without caching local configuration values.
APP_ENV=production APP_DEBUG=false php -r 'require $argv[1]; $app=require $argv[2]; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if (config("app.debug") !== false || config("app.env") !== "production" || config("services.razorpay.live_enabled") || config("services.delhivery.mutations_enabled")) exit(1);' "$private_dir/vendor/autoload.php" "$private_dir/bootstrap/app.php"

# Build from scratch so obsolete versioned assets never survive a refresh.
(cd "$stage_dir" && zip -q -r package.zip pan-india-hostinger)
php "$repo_dir/deploy/verify-package.php" "$stage_dir/package.zip"
mv "$stage_dir/package.zip" "$archive"
echo "Package: $archive"
shasum -a 256 "$archive"
