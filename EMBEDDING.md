# Embedding a Paxianism player on another website

Every public track can be embedded on any other website as a small
player. The player lives at:

```
https://YOUR-DOMAIN/embed/USERNAME/TRACK-SLUG
```

for example `https://paxianism.test/embed/demo/midnight-drive`.

The owner's **username is a prefix of the track slug** in the URL,
so an embed link identifies its track unambiguously even if the
same slug is used by another user later on. A slug that does not
belong to the given username returns a 404.

The **Embed** tab of the share modal (the share button on a track
card, or on the track page) hands out the ready-to-paste snippet:

```html
<iframe src="https://YOUR-DOMAIN/embed/demo/midnight-drive" width="100%" height="160" style="border:0;border-radius:12px;overflow:hidden" loading="lazy" allow="autoplay" title="Midnight Drive by Demo User"></iframe>
```

The embedded page is self-contained: no layout, no Vite assets, no
Livewire, no Alpine. The audio itself is streamed from the public
stream endpoint (`/audio/{track}`), which supports HTTP `Range`
requests, so seeking works inside the frame.

---

## 1. Why a webserver change is needed

A browser refuses to render a page inside an iframe when either of
these headers says so:

| Header | Blocking values | Modern replacement |
| --- | --- | --- |
| `X-Frame-Options` | `DENY`, `SAMEORIGIN` | `Content-Security-Policy: frame-ancestors` |
| `Content-Security-Policy` | `frame-ancestors 'self'`, `frame-ancestors 'none'` | — |

Two different servers are involved, and **both** have to agree:

1. **Your server** (the one running this app) must not forbid
   *other* sites from framing `/embed/...`.
2. **Their server** (the site that embeds the player) must not
   forbid *any* framing — that is out of your control. If the
   frame is empty on their site, check their `X-Frame-Options` /
   CSP first.

### What the app already does

The route carries the `App\Http\Middleware\AllowEmbedding`
middleware, which

* removes any `X-Frame-Options` header the application itself
  added, and
* sets `Content-Security-Policy: frame-ancestors *`.

`frame-ancestors` is configured with the `EMBED_FRAME_ANCESTORS`
environment variable (see `config/app.php`):

```dotenv
# Any site may embed the player (default).
EMBED_FRAME_ANCESTORS=*

# Or restrict it to specific sites:
# EMBED_FRAME_ANCESTORS="https://blog.example.com https://news.example.com"
```

> **Important:** a webserver that adds its own `X-Frame-Options`
> header *after* PHP has produced the response wins — the
> middleware cannot remove a header that does not exist yet. That
> is why the configurations below exist.

---

## 2. nginx

If nginx serves the app through PHP-FPM (the usual setup), add a
dedicated location for the embed route:

```nginx
server {
    listen 80;
    server_name paxianism.test;
    root /home/ibrahim/paxianism/htdocs/public;
    index index.php;

    # --- Embeddable player -------------------------------------
    # Third-party sites must be allowed to frame the player.
    location /embed/ {
        # Drop the headers that would block the frame.
        proxy_hide_header X-Frame-Options;
        proxy_hide_header Content-Security-Policy;

        # ...and replace them with a permissive one. Keep this list
        # in sync with EMBED_FRAME_ANCESTORS in your .env.
        add_header Content-Security-Policy "frame-ancestors *" always;

        try_files $uri $uri/ /index.php?$query_string;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        internal;
    }
}
```

If nginx proxies to another server (nginx → Apache, nginx →
`php artisan serve`), use `proxy_hide_header` in the `location`
that forwards the request instead of `add_header` alone.

Two common nginx mistakes:

* `add_header` inside a `location` block **replaces** the
  `add_header` directives of the enclosing `server` block, so copy
  any security headers (HSTS, `X-Content-Type-Options`, …) into the
  embed location as well.
* `add_header` is only applied to some status codes unless you add
  `always` — hence the `always` in the example.

Verify:

```bash
curl -sI https://paxianism.test/embed/demo/midnight-drive | grep -i -E "x-frame|content-security"
```

You want to see the `Content-Security-Policy: frame-ancestors …`
header and **no** `X-Frame-Options` header.

## 3. Apache

With `mod_headers` enabled:

```apache
<VirtualHost *:80>
    ServerName paxianism.test
    DocumentRoot /home/ibrahim/paxianism/htdocs/public

    <Directory /home/ibrahim/paxianism/htdocs/public>
        AllowOverride All
        Require all granted
    </Directory>

    # --- Embeddable player -------------------------------------
    <Location "/embed/">
        # Drop the headers that would block the frame.
        Header always unset X-Frame-Options
        Header always unset Content-Security-Policy

        # ...and replace them with a permissive one.
        Header always set Content-Security-Policy "frame-ancestors *"
    </Location>
</VirtualHost>
```

Or in `public/.htaccess`:

```apache
<IfModule mod_headers.c>
    # Only the embed route may be framed by other sites.
    <FilesMatch "\.php$">
        SetEnvIf Request_URI "^/embed/" EMBEDDABLE=1
    </FilesMatch>

    Header always unset X-Frame-Options
    Header always set Content-Security-Policy "frame-ancestors *"
    Header always set X-Frame-Options "SAMEORIGIN" env=!EMBEDDABLE
</IfModule>
```

## 4. Caddy

```caddy
paxianism.test {
    root * /home/ibrahim/paxianism/htdocs/public
    php_fastcgi unix//run/php/php8.3-fpm.sock

    # The embed route may be framed by other sites.
    @embed path /embed/*
    header @embed {
        -X-Frame-Options
        Content-Security-Policy "frame-ancestors *"
    }
}
```

## 5. Laravel Forge / Vapor / shared hosting

* **Forge (Nginx)** — edit the site’s nginx configuration (the
  `location /` block) as in §2 and `deploy` / `php artisan
  config:clear` afterwards. The `AllowEmbedding` middleware
  already covers the application level, so only the nginx headers
  need attention.
* **Vapor** — add the header in `public/.htaccess` (Laravel
  Vapor) or in the CloudFront/ALB response policy; Lambda does
  not add `X-Frame-Options` on its own.
* **Shared hosting (cPanel/Plesk)** — the `.htaccess` snippet in
  §3 is the way to go. Ask the host to make sure `mod_headers` is
  enabled.

---

## 6. Testing an embed locally

1. Start the app: `php artisan serve --host=127.0.0.1 --port=8000`.
2. Open a track and copy the embed snippet from the **Embed** tab.
3. Create `public/embed-test.html` (any static HTML file will do):

   ```html
   <!doctype html>
   <html>
       <body>
           <h1>Embedding test</h1>
           <iframe src="http://127.0.0.1:8000/embed/demo/midnight-drive"
                   width="100%" height="160"
                   style="border:0;border-radius:12px;overflow:hidden"
                   loading="lazy" allow="autoplay"
                   title="Midnight Drive"></iframe>
       </body>
   </html>
   ```

   Put the file in the **public** folder of the *other* project (or
   any other local server) — not in this app’s public folder, or
   you would only be framing yourself.
4. Open `http://127.0.0.1:8001/embed-test.html` in the browser.

If the frame is empty, open the browser console: a blocked frame
logs a refusal with the header that caused it (for example
“Refused to frame … because an ancestor violates the Content
Security Policy directive: frame-ancestors 'self'”).

## 7. Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| Blank frame, console says “Refused to frame … X-Frame-Options: SAMEORIGIN” | Your webserver adds the header after PHP | §2 / §3 / §4 — remove it for `/embed/` |
| Blank frame, console mentions `frame-ancestors 'self'` | A CSP header from your webserver | Replace it for `/embed/` (or set `EMBED_FRAME_ANCESTORS`) |
| Blank frame, no console error | The **embedding** site blocks frames | Their server’s problem — they must allow it |
| “Audio unavailable” inside the player | The audio file is missing on disk | `php artisan tracks:check-audio` |
| 404 inside the frame | The track is private | Only public tracks can be embedded (the owner still gets a preview) |
| Player shows but the sound does not start | The browser blocked autoplay | The player only starts on a click — that is intentional |

## 8. Files involved

| Path | Purpose |
| --- | --- |
| `routes/web.php` | The `/embed/{user:username}/{track:slug}` route (`tracks.embed`) |
| `app/Http/Controllers/EmbedController.php` | Renders the player |
| `resources/views/embed/track.blade.php` | The standalone player page |
| `app/Http/Middleware/AllowEmbedding.php` | Removes `X-Frame-Options`, sets `frame-ancestors` |
| `config/app.php` | `embed_frame_ancestors` (`EMBED_FRAME_ANCESTORS`) |
| `app/Livewire/Tracks/ShareModal.php` | Builds the embed snippet |
| `resources/views/livewire/tracks/share-modal.blade.php` | The “Embed” tab |
