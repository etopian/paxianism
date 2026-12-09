# Running Paxianism in Docker

The application is **bind-mounted, not baked into the image**: the
container only carries the runtime (php-fpm + nginx + supervisord +
ffmpeg) and its configuration, and `docker-compose.yml` mounts the
**`htdocs/`** directory (the Laravel project) at `/app`. An edit on the
host is live in the container, and everything PHP writes (uploads, logs,
compiled views) stays owned by your host user.

Only `htdocs/` is mounted: this directory -- the docker configuration
itself -- stays outside the containers, so the application can never
read it.

```
htdocs/                            the Laravel application (mounted at /app)
docker/                            the docker configuration (NOT mounted)
  Dockerfile                     php-fpm + nginx + supervisor + ffmpeg (no app code)
  Dockerfile.build               the same image + Composer + Node.js (one-shot build)
  docker-compose.yml             build + app + worker + scheduler + typesense
  docker-compose.mysql.yml       MySQL -- its own container and stack
  docker-compose.nginx-proxy.yml the shared front door (optional)
  .env.example                   -> copy to .env
  build.sh                       build / push both images
  resources/
    entrypoint.sh                waits for MySQL, optional migrations, execs supervisord
    build-entrypoint.sh          installs vendor/ + builds public/build when missing or stale
                                 (a manifest of hashed inputs lives in .build-manifests/)
    nginx/nginx.conf             non-root nginx (pid + temp paths in /tmp)
    nginx/laravel.conf           the Laravel site, incl. the /storage alias
    php/php.ini                  upload limits (config/media.php caps at 50 MB)
    php/opcache.ini              validate_timestamps = 1 (the code is bind-mounted)
    php/fpm-pool.conf            clear_env = no, so compose env reaches PHP
    php-fpm/php-fpm-healthcheck  the container HEALTHCHECK
    supervisor/                  one supervisord per container
```

## Services

| Service     | Container runs                                | Network                 |
| ----------- | --------------------------------------------- | ----------------------- |
| `build`     | one-shot: `composer install` + `npm install` + `npm run build` when missing OR changed, then exits | `paxianism` |
| `app`       | supervisord → `php-fpm` + `nginx` (:8080)     | `paxianism`, `nginx-proxy` |
| `worker`    | supervisord → `php artisan queue:work`        | `paxianism`             |
| `scheduler` | supervisord → `php artisan schedule:work`     | `paxianism`             |
| `reverb`    | supervisord → `php artisan reverb:start` (WebSocket server) | `paxianism`, `nginx-proxy` |
| `typesense` | `typesense/typesense:28.0`                    | `paxianism`             |
| `mysql`     | `mysql:8.4` (separate compose file)           | `paxianism`             |
| `nginx-proxy` | `nginxproxy/nginx-proxy` (separate file)    | `nginx-proxy`           |

Supervisord is what keeps the processes alive: it restarts `queue:work`
when it exits (`--max-time`, a crash, a deploy) and stops it as a
**process group**, so a job that is still running gets the signal
instead of being orphaned.

```
docker compose exec app      supervisorctl status
docker compose exec worker   supervisorctl status
docker compose exec worker   supervisorctl restart laravel-worker:*
docker compose exec scheduler supervisorctl status
docker compose exec reverb   supervisorctl status
```

## The WebSocket server (reverb)

The live "your track finished processing" events travel over a
WebSocket, served by **Laravel Reverb** in its own container:

```
browser  --wss-->  ws.paxianism.com (nginx-proxy, TLS)  -->  reverb:6001
```

- The container joins BOTH networks: `paxianism` (it runs artisan, so
  it needs the app code) and `nginx-proxy` (so the front door can
  route the domain to it).
- nginx-proxy discovers it through `VIRTUAL_HOST=ws.paxianism.com` /
  `VIRTUAL_PORT=6001` and issues the certificate through
  acme-companion (`LETSENCRYPT_HOST` / `LETSENCRYPT_EMAIL`). The
  domain must point at this host first.
- `REVERB_SERVER_HOST` / `REVERB_SERVER_PORT` (docker/.env) are what
  the server BINDS inside the container; `REVERB_HOST` /
  `REVERB_PORT` / `REVERB_SCHEME` (`ws.paxianism.com` / `443` /
  `https`) are what the BROWSER connects to -- the same values the
  page's CSP and its Echo bootstrap read.
- The AUTH handshake for private channels is not served by reverb:
  Echo posts it to the APP container (`/broadcasting/auth`), which
  checks the session and asks the `TrackPolicy`. Reverb only relays
  frames.
- The proxy's `zz-websocket.conf` raises nginx's read/send timeouts;
  without it nginx's 60 s default would cut every idle WebSocket.

Run without the WebSocket server by setting `BROADCAST_CONNECTION=log`
in docker/.env: the pages then never try to connect (the Echo
bootstrap is gated on the configuration) and uploads just don't get
the live waveform update -- a reload still shows it.

```bash
docker compose exec reverb supervisorctl status
```

## First run

```bash
cd ~/paxianism/docker

# 0. the two shared networks (external, so `down` can never delete them)
docker network create paxianism
docker network create nginx-proxy

# 1. the container environment
cp .env.example .env
$EDITOR .env                              # passwords, VIRTUAL_HOST, APP_URL
php ../htdocs/artisan key:generate --show # put the key into APP_KEY

# 2. (optional) the dependencies -- the `build` service below does this
#    for you when vendor/ or public/build/ are missing
cd ../htdocs && composer install && npm ci && npm run build && cd ../docker

# 3. the front door and the database
docker compose -f docker-compose.nginx-proxy.yml up -d
docker compose -f docker-compose.mysql.yml up -d

# 4. the application
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --class=Database\\Seeders\\LaratrustSeeder
```

Then open `http://paxianism.localhost` (or whatever `VIRTUAL_HOST` says).

`RUN_MIGRATIONS=true` in `.env` makes the app container migrate on every
start; leave it off and run migrations by hand when you deploy.

## The `build` service (the site is built for you)

The `htdocs/` directory is bind-mounted, so `vendor/` and
`public/build/` come from the HOST -- and on a fresh checkout they are
not there, which makes every page 500 until somebody runs Composer and
npm by hand.

**The directory has to be writable by the container user.** The build
(and the app containers) run as `${PUID}:${PGID}` from `.env` -- by
default `1000:1000`, which is the `build` user the image carries. When
`htdocs/` on the host belongs to a DIFFERENT uid, the first
`mkdir node_modules` fails with npm's cryptic `EACCES` dump. The build
container now refuses up front with the exact mismatch and the two
fixes: match `PUID`/`PGID` in `docker/.env` to the directory's owner,
or `sudo chown -R 1000:1000 <project>/htdocs` on the host. (Running
with a PUID other than 1000 still works -- npm and Composer only need
WRITE permission, not a passwd entry.)

The **`build`** service answers exactly that question, once, before the
other three start:

```bash
docker compose up -d          # build runs first, app/worker/scheduler wait for it
docker compose logs build     # what it decided and what it installed
```

It also records a MANIFEST of what it built: sha256sum listings of its
inputs in `htdocs/.build-manifests/` (`composer.manifest`,
`npm.manifest`, `assets.manifest` -- gitignored). Every start re-hashes
the inputs and compares them with the recorded manifest, and each of
the three sections decides INDEPENDENTLY:

* vendor/autoload.php (or vendor/composer/installed.json) missing
  -> `composer install --no-interaction --prefer-dist --no-dev`
* composer.json / composer.lock changed since the recorded manifest
  -> `composer install --no-dev` (and a `composer update --no-dev`
  fallback when the lock is out of sync with composer.json)
* **composer.manifest missing** -> `rm -rf vendor` + a from-scratch
  `composer install --no-dev`
* node_modules incomplete -> `npm ci` (or `npm install` without a lock
  file)
* package.json / package-lock.json changed -> `npm install`
* **npm.manifest missing** -> `rm -rf node_modules` + a from-scratch
  `npm ci` / `npm install`
* public/build/manifest.json missing, OR the built JS or CSS output
  missing, OR the Vite config, the files under resources/ or public/,
  or the npm files changed -> `npm run build`
* **assets.manifest missing** -> `rm -rf public/build` + a from-scratch
  `npm run build`
* nothing missing and nothing changed -> it says so and exits in a
  second, touching nothing

The manifests are content hashes in a fixed order -- never mtimes (a
`git checkout` refreshes mtimes and must not look like a change), and
never the build output itself. They live in a hidden directory in the
app root (gitignored), outside the caches `optimize:clear` wipes, so
the baseline survives a deploy. A failed step exits non-zero BEFORE
its manifest is recorded, so the next start retries that section.

**A missing manifest forces a clean rebuild of its section**: the
container has never verified that state, so it deletes the output
(`vendor/`, `node_modules/` or `public/build/`) and rebuilds from
scratch -- a manifest must describe a state the container actually
built. Because the project is bind-mounted, the first run after
upgrading to this entrypoint therefore wipes the host's `vendor/` and
reinstalls it `--no-dev`: PHPUnit, Pint and PHPStan are gone from
`vendor/` afterwards. Run `composer install` on the host once if you
test there. The forced rebuild happens once; the recorded manifests
make every later start a no-op.

`app`, `worker` and `scheduler` declare
`depends_on: build: condition: service_completed_successfully`, so a
FAILED build (a broken `composer.lock`, a Vite error) keeps the stack
down instead of serving 500s. `restart: "no"` -- it is a one-shot job,
never a loop.

**The image** (`Dockerfile.build` -> `paxianism/build:latest`) is the
**same image the live containers run** (`paxianism/app:latest`, built
from `Dockerfile`) plus Composer and Node.js, so the PHP dependencies
are resolved against exactly the PHP the application is served by.
Compose passes the base as a named context (`service:app`), so a fresh
machine never needs a hand-built `paxianism/app:latest` first;
`./build.sh` builds both images by hand.

It runs as `PUID:PGID` like the others, so `vendor/` and
`public/build/` stay owned by you on the host. Extra flags go through
`COMPOSER_FLAGS` / `NPM_FLAGS` in `docker/.env` (appended to the
built-in ones: the container already runs Composer with
`--no-interaction --prefer-dist --no-progress` and, by default,
`--no-dev`).

**The dev packages are a variable.** Set `COMPOSER_WITH_DEV=1` in
`docker/.env` to install the require-dev packages (PHPUnit, Pint,
PHPStan) into `vendor/` as well; leave it empty for the production
vendor. The choice is recorded in the composer manifest, so flipping
it re-runs `composer install` once on the next start -- the rest of
the stack is untouched. The PHP extensions themselves (including
`sockets`, composer's `ext-sockets`) come from the base image
(`Dockerfile`), so both images always run the same PHP.

## MySQL and the migrations

The project has only ever been migrated on SQLite, and one migration
assumed SQLite's rules: `2026_12_11_000002_move_content_to_personas`
dropped the indexes that use a column before dropping the column. MySQL
refuses that when a SURVIVING foreign key still needs the index
(`SQLSTATE[HY000]: 1553 Cannot drop index
'community_post_votes_post_id_user_id_unique'`), and it does not need
the drop at all -- `DROP COLUMN` shrinks the index by itself.

That migration now only removes the indexes by hand on SQLite. A fresh
`php artisan migrate` runs clean on MySQL 8.4 (and still on SQLite).

## Filling the search index

Typesense is reachable from the containers at `http://typesense:8108`
(`TYPESENSE_HOST=typesense` in `.env`); it is **not** published to the
host. The collections are created by Scout on first write, so:

```bash
docker compose exec app php artisan scout:import "App\Models\Track"
docker compose exec app php artisan scout:import "App\Models\Persona"
docker compose exec app php artisan scout:import "App\Models\Playlist"
```

`App\Support\SearchEngine` falls back to the database when the search
server is unreachable, so a stopped Typesense degrades the search page
instead of breaking it.

## Why the containers run as PUID:PGID

The `htdocs/` directory is bind-mounted, so its files belong to your host
user. If the container ran as root (or as `www-data`), PHP could not
write to `storage/` or `bootstrap/cache`, and every upload would land on
your disk owned by someone else. `user: "${PUID}:${PGID}"` in compose
solves both; set them to `id -u` / `id -g` if you are not 1000:1000.

That is also why nginx listens on **8080** (not 80), keeps its pid file
and temp paths in `/tmp`, and has no `user` directive -- nothing in the
image needs root.

## `/storage` and the public disk

`public/storage` on the host is a symlink to a **host** path
(`/home/<you>/paxianism/htdocs/storage/app/public`), which is dead inside the
container. Because the project is bind-mounted, `php artisan
storage:link` would rewrite a file in your working copy -- so nginx
serves it with an alias instead:

```nginx
location /storage/ { alias /app/storage/app/public/; }
```

`Storage::disk('public')->url()` still returns `APP_URL/storage/...` and
resolves there. No symlink surgery on the host.

## The private audio (nginx serves it, not PHP)

A track's audio lives on the **private** `tracks` disk
(`/app/storage/app/tracks`, `config/filesystems.php`) -- never under the
web root. `App\Http\Controllers\AudioStreamController` decides who may
hear a track and then, when `AUDIO_ACCEL_REDIRECT=true` (the default in
`docker/.env`), answers with an `X-Accel-Redirect` header and exits:

```php
X-Accel-Redirect: /protected-audio/audio/<the track's audio_path>
```

The image's nginx carries the matching location
(`resources/nginx/laravel.conf`):

```nginx
location /protected-audio/ {
    internal;
    alias /app/storage/app/tracks/;
    gzip off;
}
```

`internal` makes the location unreachable from the outside -- a direct
`GET /protected-audio/...` is a 404, only the internal redirect gets
in. nginx then delivers the bytes itself with `sendfile`, sets
`Content-Length` / `ETag` / `Last-Modified` / `Accept-Ranges: bytes` and
answers the `Range:` requests (`206 Partial Content`), so **the php-fpm
worker is free within milliseconds** instead of being tied up for the
whole playback. The visibility rules stay in PHP: nginx only ever
serves a file PHP already authorised.

Both endpoints under `/audio/` use it: the audio itself
(`/audio/{track}`) and the waveform peaks JSON
(`/audio/{track}/peaks`), which lives next to the audio on the same
private disk.

Notes:

* **Audio must never be gzipped** -- compression breaks Range
  semantics and seeking starts returning `200`. `gzip_types` in
  `resources/nginx/nginx.conf` lists no audio type and the location
  turns gzip off explicitly.
* The nginx config is baked into the **image**, so changing it needs a
  rebuild (`docker compose up -d --build`), not just a reload.
* Set `AUDIO_ACCEL_REDIRECT=false` when the application is NOT served
  by that nginx (`php artisan serve`, a different web server): the
  controller then falls back to `response()->file()`, which supports
  Range requests too, only slower.
* Check it with
  `curl -I -H "Range: bytes=0-1023" https://<host>/audio/<slug>` --
  expect `206`, `Accept-Ranges: bytes` and a `Content-Range` header.

## Uploads

`config/media.php` allows 50 MB per file, so the image sets
`upload_max_filesize=64M`, `post_max_size=80M` and nginx
`client_max_body_size 100M`. nginx-proxy in front has **no**
`client_max_body_size` in its template, so its nginx default of 1 MB
applies -- an upload would fail with `413 Request Entity Too Large`
before it ever reaches PHP.

`docker-compose.nginx-proxy.yml` therefore mounts
`resources/nginx-proxy/zz-uploads.conf` into the proxy's
`/etc/nginx/conf.d/`, where it is read in the http context and inherited
by every generated vhost. If you run your own nginx-proxy, add the
equivalent there.

## The client IP (the audience analytics need it)

The analytics answer "who listened to my music?" -- and the only way to
know where a listener is, is their address. The chain that carries it
has three links, and every one of them has to be right or EVERY play
is attributed to the proxy:

```
visitor -> nginx-proxy -> the app's nginx -> php-fpm
```

1. **nginx-proxy** forwards the address out of the box: it sets
   `X-Forwarded-For` (the incoming value plus its own `$remote_addr`)
   and `X-Real-IP` to the client that talked to it. Nothing to
   configure -- but it only knows the address of the host in front of
   it, so a CDN has to be in front of nginx-proxy for that to be the
   visitor's address.

2. **The app's nginx** restores it with the realip module
   (`docker/resources/nginx/nginx.conf`):

   ```nginx
   real_ip_header X-Forwarded-For;
   real_ip_recursive on;
   set_real_ip_from 10.0.0.0/8;
   set_real_ip_from 172.16.0.0/12;
   set_real_ip_from 192.168.0.0/16;
   ```

   The `set_real_ip_from` lines are the DOCKER networks: only a proxy
   on those networks may rewrite the address. **If you add a CDN (or
   any other proxy) in front of nginx-proxy, add its ranges here too**,
   otherwise nginx ignores the header and PHP sees the address of the
   previous hop.

3. **Laravel** has to trust the proxies as well, or `$request->ip()`
   returns the address of the proxy it received the request from. That
   is what `TRUSTED_PROXIES` in `docker/.env` is for:

   ```dotenv
   # The networks the proxies live on. "*" trusts every proxy, which is
   # only safe while nothing can reach PHP directly -- the app publishes
   # no port in production, so it is safe here.
   TRUSTED_PROXIES=*
   ```

   With the chain above in place, `$request->ip()` is the visitor's
   address and the geocoder (`App\Support\GeoIp`, the GeoLite2 country
   database in `resources/geoip/`) turns it into a country.

To check what the app sees:

```bash
docker compose exec app php artisan tinker --execute="echo request()->ip();"
# or, in the app's nginx:
docker compose exec app curl -s http://127.0.0.1:8080/ | grep -o 'REMOTE_ADDR.*'
```

If every play comes from one country (or none at all), the chain above
is broken -- work through it from the outside in.

## Environment precedence

The project's own `.env` is bind-mounted and still read by Laravel, but
the container environment wins: Laravel loads `.env` with an immutable
dotenv, so `DB_HOST=mysql`, `TYPESENSE_HOST=typesense`, `APP_KEY`, ...
from `docker/.env` override the same keys in `~/paxianism/htdocs/.env`.
Keep the project's `.env` for the host-side tooling (`php artisan test`,
`composer lint`, tinker); `docker/.env` is what the containers see.

## The test suite

The suite runs on the **host**, from `htdocs/`, against
`htdocs/database/database.testing.sqlite` -- not inside these
containers. Keep using `composer test` there.

## Troubleshooting

```bash
docker compose logs -f app                 # nginx + php-fpm + entrypoint
docker compose exec app sh                 # a shell in the container
docker compose exec app php artisan about
docker compose ps                          # health of every service
```

* **`413 Request Entity Too Large`** -- nginx-proxy is missing the
  `client_max_body_size` override (see **Uploads**).
* **`500` with "No application encryption key has been specified"** --
  `APP_KEY` is empty in `docker/.env`.
* **Typesense container restarts with "Data directory /data does not
  exist"** -- only happens when `/data` is not a volume; keep the
  `typesense-data` volume.
* **A stale `public/hot` file** blanks the page (see the project's
  `AGENTS.md`): `rm -f ../htdocs/public/hot && npm run build`.
* **The queue worker never picks anything up** -- the container needs
  `QUEUE_CONNECTION=database` and the `jobs` table
  (`php artisan migrate`).
