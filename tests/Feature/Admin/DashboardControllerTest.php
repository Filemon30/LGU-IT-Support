<?php

namespace Tests\Feature\Admin;

use App\Models\Notification;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $role = Role::factory()->admin()->create();

        $account = UserAccount::factory()->create([
            'email' => 'admin@biringancity.gov.ph',
            'password_hash' => Hash::make('password'),
        ]);

        $info = UserInformation::factory()->create();

        return User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $info->user_info_id,
            'user_acc_id' => $account->user_acc_id,
        ]);
    }

    private function actingAsAdmin(): User
    {
        $user = $this->createAdminUser();

        $this->session([
            'logged_in' => true,
            'user_id' => $user->user_id,
            'role' => 'admin',
            'user_name' => $user->information->first_name.' '.$user->information->last_name,
            'staff_ref_num' => $user->staff_ref_num,
        ]);

        return $user;
    }

    public function test_admin_can_access_dashboard(): void
    {
        $this->actingAsAdmin();

        $response = $this->get('/admin/dashboard');

        $response->assertStatus(200);
    }

    public function test_admin_activity_logs_page_renders_empty_state(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/history')->assertOk()
            ->assertSee('Activity Logs')
            ->assertSee('No activity records found');
    }

    public function test_admin_profile_displays_session_details(): void
    {
        $admin = $this->actingAsAdmin();

        $this->get('/admin/profile')->assertOk()
            ->assertSee($admin->information->first_name.' '.$admin->information->last_name)
            ->assertSee($admin->staff_ref_num)
            ->assertSee('Change Password')
            ->assertSee('name="current_password"', false)
            ->assertSee($admin->account->email);
    }

    public function test_admin_settings_displays_account_and_management_links(): void
    {
        $admin = $this->actingAsAdmin();

        $this->get('/admin/settings')->assertOk()
            ->assertSee('Administration Settings')
            ->assertSee($admin->information->first_name.' '.$admin->information->last_name)
            ->assertSee($admin->staff_ref_num)
            ->assertSee('Security and access')
            ->assertSee('System preferences')
            ->assertSee('href="'.route('admin.staff').'"', false)
            ->assertSee('href="'.route('admin.history').'"', false);
    }

    public function test_system_preferences_are_connected_to_a_protected_form(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin/settings')->assertOk()
            ->assertSee('System-wide')
            ->assertSee('action="'.route('admin.settings.update').'"', false)
            ->assertSee('id="preview-system-name"', false)
            ->assertSee('id="preview-timezone"', false)
            ->assertSee('id="preview-date-format"', false)
            ->assertSee('id="preview-ticket-alerts"', false)
            ->assertSee('id="preview-alert-sound"', false)
            ->assertSee('name="system_name"', false)
            ->assertSee('Save preferences');
    }

    public function test_admin_dashboard_query_count_is_bounded(): void
    {
        $admin = $this->actingAsAdmin();

        Ticket::factory()->count(5)->create();

        Notification::factory()->count(5)->create([
            'user_id' => $admin->user_id,
        ]);

        Notification::where('user_id', $admin->user_id)->update([
            'created_at' => now(),
        ]);

        DB::enableQueryLog();

        $response = $this->get('/admin/dashboard');

        $queryCount = count(DB::getQueryLog());

        DB::disableQueryLog();

        $response->assertOk();

        $this->assertLessThanOrEqual(
            40,
            $queryCount,
            "Admin dashboard executed {$queryCount} database queries."
        );
    }

    public function test_ticket_dashboard_returns_data(): void
    {
        $this->actingAsAdmin();

        $response = $this->get('/admin/tickets/dashboard');

        $response->assertStatus(200);
    }

    public function test_reassignment_requests_count_as_pending_and_appear_with_reason(): void
    {
        $admin = $this->actingAsAdmin();
        $ticket = Ticket::factory()->create(['ticket_status' => 'Request Reassignment', 'assigned_to' => $admin->user_id]);
        $other = Ticket::factory()->create(['ticket_status' => 'Confirmed']);
        TicketStatusHistory::create(['ticket_id' => $ticket->ticket_id, 'old_status' => 'On Progress', 'new_status' => 'Request Reassignment', 'changed_by' => $admin->user_id, 'remarks' => 'Requires specialist']);

        $this->get('/admin/dashboard')->assertOk()
            ->assertViewHas('pendingCount', 1)
            ->assertViewHas('reassignmentRequests', fn ($requests) => $requests->count() === 1 && $requests->first()['ticket_ref_num'] === $ticket->ticket_ref_num && $requests->first()['reason'] === 'Requires specialist')
            ->assertSee('Requires specialist')
            ->assertDontSee('reassign-row-'.$other->ticket_ref_num);

        $this->get('/admin/tickets/dashboard')->assertOk()->assertViewHas('pendingCount', 1);
    }

    public function test_ticket_dashboard_counts_only_tickets_created_today(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 16)->setTime(12, 0));
        $this->actingAsAdmin();

        Ticket::factory()->create(['created_at' => now()->startOfDay(), 'ticket_status' => 'Pending', 'assigned_to' => null]);
        Ticket::factory()->create(['created_at' => now()->startOfDay(), 'ticket_status' => 'On Hold']);
        Ticket::factory()->create(['created_at' => now()->subDay(), 'ticket_status' => 'Pending', 'assigned_to' => null]);
        Ticket::factory()->create(['created_at' => now()->addDay()->startOfDay(), 'ticket_status' => 'Pending', 'assigned_to' => null]);

        $this->get('/admin/tickets/dashboard')
            ->assertOk()
            ->assertSee('As of')
            ->assertSee('November 16, 2026')
            ->assertViewHas('totalTickets', 2)
            ->assertViewHas('pendingCount', 1)
            ->assertViewHas('onHoldCount', 1)
            ->assertViewHas('unassignedCount', 2);
    }

    public function test_poll_returns_new_tickets(): void
    {
        $this->actingAsAdmin();

        $lastCheck = now()->subMinutes(5)->toDateTimeString();
        $response = $this->getJson('/admin/tickets/poll?last_check='.urlencode($lastCheck));

        $response->assertJsonStructure([
            'tickets',
            'last_check',
        ]);
    }
}
