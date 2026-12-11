<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class SingleActiveSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withCredentials();
        config(['session.driver' => 'database', 'session.lifetime' => 2, 'session.lottery' => [0, 100]]);
    }

    public function test_only_one_browser_can_sign_in_and_other_accounts_are_independent(): void
    {
        $admin = $this->account('Admin', 'admin');
        $staff = $this->account('Staff', 'staff');

        $firstLogin = $this->browser()->login($admin, remember: true)
            ->assertRedirect(route('admin.dashboard'));
        $adminCookie = $this->sessionId($firstLogin);
        foreach ($firstLogin->headers->getCookies() as $cookie) {
            $this->assertStringStartsNotWith('remember_', $cookie->getName());
        }

        $denied = $this->browser()->login($admin, remember: true)
            ->assertRedirect(route('login'))
            ->assertSessionMissing('logged_in');

        $this->browser($this->sessionId($denied))->get(route('login'))
            ->assertOk()
            ->assertSee('Account Already Signed In')
            ->assertSee('Your account is currently signed in on another browser or device. Please sign out from your existing session before signing in again.');

        $this->browser()->login($admin, 'incorrect-password')
            ->assertSessionHasErrors(['email' => 'Invalid email or password.'])
            ->assertSessionMissing('login_error_title');

        $staffLogin = $this->browser()->login($staff)->assertRedirect(route('dashboard'));
        $this->browser($this->sessionId($staffLogin))->get(route('login'))->assertRedirect(route('dashboard'));
        $this->browser($adminCookie)->get(route('login'))->assertRedirect(route('admin.dashboard'));
        $this->browser($adminCookie)->post(route('login.store'))->assertRedirect(route('admin.dashboard'));
        $this->browser($adminCookie)->get(route('admin.notifications.unreadCount'))->assertOk();
        $this->browser($adminCookie)->get(route('admin.notifications.unreadCount'))->assertOk();
        $this->assertDatabaseCount('admin_transactions', 2);
    }

    public function test_the_session_expires_after_inactivity_and_cannot_displace_its_replacement(): void
    {
        $this->freezeTime();
        $user = $this->account('Barangay Representative', 'barangay');
        $first = $this->browser()->login($user)->assertRedirect(route('dashboard'));
        $oldCookie = $this->sessionId($first);
        $this->browser($oldCookie)->get(route('notifications.unreadCount'))->assertOk();

        $this->travel(90)->seconds();
        $this->browser($oldCookie)->get(route('notifications.unreadCount'))->assertOk();

        $this->travel(119)->seconds();
        $this->browser()->login($user)->assertSessionHas('login_error_title', 'Account Already Signed In');

        $this->travel(1)->seconds();
        $replacement = $this->browser()->login($user)->assertRedirect(route('dashboard'));
        $this->browser($oldCookie)->post(route('logout'))->assertRedirect(route('login'));
        $this->browser($oldCookie)->get(route('notifications.unreadCount'))->assertUnauthorized();
        $this->browser($this->sessionId($replacement))->get(route('notifications.unreadCount'))->assertOk();
    }

    public function test_a_sign_in_whose_cookie_never_returns_does_not_hold_the_account_for_the_full_lifetime(): void
    {
        $this->freezeTime();
        $user = $this->account('Staff', 'staff');
        $unconfirmed = $this->browser()->login($user)->assertRedirect(route('dashboard'));

        $this->browser()->login($user)->assertSessionHas('login_error_title', 'Account Already Signed In');
        $this->travel(61)->seconds();

        $replacement = $this->browser()->login($user)->assertRedirect(route('dashboard'));
        $this->browser($this->sessionId($unconfirmed))->get(route('dashboard'))->assertUnauthorized();
        $this->browser($this->sessionId($replacement))->get(route('notifications.unreadCount'))->assertOk();

        $this->travel(61)->seconds();
        $this->browser()->login($user)->assertSessionHas('login_error_title', 'Account Already Signed In');
    }

    public function test_sign_in_rotates_the_session_and_logout_requires_csrf_and_releases_the_account(): void
    {
        $user = $this->account('Staff', 'staff');
        $guest = $this->browser()->get(route('login'), ['Referer' => route('home')])->assertOk();
        $guestCookie = $this->sessionId($guest);
        $guestToken = session()->token();

        $signedIn = $this->browser($guestCookie)->login($user)->assertRedirect(route('dashboard'));
        $cookie = $this->sessionId($signedIn);
        $token = session()->token();
        $this->assertNotSame($guestCookie, $cookie);
        $this->assertNotSame($guestToken, $token);
        $this->assertDatabaseMissing('sessions', ['id' => $guestCookie]);
        $this->browser($guestCookie)->get(route('dashboard'))->assertUnauthorized();
        $this->browser($cookie)->get(route('logout'))->assertNotFound();

        $this->app->instance('env', 'production');
        try {
            $this->browser($cookie)->post(route('logout'))->assertStatus(419);
            $signedOut = $this->browser($cookie)->post(route('logout'), ['_token' => $token])
                ->assertRedirect(route('login'))
                ->assertSessionMissing('logged_in');
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertNotSame($cookie, $this->sessionId($signedOut));
        $this->assertNotSame($token, session()->token());
        $this->assertDatabaseMissing('sessions', ['id' => $cookie]);
        $this->assertNull($user->account()->firstOrFail()->active_session_hash);
        $this->browser($this->sessionId($signedOut))->get(route('login'))->assertOk();
        $this->browser($cookie)->get(route('dashboard'))->assertUnauthorized();
        $this->browser()->login($user)->assertRedirect(route('dashboard'));
    }

    public function test_a_copied_cookie_with_a_different_user_agent_does_not_displace_the_owner(): void
    {
        $user = $this->account('Staff', 'staff');
        $cookie = $this->sessionId($this->browser()->login($user));

        $this->browser($cookie, 'Different Browser')->get(route('dashboard'))->assertUnauthorized();
        $this->browser($cookie, 'Different Browser')->post(route('logout'))->assertRedirect(route('login'));
        $this->browser($cookie)->get(route('notifications.unreadCount'))->assertOk();
        $this->browser()->login($user)->assertSessionHas('login_error_title', 'Account Already Signed In');
    }

    public function test_administrator_password_reset_recovers_access_and_revokes_the_previous_session(): void
    {
        $admin = $this->account('Admin', 'admin');
        $staff = $this->account('Staff', 'staff');
        $adminCookie = $this->sessionId($this->browser()->login($admin));
        $staffCookie = $this->sessionId($this->browser()->login($staff));

        $this->browser($adminCookie)->postJson(route('admin.staff.updatePassword'), [
            'user_id' => $staff->getKey(),
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertOk();

        $this->browser($staffCookie)->get(route('dashboard'))->assertUnauthorized();
        $this->browser()->login($staff, 'replacement-password')->assertRedirect(route('dashboard'));
    }

    public function test_changing_your_password_rotates_the_session_and_keeps_the_claim(): void
    {
        $user = $this->account('Staff', 'staff');
        $cookie = $this->sessionId($this->browser()->login($user));

        $changed = $this->browser($cookie)->postJson(route('profile.password'), [
            'current_password' => 'password',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertOk();

        $this->assertNotSame($cookie, $this->sessionId($changed));
        $this->browser($cookie)->get(route('dashboard'))->assertUnauthorized();
        $this->browser($this->sessionId($changed))->get(route('notifications.unreadCount'))->assertOk();
        $this->browser()->login($user, 'replacement-password')
            ->assertSessionHas('login_error_title', 'Account Already Signed In');
    }

    public function test_disabling_and_reenabling_an_account_never_reactivates_its_old_session(): void
    {
        $admin = $this->account('Admin', 'admin');
        $staff = $this->account('Staff', 'staff');
        $adminCookie = $this->sessionId($this->browser()->login($admin));
        $staffCookie = $this->sessionId($this->browser()->login($staff));

        foreach (['Disabled', 'Active'] as $status) {
            $this->browser($adminCookie)->postJson(route('admin.staff.updateStatus'), [
                'user_id' => $staff->getKey(),
                'status' => $status,
            ])->assertOk();
        }

        $this->browser($staffCookie)->get(route('dashboard'))->assertUnauthorized();
        $this->browser()->login($staff)->assertRedirect(route('dashboard'));
    }

    public function test_failed_login_is_rate_limited_for_valid_and_unknown_email_addresses(): void
    {
        $user = $this->account('Staff', 'staff');

        foreach ([$user->account->email, 'unknown@biringancity.gov.ph'] as $email) {
            for ($attempt = 0; $attempt < 6; $attempt++) {
                $this->browser()->post(route('login.store'), ['email' => $email, 'password' => 'wrong'])
                    ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
            }

            $this->browser()->post(route('login.store'), ['email' => strtoupper($email), 'password' => 'wrong'])
                ->assertTooManyRequests();
        }
    }

    public function test_livewire_updates_require_the_current_admin_session(): void
    {
        $admin = $this->account('Admin', 'admin');
        $cookie = $this->sessionId($this->browser()->login($admin));
        $dashboard = $this->browser($cookie)->get(route('admin.dashboard'))->assertOk();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $dashboard->getContent(), $matches));
        $payload = ['components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
            'updates' => [],
            'calls' => [],
        ]]];

        $this->browser($cookie)->postJson(Livewire::getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
        $this->browser($cookie)->post(route('logout'))->assertRedirect(route('login'));
        $this->browser($cookie)->postJson(Livewire::getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertUnauthorized();
    }

    private function account(string $role, string $emailPrefix): User
    {
        $user = $this->createUserForRole($role);
        $user->account->update(['email' => $emailPrefix.'@biringancity.gov.ph']);

        return $user;
    }

    private function browser(?string $sessionId = null, string $userAgent = 'Test Browser'): static
    {
        // Each simulated browser request needs a fresh Laravel session and Livewire request state.
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');
        Livewire::flushState();
        $this->defaultCookies = [];
        if ($sessionId !== null) {
            $this->withCookie(config('session.cookie'), $sessionId);
        }

        return $this->withHeader('User-Agent', $userAgent);
    }

    private function login(User $user, string $password = 'password', bool $remember = false): TestResponse
    {
        return $this->post(route('login.store'), [
            'email' => $user->account->email,
            'password' => $password,
            'remember' => $remember,
        ]);
    }

    private function sessionId(TestResponse $response): string
    {
        return $response->getCookie(config('session.cookie'))->getValue();
    }
}
