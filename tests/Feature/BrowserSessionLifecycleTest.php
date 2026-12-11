<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BrowserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BrowserSessionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withCredentials();
        config([
            'session.driver' => 'database',
            'session.lifetime' => 120,
            'session.lottery' => [0, 100],
            'session.browser_lifecycle.enabled' => true,
            'session.browser_lifecycle.heartbeat_interval' => 30,
            'session.browser_lifecycle.expiration' => 300,
            'session.browser_lifecycle.tab_stale_after' => 120,
            'session.browser_lifecycle.close_grace' => 15,
        ]);
    }

    public function test_heartbeat_requires_authentication_and_a_valid_tab_id(): void
    {
        $this->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])
            ->assertUnauthorized();

        $cookie = $this->sessionId($this->login($this->account()));

        $this->browser($cookie)
            ->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])
            ->assertOk()
            ->assertJson(['authenticated' => true]);

        $this->assertArrayHasKey('tab-12345678', session(BrowserSession::TABS));

        $this->browser($cookie)
            ->postJson(route('session.heartbeat'), ['tab_id' => 'bad id'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tab_id');
    }

    public function test_closing_the_last_tab_terminates_the_session_after_the_grace_period(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        $this->assertNotNull(session(BrowserSession::CLOSED_AT));

        // A request inside the grace period is a refresh/navigation, not a close.
        $this->travel(5)->seconds();
        $this->browser($cookie)->get(route('dashboard'))->assertOk();
        $this->assertNull(session(BrowserSession::CLOSED_AT));

        // Report the closure again and let the grace period expire.
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        $this->travel(16)->seconds();
        $this->browser($cookie)->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('session_expired');

        $this->assertDatabaseMissing('sessions', ['id' => $cookie]);
        $this->assertNull($user->account()->firstOrFail()->active_session_hash);
    }

    public function test_refreshing_inside_the_grace_period_keeps_the_user_signed_in(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        $this->travel(10)->seconds();
        $this->browser($cookie)->get(route('dashboard'))
            ->assertOk()
            ->assertSessionHas('logged_in', true);

        $this->assertNull(session(BrowserSession::CLOSED_AT));
        $this->assertNotNull($user->account()->firstOrFail()->active_session_hash);
    }

    public function test_a_form_submission_inside_the_grace_period_keeps_the_session_alive(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        $this->travel(5)->seconds();
        $this->browser($cookie)->postJson(route('profile.password'), [
            'current_password' => 'wrong-password',
            'password' => 'short',
        ])->assertUnprocessable();

        $this->assertNull(session(BrowserSession::CLOSED_AT));
        $this->browser($cookie)->get(route('dashboard'))->assertOk();
    }

    public function test_closing_one_of_multiple_tabs_keeps_the_session_alive(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-aaaaaaaa'])->assertOk();
        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-bbbbbbbb'])->assertOk();

        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-aaaaaaaa',
            'last_tab' => '0',
        ])->assertNoContent();

        $this->assertNull(session(BrowserSession::CLOSED_AT));
        $this->browser($cookie)->get(route('dashboard'))->assertOk();

        // Closing the only remaining tab now starts the closure grace period.
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-bbbbbbbb',
            'last_tab' => '1',
        ])->assertNoContent();

        $this->assertNotNull(session(BrowserSession::CLOSED_AT));

        $this->travel(16)->seconds();
        $this->browser($cookie)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_heartbeat_expiration_is_the_fallback_when_no_closure_is_reported(): void
    {
        config(['session.browser_lifecycle.expiration' => 60]);
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();

        $this->travel(61)->seconds();
        $this->browser($cookie)->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('session_expired');

        $this->assertNull($user->account()->firstOrFail()->active_session_hash);
    }

    public function test_a_fresh_browser_can_sign_in_after_the_closure_grace_period(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        $this->travel(16)->seconds();
        $this->login($user)->assertRedirect(route('dashboard'));

        // The old browser no longer matches the account's active session.
        $this->browser($cookie)->get(route('dashboard'))->assertUnauthorized();
    }

    public function test_a_fresh_browser_can_sign_in_immediately_after_a_reported_closure(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        // A restarted browser no longer has the old session. It may already
        // have received a fresh guest session from the landing page, so the
        // sign-in must still not wait for the grace period.
        $this->travel(5)->seconds();
        $guestCookie = $this->sessionId($this->browser()->get(route('home')));
        $this->browser($guestCookie)->post(route('login.store'), [
            'email' => $user->account->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertNull(BrowserSession::closingStartedAt($user->account()->firstOrFail()->user_acc_id));
        $this->browser($cookie)->get(route('dashboard'))->assertUnauthorized();
    }

    public function test_opening_the_login_page_after_a_tab_close_requires_a_new_sign_in(): void
    {
        $this->freezeTime();
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        $this->browser($cookie)->postJson(route('session.heartbeat'), ['tab_id' => 'tab-12345678'])->assertOk();
        $this->browser($cookie)->post(route('session.tab.close'), [
            'tab_id' => 'tab-12345678',
            'last_tab' => '1',
        ])->assertNoContent();

        // Even inside the closure grace period, an explicit visit to the
        // sign-in page must not redirect straight back to the dashboard.
        $this->browser($cookie)->get(route('login'))
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSessionMissing('logged_in');

        $this->assertDatabaseMissing('sessions', ['id' => $cookie]);
        $this->assertNull($user->account()->firstOrFail()->active_session_hash);
        $this->assertNull(BrowserSession::closingStartedAt($user->account()->firstOrFail()->user_acc_id));

        // The old browser cookie can no longer reach a protected page.
        $this->browser($cookie)->get(route('dashboard'))->assertUnauthorized();
    }

    public function test_the_login_page_finalizes_a_closure_recorded_only_in_the_account_cache(): void
    {
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));

        BrowserSession::rememberClosing($user->account()->firstOrFail()->user_acc_id);

        $this->browser($cookie)->get(route('login'))
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSessionMissing('logged_in');

        $this->assertNull($user->account()->firstOrFail()->active_session_hash);
        $this->assertNull(BrowserSession::closingStartedAt($user->account()->firstOrFail()->user_acc_id));
    }

    public function test_tab_closure_and_heartbeat_are_csrf_protected(): void
    {
        $user = $this->account();
        $cookie = $this->sessionId($this->login($user));
        $token = session()->token();

        $this->app->instance('env', 'production');

        try {
            $this->browser($cookie)->post(route('session.tab.close'), [
                'tab_id' => 'tab-12345678',
                'last_tab' => '1',
            ])->assertStatus(419);

            $this->browser($cookie)->post(route('session.heartbeat'), [
                'tab_id' => 'tab-12345678',
            ])->assertStatus(419);

            $this->browser($cookie)->post(route('session.tab.close'), [
                '_token' => $token,
                'tab_id' => 'tab-12345678',
                'last_tab' => '1',
            ])->assertNoContent();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_authenticated_pages_load_the_browser_lifecycle_client(): void
    {
        $cookie = $this->sessionId($this->login($this->account()));

        $this->browser($cookie)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('session-heartbeat-url', false)
            ->assertSee('assets/js/session-lifecycle.js', false);
    }

    public function test_protected_pages_cannot_be_served_from_the_browser_cache(): void
    {
        $cookie = $this->sessionId($this->login($this->account()));

        $response = $this->browser($cookie)->get(route('dashboard'))->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('0', $response->headers->get('Expires'));
    }

    private function account(): User
    {
        $user = $this->createUserForRole('Staff');
        $user->account->update(['email' => 'session-lifecycle@biringancity.gov.ph']);

        return $user;
    }

    private function browser(?string $sessionId = null, string $userAgent = 'Test Browser'): static
    {
        // Each simulated browser request needs a fresh Laravel session driver.
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');
        $this->defaultCookies = [];
        if ($sessionId !== null) {
            $this->withCookie(config('session.cookie'), $sessionId);
        }

        return $this->withHeader('User-Agent', $userAgent);
    }

    private function login(User $user, string $password = 'password'): TestResponse
    {
        return $this->browser()->post(route('login.store'), [
            'email' => $user->account->email,
            'password' => $password,
        ]);
    }

    private function sessionId(TestResponse $response): string
    {
        return $response->getCookie(config('session.cookie'))->getValue();
    }
}
