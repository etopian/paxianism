# Complete Guide: Speeding Up Private MP3 Streaming with PHP + Nginx

**Target Audience:** AI Agent or developer implementing private audio streaming for an existing PHP application.

**Objective:** Offload file delivery from PHP to Nginx using `X-Accel-Redirect`, while ensuring HTTP Range requests work correctly for seeking/scrubbing in browsers, and avoiding common pitfalls (gzip breaking Range, MIME misconfiguration, path mismatches).

**Prerequisites:** Nginx installed with default modules (no custom compilation needed for basic Range support), PHP-FPM running, private MP3 files stored outside the web root.

---

## Phase 1: Architecture Decision

**Do NOT use PHP `readfile()` or `fpassthru()` for MP3 streaming.** This ties up PHP-FPM workers for the entire playback duration and prevents efficient Range request handling. Instead, use Nginx's built-in `X-Accel-Redirect` mechanism: PHP validates authorization, sends a special header, and exits immediately. Nginx then serves the file directly from disk with full Range support .

**Expected outcome:** PHP worker is freed within milliseconds; Nginx handles the byte-range delivery at kernel level with zero-copy (`sendfile`).

---

## Phase 2: File System Layout

Place private MP3 files in a directory **outside the public web root**. Example:

```text
/var/www/app/private-mp3/     ← actual files (NOT web-accessible)
/var/www/app/public/          ← web root
```

The web server user (`www-data` or `nginx`) must have read access to the private directory. Verify with:

```bash
sudo -u www-data ls -la /var/www/app/private-mp3/
```

---

## Phase 3: Nginx Configuration

### 3.1 Global Performance Directives (in `http` block)

Add or verify these in `/etc/nginx/nginx.conf` under the `http {}` block :

```nginx
sendfile on;
tcp_nopush on;
tcp_nodelay on;

open_file_cache max=10000 inactive=30s;
open_file_cache_valid 60s;
open_file_cache_min_uses 2;
open_file_cache_errors on;
```

| Directive | Purpose |
|-----------|---------|
| `sendfile on` | Kernel copies file directly to socket, bypassing userspace |
| `tcp_nopush on` | Sends headers in same packet as initial file bytes |
| `open_file_cache` | Caches file descriptors and `stat()` results, avoiding repeated disk lookups |

### 3.2 Internal Location Block (in `server` block)

```nginx
location /protected-audio/ {
    internal;
    alias /var/www/app/private-mp3/;

    # CRITICAL: Explicitly signal Range support to browsers
    add_header Accept-Ranges bytes;
}
```

**Why `internal`?** Prevents direct browser access to `/protected-audio/filename.mp3`. Only requests originating from Nginx's internal redirect (triggered by `X-Accel-Redirect`) will be served .

**Why `alias` not `root`?** `alias` maps the location path to the filesystem path directly. If the physical path is `/var/www/app/private-mp3/` and the location is `/protected-audio/`, the file `/protected-audio/song.mp3` resolves to `/var/www/app/private-mp3/song.mp3` .

### 3.3 Gzip Exclusion (Critical)

**MP3 files must NOT be gzip-compressed.** On-the-fly gzip breaks HTTP Range request semantics, causing seeking to fail or return corrupted segments .

Verify your `gzip_types` directive does **not** include `audio/mpeg`:

```nginx
# WRONG — breaks Range:
# gzip_types text/plain audio/mpeg;

# CORRECT — audio/mpeg excluded:
gzip_types text/plain text/css application/json application/javascript;
```

If gzip is enabled globally with `gzip on`, the `gzip_types` whitelist approach ensures MP3 bypasses compression.

---

## Phase 4: PHP Implementation

### 4.1 Authorization + Handoff Script

```php
<?php
// Example: auth-check.php (or integrate into your existing download controller)

// 1. YOUR AUTHENTICATION LOGIC
// Replace with your actual session/permission check
session_start();
if (!isset($_SESSION['user_id']) || !user_can_access_audio($_SESSION['user_id'], $_GET['file'])) {
    http_response_code(403);
    exit('Access denied');
}

// 2. Sanitize filename — prevent path traversal
$filename = basename($_GET['file']); // strips ../ and directory components
$internal_path = '/protected-audio/' . $filename;

// 3. Verify file exists (optional but recommended)
$real_path = '/var/www/app/private-mp3/' . $filename;
if (!file_exists($real_path) || !is_readable($real_path)) {
    http_response_code(404);
    exit('File not found');
}

// 4. Send headers — Nginx takes over after this
header('Content-Type: audio/mpeg');
header('X-Accel-Redirect: ' . $internal_path);
// Do NOT set Content-Length — Nginx handles it from the file
// Do NOT use readfile() or echo — the script must exit

exit;
```

### 4.2 What Nginx Does Automatically After Handoff

When Nginx receives `X-Accel-Redirect`, it:
- Discards any PHP output body
- Looks up the file at the resolved internal path
- Sets `Content-Length` from the file size
- Handles `Range` request headers and returns `206 Partial Content` with `Content-Range` when the browser seeks
- Applies `sendfile` for kernel-level transfer 

---

## Phase 5: Browser Compatibility Considerations

Chromium-based browsers (Chrome, Edge, Brave) perform a `HEAD` request first to verify Range support before enabling the progress bar for seeking . If `Accept-Ranges: bytes` is missing, the progress bar becomes non-functional.

**Firefox** has stricter media handling. If seeking fails only in Firefox:
1. Verify the MP3 encoding is CBR (Constant Bitrate), not VBR with unusual parameters .
2. Check Nginx access logs for Range request status codes. A `206` indicates success; `200` means Range was ignored .

---

## Phase 6: Verification Protocol

Execute these checks in order. If any fails, do not proceed.

### 6.1 Nginx Config Syntax

```bash
nginx -t
```

Expected: `syntax is ok` and `test is successful`. If failed, fix syntax before reloading.

### 6.2 Reload Nginx

```bash
systemctl reload nginx   # or: nginx -s reload
```

### 6.3 Direct Access Blocked

```bash
curl -I https://yoursite.com/protected-audio/test.mp3
```

**Expected:** `404 Not Found` (because `internal` blocks direct access). If you get `200 OK` or `403`, the `internal` directive is missing or the location block does not match .

### 6.4 Range Request Support

```bash
curl -I -H "Range: bytes=0-1023" https://yoursite.com/protected-audio/test.mp3
```

**Expected:**
```text
HTTP/1.1 206 Partial Content
Accept-Ranges: bytes
Content-Range: bytes 0-1023/XXXXXXXX
Content-Length: 1024
```

If you receive `200 OK` instead of `206`, Range support is broken. Check: (a) `add_header Accept-Ranges bytes` is present, (b) gzip is not applied to `audio/mpeg`.

### 6.5 End-to-End Playback Test

1. Open the authenticated playback URL in Chrome.
2. Open DevTools → Network tab → filter by "Media".
3. Drag the audio progress bar to the middle.
4. Confirm a new request appears with status `206` and a `Range` header in the request .

---

## Phase 7: Troubleshooting Matrix

| Symptom | Likely Cause | Fix |
|---------|--------------|-----|
| Progress bar grayed out / cannot seek | `Accept-Ranges` header missing | Add `add_header Accept-Ranges bytes;` to location  |
| Seeking returns 200 instead of 206 | Gzip applied to MP3 | Remove `audio/mpeg` from `gzip_types`  |
| Direct URL returns 200 | `internal` directive missing | Add `internal;` to location block  |
| 404 on `X-Accel-Redirect` | Path mismatch between PHP header and Nginx `alias` | Verify header path matches `location` prefix exactly  |
| PHP worker still occupied | Script still calls `readfile()` or echoes | Remove all output after `header()`; ensure `exit` is called |
| Firefox-only seeking fails | VBR MP3 encoding issue | Re-encode to CBR with `ffmpeg -i input.mp3 -codec:a libmp3lame -b:a 128k output.mp3`  |

---

## Phase 8: Optional Performance Tuning

### 8.1 Bandwidth Throttling (for many concurrent streams)

If bandwidth contention is a concern, allow the first 2 MB to download at full speed (fills the player buffer), then throttle:

```nginx
location /protected-audio/ {
    internal;
    alias /var/www/app/private-mp3/;
    add_header Accept-Ranges bytes;

    limit_rate_after 2m;
    limit_rate 192k;   # roughly 192 kbps, matching typical MP3 bitrate
}
```

This prevents a single listener from saturating the uplink while still enabling instant playback start.

### 8.2 Cache Headers (for repeat listeners)

If the same authenticated user frequently replays files, add:

```nginx
add_header Cache-Control "private, max-age=3600";
```

`private` allows browser caching but prevents shared-proxy caching (since access is user-specific).

---

## Summary Checklist

- [ ] Private MP3 files stored outside web root
- [ ] Nginx `internal` location with `alias` to private directory
- [ ] `add_header Accept-Ranges bytes` in location
- [ ] `audio/mpeg` excluded from `gzip_types`
- [ ] PHP sends `X-Accel-Redirect` header and exits without output
- [ ] `sendfile on` and `open_file_cache` configured globally
- [ ] Verification: direct access returns 404; Range request returns 206
- [ ] Browser test: progress bar functional in Chrome and Firefox
