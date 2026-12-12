<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Track;
use App\Models\User;
use App\Support\AudioToken;
use App\Support\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Renderless;
use Livewire\Livewire;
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
        $this->actingAs($user);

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

    /**
     * THE PRODUCTION 403 GUARD. A guest without the Turnstile flag
     * never receives the audio_token cookie (the middleware skips
     * guests; with Turnstile disabled verifyHuman() is never called
     * either), so a direct URL in their payload would 403 at nginx on
     * every play before the player's fallback retried through PHP.
     * The payload must withhold the URL instead -- the PHP stream
     * route answers the guest as it always did.
     */
    public function test_a_guest_without_the_turnstile_flag_gets_no_direct_url(): void
    {
        // Turnstile is OFF (the default): a guest can never earn the
        // cookie, so the direct URL must not be offered at all.
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/'.str_repeat('c', 40).'/audio.mp3',
        ]);

        $this->assertFalse(AudioToken::availableToVisitor());
        $this->assertNull($track->audioFileUrl());
    }

    public function test_a_turnstile_verified_guest_gets_the_direct_url(): void
    {
        $user = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/'.str_repeat('d', 40).'/audio.mp3',
        ]);

        // The same mark verifyHuman() makes when siteverify passes:
        // from this moment the guest holds (or receives on this very
        // response) the cookie, and the direct URL is safe to hand out.
        Turnstile::markSessionPassed();

        $this->assertTrue(AudioToken::availableToVisitor());
        $this->assertSame(
            '/audiofile/audio/'.str_repeat('d', 40).'/audio.mp3',
            $track->audioFileUrl(),
        );
    }

    /**
     * THE STALE-PAYLOAD GUARD. A guest's payloads are rendered
     * BEFORE they pass the human check, so every `audio_file_url` on
     * the page is null at that moment. Passing the gate mints the
     * cookie, but the DOM does not re-render -- without an upgrade
     * path the guest would keep streaming through the PHP route for
     * the rest of the page's life. `GlobalPlayer::audioFileUrl()` is
     * that path: the player asks for the CURRENT track's direct URL
     * once, and switches to `/audiofile/...` without a reload.
     */
    public function test_the_player_hands_a_verified_guest_the_direct_url_without_a_reload(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
            'audio_path' => 'audio/'.str_repeat('f', 40).'/audio.mp3',
        ]);

        $player = Livewire::test(GlobalPlayer::class)->instance();

        // Before the gate: nothing (a 403-ing URL in the payload
        // would only cost a round trip).
        $this->assertNull($player->audioFileUrl($track->id));

        // The moment the human check passes.
        Turnstile::markSessionPassed();

        $this->assertSame(
            '/audiofile/audio/'.str_repeat('f', 40).'/audio.mp3',
            $player->audioFileUrl($track->id),
        );
    }

    /**
     * THE BATCH BEHIND THE PREFETCH. After the gate the player asks
     * for the WHOLE page's direct URLs once (`audioFileUrls`) instead
     * of per click. Same visibility rule as the single lookup, same
     * eligibility rules -- and a track without a direct URL is left
     * OUT of the map entirely: an absent key is "no information",
     * while a cached null would pin the absence on a track that may
     * become eligible a moment later.
     */
    public function test_the_batch_lookup_answers_the_whole_page_in_one_call(): void
    {
        $owner = User::factory()->create();
        $persona = PersonaTest::personaOf($owner);

        $first = Track::factory()->for($persona)->create([
            'is_public' => true,
            'audio_path' => 'audio/'.str_repeat('a', 40).'/audio.mp3',
        ]);
        $second = Track::factory()->for($persona)->create([
            'is_public' => true,
            'audio_path' => 'audio/'.str_repeat('b', 40).'/audio.mp3',
        ]);
        $private = Track::factory()->for($persona)->create([
            'is_public' => false,
            'audio_path' => 'audio/'.str_repeat('c', 40).'/audio.mp3',
        ]);
        $foreign = Track::factory()->for(PersonaTest::personaOf(User::factory()->create()))->create([
            'is_public' => false,
            'audio_path' => 'audio/'.str_repeat('d', 40).'/audio.mp3',
        ]);

        $player = Livewire::test(GlobalPlayer::class)->instance();

        // Before the gate: NOTHING -- a 403-ing URL in the map would
        // only cost a failed fetch per track.
        $this->assertSame([], $player->audioFileUrls([$first->id, $second->id]));

        Turnstile::markSessionPassed();

        // Untrusted input: garbage ids, duplicates and a zero are
        // ignored; invisible tracks are left out of the map.
        $map = $player->audioFileUrls([
            $first->id,
            (string) $first->id,
            $second->id,
            $private->id,
            $foreign->id,
            'not-an-id',
            0,
        ]);

        $this->assertSame(
            '/audiofile/audio/'.str_repeat('a', 40).'/audio.mp3',
            $map[(string) $first->id],
        );
        $this->assertSame(
            '/audiofile/audio/'.str_repeat('b', 40).'/audio.mp3',
            $map[(string) $second->id],
        );
        $this->assertArrayNotHasKey((string) $private->id, $map, 'a guest cannot hear a private track, even its owner\'s.');
        $this->assertArrayNotHasKey((string) $foreign->id, $map, 'a stranger\'s private track must not leak its storage path.');
    }

    public function test_the_batch_lookup_serves_a_manager_their_own_private_track(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => false,
            'audio_path' => 'audio/'.str_repeat('e', 40).'/audio.mp3',
        ]);

        Turnstile::markSessionPassed();

        $this->actingAs($owner);

        $player = Livewire::test(GlobalPlayer::class)->instance();

        $map = $player->audioFileUrls([$track->id]);

        $this->assertSame(
            '/audiofile/audio/'.str_repeat('e', 40).'/audio.mp3',
            $map[(string) $track->id],
            'the batch applies the SAME visibility rule as the single lookup',
        );
    }

    public function test_the_batch_lookup_is_renderless(): void
    {
        $attributes = (new \ReflectionMethod(GlobalPlayer::class, 'audioFileUrls'))
            ->getAttributes(Renderless::class);

        $this->assertNotEmpty(
            $attributes,
            'a URL lookup must not re-render the player component mid-playback',
        );
    }

    public function test_the_player_withholds_the_direct_url_from_a_track_the_caller_cannot_see(): void
    {
        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => false,
            'audio_path' => 'audio/'.str_repeat('9', 40).'/audio.mp3',
        ]);

        Turnstile::markSessionPassed();

        $player = Livewire::test(GlobalPlayer::class)->instance();

        $this->assertNull(
            $player->audioFileUrl($track->id),
            'A private track of a stranger must not leak its storage path.',
        );
    }

    public function test_the_player_offers_no_direct_url_without_the_secret(): void
    {
        config()->set('media.secure_link.secret', '');

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
            'audio_path' => 'audio/'.str_repeat('8', 40).'/audio.mp3',
        ]);

        Turnstile::markSessionPassed();

        $player = Livewire::test(GlobalPlayer::class)->instance();

        $this->assertNull($player->audioFileUrl($track->id));
    }

    public function test_a_non_hex_secret_disables_the_feature(): void
    {
        // A secret outside the substitution alphabet would be mangled
        // by the entrypoint's sed (which treats `/` and `&` as
        // special): the MACs PHP computed and the expression nginx
        // hashes would disagree, and every stream would 403. The
        // feature must fall back to the PHP route instead.
        config()->set('media.secure_link.secret', 'my/secret&with sed specials');

        $this->assertFalse(AudioToken::enabled());

        $user = User::factory()->create();
        $this->actingAs($user);
        $track = Track::factory()->for(PersonaTest::personaOf($user))->create([
            'audio_path' => 'audio/'.str_repeat('e', 40).'/audio.mp3',
        ]);

        $this->assertNull($track->audioFileUrl());
    }

    /**
     * THE PRODUCTION 403 ROOT CAUSE. Symfony's Cookie::asString()
     * runs a NON-raw value through rawurlencode(): the comma that
     * separates the MAC from the expiry became %2C on the wire, the
     * browser stored and sent the encoded form, nginx's secure_link
     * found no comma to split on and every real-browser stream 403'd
     * -- while every hand-built curl (a literal comma in the header)
     * validated fine, which is exactly how this hid from the live
     * proof. The mint goes out RAW; this test pins the WIRE format
     * (the Set-Cookie header string, not the queued cookie object).
     */
    public function test_the_minted_cookie_keeps_a_literal_comma_on_the_wire(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/');

        $headers = implode("\n", (array) $response->headers->all('set-cookie'));

        $this->assertStringContainsString('audio_token=', $headers);
        $this->assertStringNotContainsString('%2C', $headers);
        $this->assertMatchesRegularExpression(
            '/audio_token=[A-Za-z0-9_-]+,[0-9]{10}/',
            $headers,
        );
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
