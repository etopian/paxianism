<?php

namespace Tests\Feature\Layout;

use Illuminate\Foundation\Vite as BaseVite;
use Tests\TestCase;

/**
 * Regression tests for the "blank page" incident.
 *
 * Laravel decides between dev-server assets and built assets purely
 * by checking that `public/hot` exists. The file is written by the
 * dev server on start-up and removed on a graceful shutdown -- but an
 * abruptly killed dev server leaves it behind. Every page then points
 * its stylesheet and script tags at a port nobody is listening on, the
 * browser loads no CSS and no JS, and the app renders as unstyled
 * markup. The landing page and the login page both went blank this
 * way in the community sprint.
 *
 * `App\Support\Vite` probes the dev server before trusting the hot
 * file and falls back to the built manifest when it does not answer.
 */
class StaleViteHotFileTest extends TestCase
{
    private string $hotFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hotFile = storage_path('framework/testing/vite-hot-'.uniqid().'.txt');

        $directory = dirname($this->hotFile);

        if (! is_dir($directory)) {
            mkdir($directory, 0o755, true);
        }
    }

    protected function tearDown(): void
    {
        if (is_file($this->hotFile)) {
            unlink($this->hotFile);
        }

        parent::tearDown();
    }

    public function test_a_stale_hot_file_does_not_blank_the_landing_page(): void
    {
        $this->writeHotFile('http://127.0.0.1:'.(string) $this->closedPort());

        $response = $this->get('/');

        $response->assertOk();

        // The dev server URL must not reach the browser -- the server
        // behind it is not listening.
        $response->assertDontSee('127.0.0.1:'.$this->portFromHotFile(), false);

        // The built assets must be used instead.
        $response->assertSee('build/assets/', false);
    }

    public function test_a_stale_hot_file_does_not_blank_the_login_page(): void
    {
        $this->writeHotFile('http://127.0.0.1:'.(string) $this->closedPort());

        $response = $this->get('/login');

        $response->assertOk();

        $response->assertDontSee('127.0.0.1:'.$this->portFromHotFile(), false);
        $response->assertSee('build/assets/', false);
    }

    public function test_a_live_dev_server_is_still_used(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

        $this->assertNotFalse($server, "Could not open a test socket: {$errstr}");

        try {
            $address = (string) stream_socket_get_name($server, false);
            $port = (int) substr($address, strrpos($address, ':') + 1);

            $this->writeHotFile('http://127.0.0.1:'.$port);

            $response = $this->get('/');

            $response->assertOk();
            $response->assertSee('http://127.0.0.1:'.$port.'/resources/css/app.css', false);
        } finally {
            fclose($server);
        }
    }

    public function test_without_a_hot_file_the_built_assets_are_used(): void
    {
        app(BaseVite::class)->useHotFile($this->hotFile);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('build/assets/', false);
    }

    /**
     * Point the Vite instance at the test hot file.
     */
    private function writeHotFile(string $url): void
    {
        file_put_contents($this->hotFile, $url);

        app(BaseVite::class)->useHotFile($this->hotFile);
    }

    /**
     * A port that is guaranteed to have nothing listening on it.
     *
     * The socket is bound to get a free port from the OS and then
     * closed again, so nothing is listening on it afterwards.
     */
    private function closedPort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);

        $this->assertNotFalse($server, "Could not open a test socket: {$errstr}");

        $address = (string) stream_socket_get_name($server, false);

        fclose($server);

        return (int) substr($address, strrpos($address, ':') + 1);
    }

    /**
     * The port currently written to the hot file.
     */
    private function portFromHotFile(): string
    {
        $url = trim((string) file_get_contents($this->hotFile));

        return (string) (parse_url($url, PHP_URL_PORT) ?: 80);
    }
}
