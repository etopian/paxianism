#!/bin/sh
# Entrypoint of every container built from this image (app, worker,
# scheduler). It only prepares the bind-mounted application and then
# hands over to supervisord -- nothing here is allowed to fail the
# container for a reason the operator cannot see in the log.

set -e

cd /app

# --- refuse to run as root --------------------------------------------
# The project is bind-mounted, so a root container would write uploads,
# logs and compiled views into YOUR working copy as root -- and php-fpm
# refuses to start without a `user` directive when it is root. The
# compose files set `user: ${PUID}:${PGID}`; this is the guard rail for
# a hand-written `docker run`.
if [ "$(id -u)" = "0" ]; then
    echo "entrypoint: this image must run as a NON-root user." >&2
    echo "entrypoint: pass the host user, e.g.  docker run --user \$(id -u):\$(id -g) ..." >&2
    echo "entrypoint: (docker-compose.yml already does it through PUID / PGID in docker/.env)." >&2
    exit 1
fi

# --- defaults the supervisor program files rely on --------------------
# %(ENV_WORKER_PROCESSES)s in conf.d/laravel-worker.conf is expanded by
# supervisord, so the variable has to exist even when compose did not
# set it.
export WORKER_PROCESSES="${WORKER_PROCESSES:-1}"

# --- sanity: is the application actually mounted? ---------------------
if [ ! -f /app/artisan ]; then
    echo "entrypoint: /app/artisan is missing -- the project directory is not bind-mounted." >&2
    echo "entrypoint: expected a volume like  - ../htdocs:/app  in docker-compose.yml." >&2
    exit 1
fi

if [ ! -d /app/vendor ]; then
    echo "entrypoint: /app/vendor is missing -- run 'composer install' on the host first." >&2
    exit 1
fi

# --- writable directories (best effort: they belong to the host user) --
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

# --- is the bind mount writable by us? -------------------------------
# A wrong PUID/PGID is the single most common failure of a bind-mounted
# Laravel app: the pages render, then every log line and every upload
# dies with "Permission denied". Say it in plain words instead.
for dir in storage/logs storage/framework/views storage/app bootstrap/cache; do
    if [ -d "/app/${dir}" ] && [ ! -w "/app/${dir}" ]; then
        echo "entrypoint: WARNING /app/${dir} is not writable by uid $(id -u):$(id -g)." >&2
        echo "entrypoint: set PUID / PGID in docker/.env to the owner of the project" >&2
        echo "entrypoint: (run 'id -u' and 'id -g' on the host), then restart." >&2
    fi
done

# --- the application key ---------------------------------------------
# APP_KEY may come from the container environment (docker/.env) or from
# the bind-mounted .env file. Check the way Laravel sees it.
if [ -z "${APP_KEY:-}" ] && ! grep -qs '^APP_KEY=base64:' /app/.env 2>/dev/null; then
    echo "entrypoint: APP_KEY is empty. Generate one on the host with" >&2
    echo "entrypoint:   php artisan key:generate --show" >&2
    echo "entrypoint: and put it in docker/.env (or .env)." >&2
fi

# --- wait for MySQL ---------------------------------------------------
# MySQL is a SEPARATE compose stack, so `depends_on: condition:
# service_healthy` cannot reach it. Poll instead; only when asked to
# (the app and the worker set WAIT_FOR_DB=true, the scheduler does not
# need it at boot).
if [ "${WAIT_FOR_DB:-false}" = "true" ]; then
    echo "entrypoint: waiting for the database at ${DB_HOST:-?}:${DB_PORT:-3306} ..."
    php -r '
        $host = getenv("DB_HOST") ?: "mysql";
        $port = getenv("DB_PORT") ?: "3306";
        $db   = getenv("DB_DATABASE") ?: "";
        $user = getenv("DB_USERNAME") ?: "";
        $pass = getenv("DB_PASSWORD") ?: "";
        $deadline = time() + (int) (getenv("DB_WAIT_SECONDS") ?: 120);
        while (time() < $deadline) {
            try {
                new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, [
                    PDO::ATTR_TIMEOUT => 3,
                ]);
                echo "entrypoint: database is up.\n";
                exit(0);
            } catch (Throwable $e) {
                usleep(1500000);
            }
        }
        fwrite(STDERR, "entrypoint: database still unreachable, giving up.\n");
        exit(1);
    ' || exit 1
fi

# --- migrations (opt in, and only ever on the web container) ----------
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "entrypoint: running migrations ..."
    php artisan migrate --force --ansi
fi

# --- clear the application caches (opt in, boot time) -----------------
# CLEAR_CACHES=true wipes every framework cache when the container
# boots: routes, config, application cache, compiled views, events --
# and finally `optimize:clear` for anything the first five missed
# (it also drops the compiled service/provider files in
# bootstrap/cache). Useful after a deploy, when the bootstrap/cache
# files on the bind mount were built from a different code state.
# It runs BEFORE the warm-up below, so CLEAR_CACHES=true together
# with CACHE_CONFIG=true composes cleanly: wipe everything, then
# rebuild. Remember the queue worker: it keeps the config it STARTED
# with in memory, so after a CONFIG change also restart it
# (`docker compose restart worker`, or `php artisan queue:restart`).
if [ "${CLEAR_CACHES:-false}" = "true" ]; then
    echo "entrypoint: clearing the application caches ..."
    php artisan route:clear --ansi
    php artisan config:clear --ansi
    php artisan cache:clear --ansi
    php artisan view:clear --ansi
    php artisan event:clear --ansi
    php artisan optimize:clear --ansi
fi

# --- optional warm-up -------------------------------------------------
if [ "${CACHE_CONFIG:-false}" = "true" ]; then
    php artisan config:cache --ansi
    php artisan route:cache --ansi
    php artisan view:cache --ansi
fi

# --- the nginx direct-delivery secret (app container only) ------------
# When AUDIO_NGINX_SECRET is set, substitute it into the secure_link
# template and write the live location. PHP mints the `audio_token`
# cookie with the SAME secret, so nginx can validate it locally and
# serve /audiofile/... straight from the private disk (see
# resources/nginx/audiofile.conf.template and
# htdocs/app/Support/AudioToken.php). Generate the value with
# `openssl rand -hex 32` -- hex only, because the value is substituted
# with sed (which treats `/` and `&` as special).
#
# No secret set: NO file is written, the location does not exist and
# `/audiofile/...` falls through to PHP. There is deliberately no live
# location with a placeholder secret -- a well-known MAC secret would
# let anyone read the private disk without the visibility rule.
if [ -n "${AUDIO_NGINX_SECRET:-}" ] && [ -f /etc/nginx/audiofile.d/audiofile.conf.template ]; then
    # The value travels through sed, which treats `/` and `&` as
    # special -- a non-hex secret would corrupt the location's md5
    # expression and 403 every stream while PHP computed MACs over the
    # pristine value. Refuse anything else (and retire a location a
    # previous boot may have written): PHP's own AudioToken::enabled()
    # applies the same hex rule, so the whole feature falls back to
    # the PHP stream route instead of failing on every play.
    case "${AUDIO_NGINX_SECRET}" in
        *[!0-9a-fA-F]*|[!0-9a-fA-F])
            rm -f /etc/nginx/audiofile.d/audiofile.conf
            echo "entrypoint: AUDIO_NGINX_SECRET is set but not hex-only -- the /audiofile/ location was NOT written; streams use the PHP route. Generate it with: openssl rand -hex 32" >&2
            ;;
        *)
            sed "s|__AUDIO_NGINX_SECRET__|${AUDIO_NGINX_SECRET}|g" \
                /etc/nginx/audiofile.d/audiofile.conf.template \
                > /etc/nginx/audiofile.d/audiofile.conf \
                && echo "entrypoint: wrote the nginx secure_link location (AUDIO_NGINX_SECRET set)." >&2
            ;;
    esac
fi

exec "$@"
