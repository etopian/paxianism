#!/bin/sh
# Entrypoint of the `build` container.
#
# It runs ONCE, before app / worker / scheduler, and answers one
# question: has the site been built? The project is bind-mounted, so
# `vendor/` and `public/build/` come from the HOST -- and on a fresh
# checkout (or a fresh clone on a server) they are simply not there,
# which makes every page 500 until somebody runs Composer and npm by
# hand.
#
# So: install what is missing, build what is missing, then exit 0. An
# empty run takes a second and touches nothing.

set -e

cd /app

# --- refuse to run as root --------------------------------------------
# Everything written here lands in the bind-mounted project. As root it
# would be owned by root on the host and the (non-root) app container
# could not write to it afterwards.
if [ "$(id -u)" = "0" ]; then
    echo "build: this image must run as a NON-root user." >&2
    echo "build: compose sets 'user: \${PUID}:\${PGID}'; for a hand-written run use --user \$(id -u):\$(id -g)." >&2
    exit 1
fi

# --- sanity: is the application actually mounted? ---------------------
if [ ! -f /app/composer.json ]; then
    echo "build: /app/composer.json is missing -- the project directory is not bind-mounted." >&2
    echo "build: expected a volume like  - ../htdocs:/app  in docker-compose.yml." >&2
    exit 1
fi

# Composer and npm want a writable HOME; the host user has none in the
# image, so the image points both caches at /tmp.
export HOME="${HOME:-/tmp}"
export COMPOSER_HOME="${COMPOSER_HOME:-/tmp/composer}"
export NPM_CONFIG_CACHE="${NPM_CONFIG_CACHE:-/tmp/npm-cache}"
mkdir -p "$COMPOSER_HOME" "$NPM_CONFIG_CACHE" 2>/dev/null || true

# --- writable directories (best effort: they belong to the host user) --
# `composer install` runs `php artisan package:discover`, which writes
# bootstrap/cache/packages.php and touches storage/.
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/app/tracks \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/testing \
    storage/logs \
    bootstrap/cache 2>/dev/null || true

did_something=0

# --- the PHP dependencies --------------------------------------------
# `vendor/autoload.php` is what every entry point (artisan, public/index.php)
# needs first. `installed.json` is what tells us the install actually
# finished rather than died halfway.
if [ ! -f /app/vendor/autoload.php ] || [ ! -f /app/vendor/composer/installed.json ]; then
    echo "build: vendor/ is missing or incomplete -- running composer install ..."
    composer install \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        ${COMPOSER_FLAGS:-}
    did_something=1
else
    echo "build: vendor/ is present, skipping composer install."
fi

# --- the front-end assets --------------------------------------------
# public/build/manifest.json is what the Vite helper reads; without it
# every page renders unstyled (no CSS, no JS).
if [ ! -f /app/public/build/manifest.json ]; then
    echo "build: public/build/manifest.json is missing -- installing the npm packages and building ..."
    if [ -f /app/package-lock.json ]; then
        npm ci ${NPM_FLAGS:-}
    else
        npm install ${NPM_FLAGS:-}
    fi
    npm run build
    did_something=1
else
    echo "build: public/build is present, skipping npm run build."
fi

# --- a stale dev-server marker ----------------------------------------
# `public/hot` is written by `vp dev` and removed on a graceful stop. If
# the dev server was killed it survives, and every page points its asset
# tags at a port nobody listens to (a blank page). The app falls back to
# the built manifest itself, so this is only a warning.
if [ -f /app/public/hot ]; then
    echo "build: WARNING /app/public/hot exists -- a dev server was running on the host." >&2
    echo "build: if pages render unstyled, remove it:  rm -f public/hot" >&2
fi

if [ "$did_something" = "0" ]; then
    echo "build: the site is already built -- nothing to do."
else
    echo "build: done."
fi

exit 0
