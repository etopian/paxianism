#!/bin/sh
# Entrypoint of the `build` container.
#
# It runs ONCE, before app / worker / scheduler, and answers TWO
# questions about the bind-mounted project:
#
#   1. Has the site been built at all? The project is bind-mounted, so
#      `vendor/` and `public/build/` come from the HOST -- and on a
#      fresh checkout (or a fresh clone on a server) they are simply
#      not there, which makes every page 500 until somebody runs
#      Composer and npm by hand.
#
#   2. Has anything it built CHANGED? After a build the container
#      records a MANIFEST of its inputs -- sha256sum listings of the
#      Composer files, the npm files and every front-end source file
#      -- under storage/app/build/. On a later run the inputs are
#      hashed again and compared with the recorded manifest: changed
#      inputs mean `composer install` (with a `composer update`
#      fallback when the lock is out of sync), `npm install` and a
#      fresh `npm run build`, so a `git pull` + `docker compose up`
#      deploys a new dependency or a new view without anybody running
#      anything by hand.
#
# So: install what is missing, rebuild what changed, then exit 0. An
# up-to-date run hashes the sources (a second or two) and touches
# nothing. A failed step exits non-zero BEFORE its manifest is
# recorded, so the next start retries it.

set -e

# The application directory. The container mounts it at /app; the
# override exists so the script can be exercised on a scratch copy.
APP_DIR="${APP_DIR:-/app}"

if [ ! -d "$APP_DIR" ]; then
    echo "build: $APP_DIR does not exist -- the project directory is not mounted." >&2
    exit 1
fi

cd "$APP_DIR"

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
if [ ! -f "$APP_DIR/composer.json" ]; then
    echo "build: $APP_DIR/composer.json is missing -- the project directory is not bind-mounted." >&2
    echo "build: expected a volume like  - ../htdocs:/app  in docker-compose.yml." >&2
    exit 1
fi

# Composer and npm want a writable HOME; the host user has none in the
# image, so the image points both caches at /tmp.
export HOME="${HOME:-/tmp}"
export COMPOSER_HOME="${COMPOSER_HOME:-/tmp/composer}"
export NPM_CONFIG_CACHE="${NPM_CONFIG_CACHE:-/tmp/npm-cache}"
mkdir -p "$COMPOSER_HOME" "$NPM_CONFIG_CACHE" 2>/dev/null || true

# Deterministic sorting and hashing, whatever the locale is: the
# manifests are compared byte for byte across runs.
LC_ALL=C
export LC_ALL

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

# --- the build manifests -----------------------------------------------
# One manifest per build step, stored OUTSIDE git (storage/ is
# ignored) and OUTSIDE the caches `optimize:clear` wipes, so the
# baseline survives a deploy. Each manifest is a sha256sum LISTING --
# "<hash>  <path>", one line per input file -- of what the step
# consumed. Content hashes only, never mtimes: a git checkout refreshes
# the mtime of every file it touches, and a checkout must not look
# like a change.
STATE_DIR="$APP_DIR/storage/app/build"
COMPOSER_MANIFEST="$STATE_DIR/composer.manifest"
NPM_MANIFEST="$STATE_DIR/npm.manifest"
ASSETS_MANIFEST="$STATE_DIR/assets.manifest"

if command -v sha256sum >/dev/null 2>&1; then
    CAN_DETECT_CHANGES=1
    mkdir -p "$STATE_DIR" 2>/dev/null || true
else
    # busybox always ships sha256sum; this is only a guard.
    CAN_DETECT_CHANGES=0
    echo "build: WARNING sha256sum is not available -- change detection is disabled, only missing artifacts are built." >&2
fi

# The Composer inputs: changing either file re-runs `composer install`.
composer_inputs() {
    {
        sha256sum composer.json 2>/dev/null || true
        sha256sum composer.lock 2>/dev/null || true
    } | sort
}

# The npm DEPENDENCY inputs: changing either file re-runs
# `npm install`.
npm_inputs() {
    {
        sha256sum package.json 2>/dev/null || true
        sha256sum package-lock.json 2>/dev/null || true
    } | sort
}

# The front-end BUILD inputs: the npm files (the bundle embeds the
# packages, so a dependency update must trigger a rebuild too), the
# Vite config, every file under resources/ and the static public/
# files -- except the build OUTPUT itself and a dev-server marker.
# The listings are SORTED AFTER hashing (not the file names before):
# that keeps the order stable without having to sort NUL-separated
# names, and it keeps file names with spaces alive through xargs
# (-print0 / -0).
build_inputs() {
    {
        sha256sum package.json 2>/dev/null || true
        sha256sum package-lock.json 2>/dev/null || true
        sha256sum vite.config.* 2>/dev/null || true
        if [ -d resources ]; then
            find resources/ -type f -print0 | xargs -0 -r sha256sum
        fi
        if [ -d public ]; then
            find public/ -type f ! -path 'public/build/*' ! -name 'hot' -print0 \
                | xargs -0 -r sha256sum
        fi
    } | sort
}

# --- comparing the current inputs with the recorded manifest -----------
# compare_manifest <stored-file> <label> <pending-file>
#
# Sets $DIFFERS (1 = changed, or nothing recorded yet) and moves the
# pending listing's path into $CURRENT_TMP for record_manifest /
# discard_manifest. NOTE: the caller writes the listing into a FILE
# and passes the path -- piping a generator into this function would
# run it in a pipeline subshell and the variables would never reach
# the parent shell. When a recorded manifest exists and differs, the
# first changed lines are logged so `docker compose logs build` says
# WHICH file changed.
compare_manifest() {
    _stored=$1
    _label=$2
    _pending=$3

    CURRENT_TMP=$_pending

    DIFFERS=1
    if [ -f "$_stored" ] && cmp -s "$_stored" "$_pending"; then
        DIFFERS=0
    fi

    if [ "$DIFFERS" = "1" ] && [ -f "$_stored" ]; then
        echo "build: ${_label} inputs changed since the last build:"
        if command -v diff >/dev/null 2>&1; then
            diff "$_stored" "$_pending" 2>/dev/null | head -8 || true
        fi
    fi
}

# Writes the current inputs of one section into a fresh pending file
# and compares it with the recorded manifest. Used as:
#
#   detect_changes composer_inputs "$COMPOSER_MANIFEST" "composer"
#
# With change detection unavailable (no sha256sum) it only sets
# DIFFERS=0 -- the sections then act on missing artifacts alone.
detect_changes() {
    _generator=$1
    _stored=$2
    _label=$3

    DIFFERS=0
    CURRENT_TMP=""
    if [ "$CAN_DETECT_CHANGES" != "1" ]; then
        return 0
    fi

    if ! PENDING=$(mktemp "$STATE_DIR/.incoming.XXXXXX"); then
        echo "build: WARNING could not write to $STATE_DIR -- change detection is disabled for this input." >&2
        return 0
    fi

    # The generator runs in a SUBSHELL (command substitution), so its
    # output has to travel through the file -- a pipe into
    # compare_manifest would strand DIFFERS / CURRENT_TMP in the
    # subshell and the sections would never rebuild.
    if ! "$_generator" >"$PENDING"; then
        rm -f "$PENDING"
        echo "build: WARNING could not hash the ${_label} inputs -- skipping change detection for them." >&2
        return 0
    fi

    compare_manifest "$_stored" "$_label" "$PENDING"
}

# Records the pending listing (atomic rename). Non-fatal: an
# unwritable state directory degrades to "detect nothing, act only on
# missing artifacts".
record_manifest() {
    _stored=$1
    if [ -n "$CURRENT_TMP" ] && [ -f "$CURRENT_TMP" ]; then
        mv "$CURRENT_TMP" "$_stored" 2>/dev/null \
            || echo "build: WARNING could not record $_stored -- change detection stays off for this input." >&2
    fi
    CURRENT_TMP=""
}

did_something=0

# --- the PHP dependencies ----------------------------------------------
# Act when vendor/ is missing or incomplete (the fresh-checkout case)
# OR when a recorded manifest exists and the current composer.json /
# composer.lock hashes differ from it. The recorded-manifest guard
# matters: without a baseline, DIFFERS is 1 simply because nothing has
# been recorded yet -- and the first run of this entrypoint on an
# already-built site must NOT rebuild, only record the baseline.
detect_changes composer_inputs "$COMPOSER_MANIFEST" "composer"

if [ ! -f vendor/autoload.php ] || [ ! -f vendor/composer/installed.json ]; then
    echo "build: vendor/ is missing or incomplete -- running composer install ..."
    composer install \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        ${COMPOSER_FLAGS:-}
    did_something=1
elif [ "$DIFFERS" = "1" ] && [ -f "$COMPOSER_MANIFEST" ]; then
    echo "build: composer sources changed -- running composer install ..."
    if ! composer install \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        ${COMPOSER_FLAGS:-}
    then
        echo "build: composer install failed -- composer.lock is probably out of sync with composer.json; running composer update ..." >&2
        composer update \
            --no-interaction \
            --prefer-dist \
            --no-progress \
            ${COMPOSER_FLAGS:-}
    fi
    did_something=1
else
    echo "build: vendor/ is present and the composer manifest matches -- skipping composer install."
fi

record_manifest "$COMPOSER_MANIFEST"

# --- the npm packages ----------------------------------------------------
# Same shape as the composer section. A DEPENDENCY change re-runs
# `npm install` (it updates node_modules in place, exactly what a
# `git pull`-deploy wants); a missing node_modules/ gets the exact
# `npm ci` when a lock file exists. `node_modules/.package-lock.json`
# is what npm writes when an install FINISHED -- its absence catches a
# half-finished install just like vendor/composer/installed.json does
# for Composer.
detect_changes npm_inputs "$NPM_MANIFEST" "npm"

if [ ! -f node_modules/.package-lock.json ]; then
    echo "build: node_modules/ is missing or incomplete -- installing the npm packages ..."
    if [ -f package-lock.json ]; then
        npm ci ${NPM_FLAGS:-}
    else
        npm install ${NPM_FLAGS:-}
    fi
    did_something=1
elif [ "$DIFFERS" = "1" ] && [ -f "$NPM_MANIFEST" ]; then
    echo "build: package.json / package-lock.json changed -- running npm install ..."
    npm install ${NPM_FLAGS:-}
    did_something=1
else
    echo "build: node_modules/ is present and the npm manifest matches -- skipping npm install."
fi

record_manifest "$NPM_MANIFEST"

# --- the front-end assets ------------------------------------------------
# `public/build/manifest.json` is what the Vite helper reads; without
# it every page renders unstyled (no CSS, no JS). The manifest lists
# the npm files too, so a dependency change rebuilds the bundle as
# well -- the bundle embeds the packages it imported.
detect_changes build_inputs "$ASSETS_MANIFEST" "asset"

if [ ! -f public/build/manifest.json ]; then
    echo "build: public/build/manifest.json is missing -- running npm run build ..."
    npm run build
    did_something=1
elif [ "$DIFFERS" = "1" ] && [ -f "$ASSETS_MANIFEST" ]; then
    echo "build: front-end sources changed -- running npm run build ..."
    npm run build
    did_something=1
else
    echo "build: public/build is present and the asset manifest matches -- skipping npm run build."
fi

record_manifest "$ASSETS_MANIFEST"

# --- a stale dev-server marker ----------------------------------------
# `public/hot` is written by `vp dev` and removed on a graceful stop. If
# the dev server was killed it survives, and every page points its asset
# tags at a port nobody listens to (a blank page). The app falls back to
# the built manifest itself, so this is only a warning.
if [ -f "$APP_DIR/public/hot" ]; then
    echo "build: WARNING $APP_DIR/public/hot exists -- a dev server was running on the host." >&2
    echo "build: if pages render unstyled, remove it:  rm -f public/hot" >&2
fi

if [ "$did_something" = "0" ]; then
    echo "build: the site is already built and up to date -- nothing to do."
else
    echo "build: done."
fi

exit 0
