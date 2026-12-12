# Runtime image for the Paxianism Laravel application.
#
# The application source is NOT copied into the image: docker-compose
# bind-mounts the htdocs/ directory (the Laravel project) to /app, so
# the image only carries the runtime (php-fpm + nginx + supervisord +
# ffmpeg) and its config. The docker configuration itself is never
# mounted into the container.
#
# Because the code is bind-mounted, the container runs as the HOST user
# (PUID/PGID in docker/.env, wired through `user:` in compose) so that
# everything PHP writes -- uploads, logs, compiled views, the SQLite
# test file -- stays owned by you on the host. That is why nginx listens
# on 8080 and every writable path points at /tmp: nothing in the image
# needs root.

ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-fpm-alpine

# nginx serves public/ and proxies *.php to php-fpm; supervisord keeps
# both (or the queue worker / the scheduler) alive; ffmpeg + ffprobe are
# what App\Jobs\ProcessTrackAudio and App\Support\AudioProbe shell out
# to; fcgi is what php-fpm-healthcheck talks to.
RUN apk add --no-cache \
        nginx \
        supervisor \
        ffmpeg \
        fcgi \
        tzdata \
        curl \
        ca-certificates \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        linux-headers \
    && rm -rf /var/cache/apk/*

# PHP extensions.
#   pdo_mysql  - the MySQL container
#   mysqli     - the MySQL container (the mysqli driver, declared in
#                 composer.json's ext-* requirements)
#   pdo_sqlite - the test database (database/database.testing.sqlite)
#   gd         - Intervention Image (App\Support\ImageProcessor)
#   intl       - Laravel's number/date formatting
#   zip, exif  - uploads / image metadata
#   pcntl      - the queue worker (signals, --max-time, graceful stop)
#   bcmath     - numeric helpers
#   sockets    - raw TCP/UDP sockets (composer ext-sockets)
#   opcache    - bytecode cache
#   redis      - optional (REDIS_CLIENT=phpredis)
#   dba        - getID3's optional tag cache (composer ext-dba)
#
# getID3 (james-heinrich/getid3 -- the tag reader behind the
# "fill the form from the file" feature) suggests a set of
# extensions. The base image already carries ctype, exif, iconv,
# json, libxml, mbstring, SimpleXML, sqlite3, xml and zlib, so the
# only two that are missing here are mysqli and dba. (The Windows
# only ext-com_dotnet and the RAR ext-rar are deliberately NOT
# installed: the app never reads a RAR archive, and COM does not
# exist on Linux.)
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/sbin/
RUN chmod +x /usr/local/sbin/install-php-extensions \
    && install-php-extensions \
        pdo_mysql mysqli pdo_sqlite gd intl zip exif pcntl bcmath sockets opcache redis dba \
    && apk del .build-deps

# ---------------------------------------------------------------------
# PHP tuning (uploads are capped at 50 MB by config/media.php)
# ---------------------------------------------------------------------
COPY resources/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY resources/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini

# ---------------------------------------------------------------------
# php-fpm pool: clear_env = no is essential -- the container's
# environment (DB_HOST, TYPESENSE_HOST, APP_KEY, ...) has to reach PHP.
# ---------------------------------------------------------------------
COPY resources/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
RUN rm -f /usr/local/etc/php-fpm.d/zz-docker.conf /usr/local/etc/php-fpm.d/www.conf

# ---------------------------------------------------------------------
# nginx + supervisord + the entrypoint
# ---------------------------------------------------------------------
COPY resources/nginx/nginx.conf /etc/nginx/nginx.conf
COPY resources/nginx/laravel.conf /etc/nginx/conf.d/laravel.conf
RUN rm -f /etc/nginx/conf.d/default.conf

# The direct audio delivery (`secure_link`). The TEMPLATE is baked in;
# the entrypoint substitutes AUDIO_NGINX_SECRET into it at startup and
# writes the live config next to it. The directory is world-writable
# because the container runs as the host user (PUID/PGID) and nginx's
# include reads it at reload. With no secret set, no file is written:
# the location does not exist and `/audiofile/...` falls through to
# PHP (there is deliberately no live location with a placeholder
# secret -- a well-known MAC secret would let anyone read the private
# disk without the visibility rule).
COPY resources/nginx/audiofile.conf.template /etc/nginx/audiofile.d/audiofile.conf.template
RUN chmod 0777 /etc/nginx/audiofile.d

COPY resources/supervisor/ /etc/supervisor/
# So `supervisorctl` works with no arguments inside the containers
# (it defaults to /etc/supervisord.conf, and the socket / client
# settings live in base.conf).
RUN ln -sf /etc/supervisor/base.conf /etc/supervisord.conf
COPY resources/php-fpm/php-fpm-healthcheck /usr/local/sbin/php-fpm-healthcheck
COPY resources/entrypoint.sh /usr/local/sbin/entrypoint
# NOTE: /tmp/nginx is deliberately NOT created here. The container runs
# as the host user, and nginx creates its temp directories itself --
# a root-owned /tmp/nginx would only make them unwritable.
RUN chmod +x /usr/local/sbin/php-fpm-healthcheck /usr/local/sbin/entrypoint

# nginx on 8080 (published through nginx-proxy via VIRTUAL_PORT), php-fpm
# on 9000 (loopback only -- nginx is the only client).
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD php-fpm-healthcheck || exit 1

WORKDIR /app

ENTRYPOINT ["/usr/local/sbin/entrypoint"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/supervisord-app.conf"]
