#!/usr/bin/env bash
# Deploys GateKeeper on the server: pull, install, migrate, build.
# Usage: ./deploy.sh        (run from anywhere; set BRANCH=... to deploy another branch)
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKEND="$ROOT/backend"
FRONTEND="$ROOT/frontend"
BRANCH="${BRANCH:-main}"
WEB_USER="${WEB_USER:-www-data}"

export APP_ENV=prod

step() { printf '\n==> %s\n' "$1"; }

step "git pull ($BRANCH)"
cd "$ROOT"
git pull --ff-only origin "$BRANCH"

step "composer install"
cd "$BACKEND"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

step "composer dump-autoload"
composer dump-autoload --optimize --classmap-authoritative --no-dev

step "symfony cache clear"
php bin/console cache:clear --env=prod --no-debug

step "doctrine migrations"
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --env=prod

step "npm install"
cd "$FRONTEND"
npm install

step "npm run build"
npm run build

# The web server must be able to write var/ (SQLite database, cache, logs, sessions).
if [ "$(id -u)" -eq 0 ]; then
  step "fixing var/ ownership ($WEB_USER)"
  chown -R "$WEB_USER:$WEB_USER" "$BACKEND/var"
  chmod -R u+rwX,g+rwX "$BACKEND/var"
else
  printf '\nNote: not running as root, so var/ ownership was not changed. If the site cannot write var/, run:\n  sudo chown -R %s:%s %s/var && sudo chmod -R u+rwX,g+rwX %s/var\n' "$WEB_USER" "$WEB_USER" "$BACKEND" "$BACKEND"
fi

printf '\nDeploy finished.\n'
