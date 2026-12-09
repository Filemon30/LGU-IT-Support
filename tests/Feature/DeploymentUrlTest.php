<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeploymentUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_https_production_urls_stay_secure_behind_an_http_proxy(): void
    {
        $this->configureDeployment('production', 'https://support.example.test');

        $this->get('http://support.example.test/')
            ->assertOk()
            ->assertSee('href="https://support.example.test/login"', false)
            ->assertDontSee('href="http://support.example.test', false);

        $this->get('http://support.example.test/login', [
            'referer' => 'https://support.example.test/',
        ])
            ->assertOk()
            ->assertSee('action="https://support.example.test/login"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_production_login_redirects_to_an_https_dashboard(): void
    {
        $this->configureDeployment('production', 'https://support.example.test');

        $role = Role::factory()->admin()->create();
        $account = UserAccount::factory()->create([
            'email' => 'admin@biringancity.gov.ph',
            'password_hash' => Hash::make('password'),
        ]);
        $information = UserInformation::factory()->create();
        User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_acc_id' => $account->user_acc_id,
            'user_info_id' => $information->user_info_id,
        ]);

        $csrfToken = 'deployment-login-csrf-token';

        $this->withSession(['_token' => $csrfToken])->post('http://support.example.test/login', [
            '_token' => $csrfToken,
            'email' => 'admin@biringancity.gov.ph',
            'password' => 'password',
        ])
            ->assertRedirect('https://support.example.test/admin/dashboard')
            ->assertSessionHas('logged_in', true)
            ->assertSessionHas('role', 'admin');
    }

    public function test_http_production_installations_are_not_forced_to_https(): void
    {
        $this->configureDeployment('production', 'http://support.example.test');

        $this->get('http://support.example.test/')
            ->assertOk()
            ->assertSee('href="http://support.example.test/login"', false);
    }

    public function test_local_http_development_is_not_forced_to_https(): void
    {
        $this->configureDeployment('local', 'https://support.example.test');

        $this->get('http://support.example.test/')
            ->assertOk()
            ->assertSee('href="http://support.example.test/login"', false);
    }

    public function test_header_action_buttons_link_to_their_real_routes(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.route('login').'" class="header-btn header-btn-primary"', false)
            ->assertSee('href="'.route('track.request').'" class="header-btn header-btn-secondary"', false)
            ->assertSee('href="'.route('submit.request').'" class="header-btn header-btn-submit"', false)
            ->assertDontSee('href="#" class="header-btn', false);
    }

    private function configureDeployment(string $environment, string $appUrl): void
    {
        $this->app['env'] = $environment;
        config(['app.url' => $appUrl]);

        (new AppServiceProvider($this->app))->boot();
    }
}
