<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Track;
use App\Models\User;
use App\Support\AudioToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The `audio_token` cookie (the nginx direct delivery).
 *
 * The cookie is what lets nginx's `secure_link` location serve
 * /audiofile/... without PHP. These tests pin the format the nginx
 * expression hashes against (a mismatch would 403 every stream in
 * production and only in production -- the tests must therefore
 * recompute the MAC the way nginx would), the minting rules (signed-in
 * accounts from the middleware, verified guests from the Turnstile
 * gate) and the "no secret, no feature" default.
 */
class AudioTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The feature is off by default (no secret). The tests that
        // need it turn it on for the case only, never globally.
        config()->set('media.secure_link.secret', 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcd');
    }

    public function test_disabled_without_a_secret(): void
    {
        config()->set('media.secure_link.secret', '');

        $this->assertFalse(AudioToken::enabled());
        $this->assertFalse(AudioToken::needsMint());

        AudioToken::mint();
        $this->assertFalse(Cookie::hasQueued((string) config('media.secure_link.cookie')));

        // And no direct URL is offered for a layout-conforming file.
        $user = User::factory()->create();
        $track = Track::factory()->create(['audio_path' => 'audio/'.str_repeat('a', 40).'/audio.mp3']);

        $this->assertNull($track->audioFileUrl());
    }

    public function test_the_direct_url_only_for_the_stream_key_layout(): void
    {
        $user = User::factory()->create();

        $layout = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/'.str_repeat('b', 40).'/audio.mp3',
        ]);
        $this->assertSame('/audiofile/audio/'.str_repeat('b', 40).'/audio.mp3', $layout->audioFileUrl());

        // A legacy row (random name in the flat directory) has no
        // deterministic nginx address -- the player falls back to PHP.
        $legacy = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/8f3c1234567890abcdef1234567890abcdef1234.mp3',
        ]);
        $this->assertNull($legacy->audioFileUrl());

        // A traversal attempt (or any path outside the strict
        // pattern) never becomes a direct URL.
        $this->assertNull(AudioToken::pathFor('audio/../../secrets/audio.mp3'));
        $this->assertNull(AudioToken::pathFor('covers/whatever.mp3'));
    }

    public function test_the_mac_matches_the_nginx_secure_link_expression(): void
    {
        // nginx computes md5( expires . '/audiofile/' . ' ' . secret )
        // and compares it with the base64url MAC in the cookie. This
        // is the byte-for-byte contract; a change on either side that
        // breaks it fails HERE, not in production.
        $expires = 1900000000;
        $secret = (string) config('media.secure_link.secret');

        $expected = rtrim(strtr(base64_encode(md5($expires.'/audiofile/ '.$secret, true)), '+/', '-_'), '=');

        $this->assertSame($expected, AudioToken::mac((string) $expires, '/audiofile/', $secret));
    }

    public function test_the_middleware_mints_a_cookie_for_a_signed_in_account(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/');

        $cookie = collect($response->headers->getCookies())->first(fn (\Symfony\Component\HttpFoundation\Cookie $c) => $c->getName() === (string) config('media.secure_link.cookie'));

        $this->assertNotNull($cookie, 'A signed-in account must receive the audio_token cookie.');
        // "<mac>,<expires>" -- the comma split nginx reads.
        $this->assertStringContainsString(',', $cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_the_middleware_mints_nothing_for_a_guest(): void
    {
        // A guest must EARN playback through the Turnstile gate --
        // the middleware never hands out the direct-delivery cookie.
        $response = $this->get('/');

        $cookie = collect($response->headers->getCookies())->first(fn (\Symfony\Component\HttpFoundation\Cookie $c) => $c->getName() === (string) config('media.secure_link.cookie'));

        $this->assertNull($cookie);
    }

    public function test_a_fresh_cookie_is_not_refreshed(): void
    {
        $user = User::factory()->create();

        // A cookie minted a minute ago (expires far outside the
        // refresh window) stays -- a navigation must not churn it.
        $expires = time() + 60 * (int) config('media.secure_link.ttl_minutes');
        $mac = AudioToken::mac((string) $expires, '/audiofile/', (string) config('media.secure_link.secret'));

        $response = $this->actingAs($user)
            ->withUnencryptedCookie((string) config('media.secure_link.cookie'), $mac.','.$expires)
            ->get('/');

        $cookie = collect($response->headers->getCookies())->first(fn (\Symfony\Component\HttpFoundation\Cookie $c) => $c->getName() === (string) config('media.secure_link.cookie'));

        $this->assertNull($cookie, 'A fresh audio_token must not be re-minted on every request.');
    }

    public function test_a_cookie_close_to_expiry_is_refreshed(): void
    {
        $user = User::factory()->create();

        // Expires within the refresh window: the response carries a
        // NEW cookie, so a listener never hits the expiry mid-session.
        $expires = time() + 60 * ((int) config('media.secure_link.refresh_within_minutes') - 1);
        $mac = AudioToken::mac((string) $expires, '/audiofile/', (string) config('media.secure_link.secret'));

        $response = $this->actingAs($user)
            ->withUnencryptedCookie((string) config('media.secure_link.cookie'), $mac.','.$expires)
            ->get('/');

        $cookie = collect($response->headers->getCookies())->first(fn (\Symfony\Component\HttpFoundation\Cookie $c) => $c->getName() === (string) config('media.secure_link.cookie'));

        $this->assertNotNull($cookie, 'An audio_token inside the refresh window must be renewed.');
    }

    public function test_the_turnstile_gate_mints_the_cookie_for_a_verified_guest(): void
    {
        // The one path a guest gets the cookie: the human check
        // passes. Config like the deployment would have it.
        config()->set('services.turnstile.enabled', true);
        config()->set('services.turnstile.site_key', 'site-key');
        config()->set('services.turnstile.secret_key', 'secret-key');

        Http::fake([
            '*' => Http::response(['success' => true]),
        ]);

        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'is_public' => true,
            'mime_type' => 'audio/mpeg',
        ]);

        Cookie::forget((string) config('media.secure_link.cookie'));

        \Livewire::test(GlobalPlayer::class)
            ->call('verifyHuman', 'good-token');

        $this->assertTrue(
            Cookie::hasQueued((string) config('media.secure_link.cookie')),
            'A Turnstile-verified guest must receive the audio_token cookie.',
        );
    }
}
