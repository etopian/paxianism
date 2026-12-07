<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Foundation\Vite as BaseVite;
use Illuminate\Support\Facades\Log;

/**
 * A Vite instance that refuses to trust an orphaned hot file.
 *
 * Laravel decides between "hot" (dev server) and "built" (manifest)
 * asset URLs purely by checking whether `public/hot` exists. The file
 * is written by the dev server on start-up and removed on a graceful
 * shutdown -- but an abrupt kill (SIGKILL, a closed terminal, a
 * reboot, or a crash inside Vite Plus) leaves it behind.
 *
 * When that happens every page points its `<link>` and `<script>`
 * tags at a dev server that is not listening. The browser then fails
 * to load a single stylesheet or script and the whole app renders as
 * unstyled markup -- which is exactly how the landing page and the
 * login page went blank in the community sprint.
 *
 * This subclass probes the dev server before trusting the hot file.
 * When the server does not answer, the hot file is ignored and the
 * built manifest is used instead, so the app keeps working (with the
 * last build's assets) rather than going blank.
 *
 * The hot file is deliberately NOT deleted: the dev server may be
 * booting (it writes the file just before the port starts
 * accepting connections), and a transient network hiccup must not
 * silently drop the developer out of hot-reload mode. A stale file
 * costs one loopback connection per request, which is negligible.
 */
class Vite extends BaseVite
{
    /**
     * How long to wait for the dev server to accept a connection.
     *
     * The hot file always points at a loopback address in practice,
     * where a refused connection returns instantly. The timeout only
     * matters for a remote host that silently drops packets.
     */
    private const PROBE_TIMEOUT_SECONDS = 0.25;

    /**
     * Minimum age of the hot file (in seconds) before a failed probe
     * is worth reporting.
     *
     * The dev server writes the hot file moments before its port
     * starts accepting connections. Anything younger than this is
     * treated as "still booting" and is not reported.
     */
    private const REPORT_MIN_AGE_SECONDS = 5;

    /**
     * Minimum number of seconds between two "dev server unreachable"
     * reports, so a dead dev server cannot flood the log.
     */
    private const REPORT_THROTTLE_SECONDS = 60;

    /**
     * The cached probe result for the current request.
     *
     * `isRunningHot()` is called several times per rendered page (tags,
     * preloads, fonts), so the probe must run at most once per request.
     */
    private ?bool $devServerReachable = null;

    /**
     * Determine if the Vite development server is running.
     *
     * Unlike the parent implementation this does not merely check that
     * the hot file exists -- it also checks that the server the file
     * points at is actually accepting connections.
     */
    public function isRunningHot(): bool
    {
        if (! parent::isRunningHot()) {
            return false;
        }

        if ($this->devServerReachable === null) {
            $this->devServerReachable = $this->probeDevServer();
        }

        return $this->devServerReachable;
    }

    /**
     * Set the path to the "hot" file.
     *
     * Resets the cached probe result: the new file may point at a
     * different (possibly live) dev server.
     *
     * @param  string  $path
     * @return $this
     */
    public function useHotFile($path)
    {
        $this->devServerReachable = null;

        return parent::useHotFile($path);
    }

    /**
     * Check that the dev server named in the hot file is listening.
     */
    private function probeDevServer(): bool
    {
        $url = trim((string) @file_get_contents($this->hotFile()));

        if ($url === '') {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        if (! is_string($host) || $host === '') {
            return false;
        }

        if (! is_int($port)) {
            $port = str_starts_with($url, 'https://') ? 443 : 80;
        }

        $errorCode = 0;
        $errorMessage = '';

        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, self::PROBE_TIMEOUT_SECONDS);

        if ($socket === false) {
            $this->reportUnreachableDevServer($url, $errorMessage);

            return false;
        }

        fclose($socket);

        return true;
    }

    /**
     * Log that the dev server named in the hot file is unreachable.
     *
     * The report is throttled so a dead dev server cannot flood the
     * log with one warning per request.
     */
    private function reportUnreachableDevServer(string $url, string $error): void
    {
        $hotFile = $this->hotFile();

        $modifiedAt = @filemtime($hotFile);

        if ($modifiedAt === false || (time() - $modifiedAt) < self::REPORT_MIN_AGE_SECONDS) {
            // The dev server is probably still starting up.
            return;
        }

        if (! $this->shouldReport($hotFile, $modifiedAt)) {
            return;
        }

        Log::warning('The Vite dev server is not reachable, so the built assets are being served instead. Run `npm run build` to refresh them, or `npm run dev` to start the dev server.', [
            'hot_file' => $hotFile,
            'dev_server_url' => $url,
            'error' => $error,
        ]);
    }

    /**
     * Determine whether the unreachable-dev-server report is due.
     *
     * The last report is remembered in a small marker file so the
     * warning is emitted at most once per throttle window (and only
     * again once the hot file itself has changed).
     */
    private function shouldReport(string $hotFile, int $modifiedAt): bool
    {
        $marker = $this->reportMarkerPath();

        $previous = json_decode((string) @file_get_contents($marker), true);

        if (is_array($previous)) {
            $sameFile = ($previous['hot_file'] ?? null) === $hotFile;
            $sameRevision = ($previous['modified_at'] ?? null) === $modifiedAt;

            $reportedAt = is_int($previous['reported_at'] ?? null) ? $previous['reported_at'] : 0;

            if ($sameFile && $sameRevision && (time() - $reportedAt) < self::REPORT_THROTTLE_SECONDS) {
                return false;
            }
        }

        $encoded = json_encode([
            'hot_file' => $hotFile,
            'modified_at' => $modifiedAt,
            'reported_at' => time(),
        ]);

        if (is_string($encoded)) {
            @file_put_contents($marker, $encoded);
        }

        return true;
    }

    /**
     * The path of the file used to throttle the unreachable report.
     */
    private function reportMarkerPath(): string
    {
        $directory = storage_path('framework/cache');

        if (! is_dir($directory)) {
            @mkdir($directory, 0o755, true);
        }

        return $directory.'/vite-dev-server-unreachable.json';
    }
}
