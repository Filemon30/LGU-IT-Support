<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(array $overrides = []): array
    {
        $role = Role::factory()->admin()->create();

        $account = UserAccount::factory()->create([
            'email' => $overrides['email'] ?? 'admin@biringancity.gov.ph',
            'password_hash' => Hash::make($overrides['password'] ?? 'password'),
        ]);

        $info = UserInformation::factory()->create();

        $user = User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $info->user_info_id,
            'user_acc_id' => $account->user_acc_id,
        ]);

        return compact('role', 'account', 'info', 'user');
    }

    private function createStaffUser(array $overrides = []): array
    {
        $role = Role::factory()->staff()->create();

        $account = UserAccount::factory()->create([
            'email' => $overrides['email'] ?? 'staff@biringancity.gov.ph',
            'password_hash' => Hash::make($overrides['password'] ?? 'password'),
        ]);

        $info = UserInformation::factory()->create();

        $user = User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $info->user_info_id,
            'user_acc_id' => $account->user_acc_id,
        ]);

        return compact('role', 'account', 'info', 'user');
    }

    private function actingAsAdmin(): void
    {
        $data = $this->createAdminUser();

        $this->signInAs($data['user']);
    }

    private function actingAsStaff(): void
    {
        $data = $this->createStaffUser();

        $this->signInAs($data['user']);
    }

    public function test_login_form_is_displayed(): void
    {
        $response = $this->get('/login', [
            'referer' => url('/'),
        ]);

        $response->assertStatus(200);
    }

    public function test_login_requires_email_and_password(): void
    {
        $response = $this->postJson('/login', [
            'email' => '',
            'password' => '',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_validates_email_format(): void
    {
        $response = $this->postJson('/login', [
            'email' => 'not-an-email',
            'password' => 'password',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_login_validates_biringancity_email_domain(): void
    {
        $response = $this->postJson('/login', [
            'email' => 'user@gmail.com',
            'password' => 'password',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    public function test_login_with_invalid_credentials(): void
    {
        $this->createAdminUser(['email' => 'admin@biringancity.gov.ph', 'password' => 'correctpassword']);

        $response = $this->postJson('/login', [
            'email' => 'admin@biringancity.gov.ph',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseEmpty('admin_transactions');
    }

    public function test_login_with_nonexistent_email(): void
    {
        $response = $this->postJson('/login', [
            'email' => 'nonexistent@biringancity.gov.ph',
            'password' => 'password',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('email');
    }

    public function test_invalid_credentials_are_visible_on_login_form(): void
    {
        $this->createAdminUser(['email' => 'admin@biringancity.gov.ph', 'password' => 'correctpassword']);

        $this->from('/login')->post('/login', [
            'email' => 'admin@biringancity.gov.ph',
            'password' => 'wrongpassword',
        ])->assertRedirect('/login');

        $this->get('/login', ['referer' => url('/')])
            ->assertOk()
            ->assertSee('Invalid email or password.')
            ->assertSee('value="admin@biringancity.gov.ph"', false)
            ->assertSee('signin-error visible', false)
            ->assertDontSee('wrongpassword');
    }

    public function test_password_validation_error_is_visible_on_login_form(): void
    {
        $this->from('/login')->post('/login', [
            'email' => 'admin@biringancity.gov.ph',
            'password' => '',
        ])->assertRedirect('/login');

        $this->get('/login', ['referer' => url('/')])
            ->assertOk()
            ->assertSee('Must not be Empty')
            ->assertSee('id="password-error" class="signin-error visible"', false);
    }

    public function test_login_with_inactive_account(): void
    {
        $role = Role::factory()->admin()->create();
        $account = UserAccount::factory()->create([
            'email' => 'inactive@biringancity.gov.ph',
            'password_hash' => Hash::make('password'),
        ]);
        $info = UserInformation::factory()->create();
        User::factory()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $info->user_info_id,
            'user_acc_id' => $account->user_acc_id,
            'status' => 'Disabled',
        ]);

        $response = $this->postJson('/login', [
            'email' => 'inactive@biringancity.gov.ph',
            'password' => 'password',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseEmpty('admin_transactions');
    }

    public function test_successful_admin_login_redirects_to_admin_dashboard(): void
    {
        $data = $this->createAdminUser();

        $response = $this->post('/login', [
            'email' => 'admin@biringancity.gov.ph',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertTrue(session('logged_in'));
        $this->assertEquals('admin', session('role'));
        $this->assertDatabaseHas('admin_transactions', [
            'action_type' => 'User Login',
            'handled_by' => $data['user']->user_id,
            'entity_type' => 'User',
            'entity_id' => $data['user']->user_id,
        ]);
    }

    public function test_successful_staff_login_redirects_to_dashboard(): void
    {
        $this->createStaffUser(['email' => 'staff@biringancity.gov.ph', 'password' => 'password']);

        $response = $this->post('/login', [
            'email' => 'staff@biringancity.gov.ph',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertTrue(session('logged_in'));
        $this->assertEquals('staff', session('role'));
    }

    public function test_login_updates_last_login_at(): void
    {
        $data = $this->createAdminUser(['email' => 'admin@biringancity.gov.ph', 'password' => 'password']);

        $this->assertNull($data['account']->last_login_at);

        $this->post('/login', [
            'email' => 'admin@biringancity.gov.ph',
            'password' => 'password',
        ]);

        $data['account']->refresh();
        $this->assertNotNull($data['account']->last_login_at);
    }

    public function test_logout_invalidates_session(): void
    {
        $this->actingAsAdmin();
        $userId = session('user_id');

        $response = $this->post('/logout');

        $response->assertRedirect(route('login'));
        $this->assertNull(session('logged_in'));
        $this->assertDatabaseHas('admin_transactions', [
            'action_type' => 'User Logout',
            'handled_by' => $userId,
            'entity_type' => 'User',
            'entity_id' => $userId,
        ]);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertDatabaseCount('admin_transactions', 1);
    }

    public function test_admin_can_view_and_filter_staff_login_and_logout_activity(): void
    {
        $staff = $this->createStaffUser();

        $this->post('/login', [
            'email' => $staff['account']->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));
        $this->post('/logout')->assertRedirect(route('login'));

        $this->actingAsAdmin();

        $staffName = $staff['info']->first_name.' '.$staff['info']->last_name;
        $this->get(route('admin.history'))->assertOk()
            ->assertSee($staffName)
            ->assertSee('Signed in.')
            ->assertSee('Signed out.');

        $this->get(route('admin.history', ['action' => 'User Logout']))->assertOk()
            ->assertSee($staffName)
            ->assertSee('Signed out.')
            ->assertDontSee('Signed in.');
    }

    public function test_logout_clears_a_session_for_a_deleted_user(): void
    {
        $this->withSession(['logged_in' => true, 'user_id' => 123, 'role' => 'staff'])
            ->post('/logout')
            ->assertRedirect(route('login'))
            ->assertSessionMissing('logged_in');

        $this->assertDatabaseEmpty('admin_transactions');
    }

    public function test_nonexistent_route_returns_404(): void
    {
        $response = $this->get('/this-route-does-not-exist');

        $response->assertStatus(404);
    }
}
