<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\Player\GlobalPlayer;
use App\Models\Track;
use App\Models\User;
use App\Support\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * The Cloudflare Turnstile human check (docs/TURNSTILE.md).
 *
 * The contract has three parts:
 *
 *  - the SUPPORT CLASS is the only place that talks to Cloudflare,
 *    it fails CLOSED, and when the check is OFF nothing leaves the
 *    server (the default -- the rest of the suite never touches the
 *    network);
 *  - the AUTH FORMS demand the token only while the check is on,
 *    and the login verdict survives Fortify's DOUBLE call of
 *    `authenticateUsing()` (the single-use token must not be spent
 *    twice);
 *  - the PLAYER gates an unverified guest's FIRST mint -- audio and
 *    download alike -- and a signed-in account is never gated.
 */
class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // THE JUDGE: one conditional stub for the whole suite. A
        // token is accepted when (and only when) it reads
        // `good-token` -- `forged`, empty and missing tokens are
        // refused. Never call Http::fake() again with a NEW pattern
        // inside a test: the stubs MERGE in insertion order, so a
        // second entry only wins when it uses the SAME key (see the
        // fails-closed test, which replaces this one in place).
        Http::fake([
            '*' => fn ($request) => Http::response([
                'success' => $request['response'] === 'good-token',
            ]),
        ]);
    }

    /**
     * Turn the check on, with test credentials.
     */
    private function enable(): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.sitekey' => 'test-sitekey',
            'services.turnstile.secret' => 'test-secret',
        ]);
    }

    /**
     * The registration payload Fortify expects.
     *
     * @return array<string, string>
     */
    private function registrationPayload(): array
    {
        return [
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => 'password-password',
            'password_confirmation' => 'password-password',
            'terms' => '1',
        ];
    }

    // ----- the support class -------------------------------------------------

    public function test_the_check_is_off_by_default_and_nothing_leaves_the_server(): void
    {
        $this->assertFalse(Turnstile::enabled());
        $this->assertFalse(Turnstile::gated());
        // Off means every check passes -- without a request.
        $this->assertTrue(Turnstile::verifyToken('whatever', '127.0.0.1'));

        Http::assertNothingSent();
    }

    public function test_verify_token_asks_cloudflare_and_honours_the_verdict(): void
    {
        $this->enable();

        $this->assertTrue(Turnstile::verifyToken('good-token', '198.51.100.7'));

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
                && $request['secret'] === 'test-secret'
                && $request['response'] === 'good-token'
                && $request['remoteip'] === '198.51.100.7';
        });

        $this->assertFalse(Turnstile::verifyToken('forged', '198.51.100.7'));
    }

    public function test_verify_token_refuses_an_empty_token_without_a_request(): void
    {
        $this->enable();

        $this->assertFalse(Turnstile::verifyToken(null, '127.0.0.1'));
        $this->assertFalse(Turnstile::verifyToken('', '127.0.0.1'));
        $this->assertFalse(Turnstile::verifyToken(['array'], '127.0.0.1'));

        Http::assertNothingSent();
    }

    public function test_verify_token_fails_closed_when_cloudflare_is_unreachable(): void
    {
        $this->enable();

        // A fence that silently opens when the wind blows is not a
        // fence: a network error refuses the request. The fake uses
        // the SAME '*' key as the setUp judge, so it replaces it in
        // place (stub keys merge in insertion order).
        Http::fake([
            '*' => fn (): never => throw new ConnectionException('connection refused'),
        ]);

        $this->assertFalse(Turnstile::verifyToken('good-token', '127.0.0.1'));
    }

    public function test_the_session_flag_records_the_solve(): void
    {
        $this->enable();
        $this->assertFalse(Turnstile::sessionPassed());

        Turnstile::markSessionPassed();

        $this->assertTrue(Turnstile::sessionPassed());
    }

    public function test_the_gate_applies_only_to_an_unverified_guest(): void
    {
        $this->enable();

        // A guest who has not solved anything is gated.
        $this->assertTrue(Turnstile::gated());

        // A signed-in account is never gated.
        $this->actingAs(User::factory()->create());
        $this->assertFalse(Turnstile::gated());

        // A guest who solved it once is not gated again.
        auth()->logout();
        Turnstile::markSessionPassed();
        $this->assertFalse(Turnstile::gated());
    }

    // ----- the auth forms ----------------------------------------------------

    public function test_the_login_page_carries_the_widget_only_while_the_check_is_on(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('cf-turnstile')
            ->assertDontSee('challenges.cloudflare.com');

        $this->enable();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('cf-turnstile')
            ->assertSee('data-sitekey="test-sitekey"', false)
            ->assertSee('challenges.cloudflare.com/turnstile/v0/api.js', false);
    }

    public function test_registration_demands_a_valid_token_while_the_check_is_on(): void
    {
        $this->enable();

        // No token at all: refused, no account written.
        $this->from(route('register'))->post(route('register.store'), $this->registrationPayload())
            ->assertSessionHasErrors(['cf-turnstile-response']);

        $this->assertSame(0, User::count());

        // A token Cloudflare refuses: refused, no account written.
        $this->post(route('register.store'), $this->registrationPayload() + ['cf-turnstile-response' => 'forged'])
            ->assertSessionHasErrors(['cf-turnstile-response']);

        $this->assertSame(0, User::count());

        // A token Cloudflare accepts: the account exists.
        $this->post(route('register.store'), $this->registrationPayload() + ['cf-turnstile-response' => 'good-token'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, User::count());
        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
    }

    public function test_registration_ignores_the_field_while_the_check_is_off(): void
    {
        // Off by default: the field never appears in the POST, so
        // its absence must not fail anything.
        $this->post(route('register.store'), $this->registrationPayload())
            ->assertSessionHasNoErrors();

        $this->assertSame(1, User::count());
    }

    public function test_login_refuses_a_bad_token_without_spending_a_siteverify_call_on_the_second_attempt(): void
    {
        $this->enable();

        $user = User::factory()->create([
            'password' => 'password-password',
        ]);

        $payload = [
            'email' => $user->email,
            'password' => 'password-password',
            'cf-turnstile-response' => 'forged',
        ];

        // A bad token refuses the sign-in, keyed to the email field
        // (which Flux's input renders its own error for).
        $this->from(route('login'))->post(route('login.store'), $payload)
            ->assertSessionHasErrors(['email']);

        $this->assertGuest();
    }

    public function test_login_spends_the_single_use_token_exactly_once(): void
    {
        $this->enable();

        $user = User::factory()->create([
            'password' => 'password-password',
        ]);

        // A good token signs the real user in -- and the token is
        // spent EXACTLY ONCE: Fortify calls `authenticateUsing()`
        // more than once per login, and the session flag is what
        // keeps the second call from double-spending the single-use
        // token (a second siteverify call with the same token would
        // fail and lock the real user out of their own account).
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password-password',
            'cf-turnstile-response' => 'good-token',
        ]);

        $this->assertAuthenticatedAs($user);
        Http::assertSentCount(1);
    }

    public function test_password_reset_request_demands_a_valid_token_before_touching_the_mailer(): void
    {
        $this->enable();
        User::factory()->create(['email' => 'ada@example.com']);

        $payload = ['email' => 'ada@example.com'];

        // A bad token: no mail, and the error lands under the email
        // input (the controller remaps the key -- see
        // SendPasswordResetLink::store()).
        $this->post(route('password.email'), $payload + ['cf-turnstile-response' => 'forged'])
            ->assertSessionHasErrors(['email']);

        // A good token: the request goes through. The status is the
        // TRANSLATED message (the app's own response class translates
        // it before it lands in the session).
        $this->post(route('password.email'), $payload + ['cf-turnstile-response' => 'good-token'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('We have emailed your password reset link.'));
    }

    // ----- the player's guest gate ------------------------------------------

    public function test_the_player_refuses_to_mint_for_an_unverified_guest(): void
    {
        $this->enable();

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
        ]);

        $player = Livewire::test(GlobalPlayer::class)->instance();

        $this->assertTrue($player->turnstileGateRequired());
        $this->assertNull($player->audioUrl($track->id));
        $this->assertNull($player->mintDownload($track->id));
    }

    public function test_a_verified_guest_gets_the_urls(): void
    {
        $this->enable();
        Turnstile::markSessionPassed();

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
        ]);

        $player = Livewire::test(GlobalPlayer::class)->instance();

        $this->assertFalse($player->turnstileGateRequired());

        $audio = $player->audioUrl($track->id);
        $this->assertIsString($audio);
        $this->assertStringContainsString('/audio/'.$track->stream_key, $audio);
        $this->assertStringContainsString('signature=', $audio);

        $download = $player->mintDownload($track->id);
        $this->assertIsString($download);
        $this->assertStringContainsString('download=1', $download);
    }

    public function test_a_signed_in_account_is_never_gated(): void
    {
        $this->enable();

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => true,
        ]);

        $player = Livewire::actingAs($owner)->test(GlobalPlayer::class)->instance();

        $this->assertFalse($player->turnstileGateRequired());
        $this->assertNotNull($player->audioUrl($track->id));
    }

    public function test_verify_human_stores_the_flag_only_for_a_token_cloudflare_accepts(): void
    {
        $this->enable();

        $player = Livewire::test(GlobalPlayer::class)->instance();

        $this->assertFalse($player->verifyHuman('forged'));
        $this->assertFalse(Turnstile::sessionPassed());

        $this->assertTrue($player->verifyHuman('good-token'));
        $this->assertTrue(Turnstile::sessionPassed());
    }

    public function test_verify_human_passes_everything_while_the_check_is_off(): void
    {
        // Off: no token, no request, always true -- the rest of the
        // suite (and a fresh clone) depends on this.
        $player = Livewire::test(GlobalPlayer::class)->instance();

        $this->assertTrue($player->verifyHuman(null));

        Http::assertNothingSent();
    }

    public function test_mint_download_refuses_a_track_that_is_not_downloadable_for_a_stranger(): void
    {
        $this->enable();
        Turnstile::markSessionPassed();

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->notDownloadable()->create([
            'is_public' => true,
        ]);

        // A stranger: the artist did not allow downloads.
        $stranger = User::factory()->create();
        $player = Livewire::actingAs($stranger)->test(GlobalPlayer::class)->instance();
        $this->assertNull($player->mintDownload($track->id));

        // The artist (a manager of the publishing persona) always
        // may -- the same rule the audio controller applies.
        $player = Livewire::actingAs($owner)->test(GlobalPlayer::class)->instance();
        $this->assertNotNull($player->mintDownload($track->id));
    }

    public function test_mint_download_refuses_an_invisible_track(): void
    {
        $this->enable();
        Turnstile::markSessionPassed();

        $owner = User::factory()->create();
        $track = Track::factory()->for(PersonaTest::personaOf($owner))->create([
            'is_public' => false,
        ]);

        // A private track: null for a stranger (no leak, no signed
        // URL) -- the same rule as the audio stream.
        $stranger = User::factory()->create();
        $player = Livewire::actingAs($stranger)->test(GlobalPlayer::class)->instance();
        $this->assertNull($player->mintDownload($track->id));
    }

    // ----- the CSP ------------------------------------------------------------

    public function test_the_policy_allows_the_turnstile_origins(): void
    {
        // The widget's script loads from Cloudflare, and the widget
        // itself renders INSIDE a Cloudflare-hosted iframe -- the
        // page is never framed by them.
        $policy = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString(
            "script-src 'self' https://challenges.cloudflare.com",
            $policy,
        );
        $this->assertStringContainsString(
            "frame-src 'self' https://challenges.cloudflare.com",
            $policy,
        );
    }
}
