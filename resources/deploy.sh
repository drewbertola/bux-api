#!/bin/bash
# Deploys the API from the checked-out repository, on the web server. Run it as the
# user who owns the clone (normally /var/www/bux). From your own machine:
#
#   ssh mail.seekerinc.com 'cd /var/www/bux && resources/deploy.sh'
#
# The Angular app is sent separately by scripts/deploy in the bux repository.
#
# No `php artisan migrate` here, on purpose: the production tables were created before
# this app had migrations, so Laravel lists them as pending and would try to create them
# again. Run a new migration by hand when one is added.
set -euo pipefail

cd "$(dirname "$(readlink -f "$0")")/.."
ROOT="$PWD"

if [ ! -f "$ROOT/.env" ]; then
    echo ".env is missing in $ROOT" >&2
    exit 1
fi

if git rev-parse --abbrev-ref --symbolic-full-name '@{u}' >/dev/null 2>&1; then
    git pull --ff-only
fi

# scripts are skipped here; package discovery runs below
composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
# a cache left by an install with dev packages names classes that are now gone,
# and artisan cannot start until it is removed
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
php artisan package:discover

# The commands above succeeding does not prove the site works. /api/whoami is public and
# answers 200 when the app boots and its session store can be read.
APP_URL="$(php artisan tinker --execute 'echo config("app.url");')"
STATUS="$(curl -sS --max-time 20 -o /dev/null -w '%{http_code}' "${APP_URL%/}/api/whoami" || true)"
if [ "$STATUS" != "200" ]; then
    echo >&2
    echo "Deploy FAILED: ${APP_URL%/}/api/whoami answered ${STATUS:-nothing}, not 200." >&2
    echo "See storage/logs/laravel.log" >&2
    exit 1
fi

echo "Deployed $(git -C "$ROOT" log -1 --format=%h); /api/whoami answered 200"
