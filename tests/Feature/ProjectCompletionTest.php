<?php

namespace Tests\Feature;

use App\Models\AdminTransaction;
use App\Models\Barangay;
use App\Models\Category;
use App\Models\Division;
use App\Models\Issue;
use App\Models\KnowledgeBase;
use App\Models\Office;
use App\Models\Role;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProjectCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(string $role = 'staff'): User
    {
        $user = User::factory()->active()->create([
            'role_id' => Role::firstOrCreate(['role_name' => ucfirst($role)])->role_id,
            'user_info_id' => UserInformation::factory(),
            'user_acc_id' => UserAccount::factory(),
        ]);
        $user->account->update(['password_hash' => Hash::make('old-password')]);
        $this->signInAs($user);

        return $user;
    }

    public function test_profiles_display_stored_contact_information(): void
    {
        foreach (['staff' => '/profile', 'admin' => '/admin/profile'] as $role => $url) {
            $user = $this->signIn($role);
            $this->get($url)->assertOk()
                ->assertSee($user->account->email)
                ->assertSee($user->information->contact_number)
                ->assertSee('name="current_password"', false)
                ->assertDontSee('Password changes are not available yet.');
        }
    }

    public function test_each_role_can_change_only_its_own_password(): void
    {
        $other = $this->signIn();
        $oldHash = $other->account->password_hash;
        foreach (['staff' => '/profile/password', 'admin' => '/admin/profile/password'] as $role => $url) {
            $user = $this->signIn($role);
            $this->postJson($url, [
                'user_id' => $other->user_id,
                'current_password' => 'old-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])->assertOk()->assertJsonPath('success', true);
            $this->assertTrue(Hash::check('new-password-123', $user->account->fresh()->password_hash));
            $this->assertSame($oldHash, $other->account->fresh()->password_hash);
            $this->assertDatabaseHas('admin_transactions', ['handled_by' => $user->user_id, 'action_type' => 'Staff Password Updated']);
            $this->assertNull(AdminTransaction::latest('admin_transaction_id')->first()->new_values);
        }
    }

    public function test_password_requires_current_password_and_matching_confirmation(): void
    {
        $user = $this->signIn();
        $this->postJson('/profile/password', [
            'current_password' => 'wrong', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/profile/password', [
            'current_password' => 'old-password', 'password' => 'new-password-123', 'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check('old-password', $user->account->fresh()->password_hash));
    }

    public function test_password_form_redirects_with_feedback_and_never_flashes_passwords(): void
    {
        $this->signIn();
        $this->from('/profile')->post('/profile/password', [
            'current_password' => 'wrong', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertRedirect('/profile')->assertSessionHasErrors('current_password')
            ->assertSessionMissing('_old_input.current_password')->assertSessionMissing('_old_input.password');
        $this->post('/profile/password', [
            'current_password' => 'old-password', 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertRedirect('/profile')->assertSessionHas('success');
    }

    public function test_guest_cannot_change_password_or_settings(): void
    {
        $this->postJson('/profile/password', [])->assertUnauthorized();
        $this->postJson('/admin/settings', [])->assertUnauthorized();
    }

    public function test_staff_history_does_not_expose_other_staff_tickets(): void
    {
        $staff = $this->signIn();
        $own = Ticket::factory()->create(['assigned_to' => $staff->user_id]);
        $other = Ticket::factory()->create();
        TicketStatusHistory::factory()->create(['ticket_id' => $own->ticket_id, 'changed_by' => $staff->user_id, 'remarks' => 'My work update']);
        TicketStatusHistory::factory()->create(['ticket_id' => $other->ticket_id, 'changed_by' => $staff->user_id, 'remarks' => 'Private other work']);
        $this->get('/history')->assertOk()->assertSee($own->ticket_ref_num)->assertSee('My work update')
            ->assertDontSee($other->ticket_ref_num)->assertDontSee('Private other work');
    }

    public function test_admin_history_displays_and_filters_real_escaped_activity(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        $admin = $this->signIn('admin');
        AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => '<script>unsafe()</script> unique activity', 'created_at' => now()]);
        AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => 'Unrelated record', 'created_at' => now()->subDay()]);
        $this->get('/admin/history?search=unique&date='.now()->toDateString())->assertOk()
            ->assertSee('&lt;script&gt;unsafe()&lt;/script&gt;', false)
            ->assertDontSee('<script>unsafe()</script>', false)->assertDontSee('Unrelated record');
    }

    public function test_admin_can_persist_existing_system_preference_controls(): void
    {
        $this->signIn('admin');
        $this->postJson('/admin/settings', [
            'system_name' => 'City IT Helpdesk', 'timezone' => 'Asia/Manila', 'date_format' => 'dmy', 'ticket_alerts' => false, 'alert_sound' => true,
        ])->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('system_settings', ['system_name' => 'City IT Helpdesk', 'date_format' => 'dmy', 'ticket_alerts' => 0, 'alert_sound' => 1]);
        $this->get('/admin/settings')->assertOk()->assertSee('value="City IT Helpdesk"', false)->assertDontSee('Preview only');
        $this->get('/admin/profile')->assertOk()->assertSee('City IT Helpdesk');
    }

    public function test_settings_are_validated_and_admin_only(): void
    {
        $this->signIn('admin');
        $this->postJson('/admin/settings', ['system_name' => '', 'timezone' => 'invalid', 'date_format' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors(['system_name', 'timezone', 'date_format']);
        $this->signIn();
        $this->postJson('/admin/settings', ['system_name' => 'Unauthorized'])->assertRedirect('/dashboard');
    }

    public function test_service_category_relationship_has_a_real_database_column(): void
    {
        $this->assertTrue(Schema::hasColumn('categories', 'service_id'));
        $service = Service::create(['service_ref_num' => 'SVC-00001', 'service_name' => 'IT Support', 'status' => 'Active']);
        $category = Category::factory()->create(['service_id' => $service->service_id]);
        $this->assertTrue($category->service->is($service));
        $this->assertTrue($service->categories->contains($category));
    }

    public function test_existing_knowledge_base_relationships_resolve(): void
    {
        $admin = $this->signIn('admin');
        $category = Category::factory()->create();
        $article = KnowledgeBase::create([
            'category_id' => $category->category_id, 'knowledge_ref_num' => 'KB-00001',
            'knowledge_title' => 'Restart a device', 'knowledge_description' => 'Troubleshooting guide',
            'created_by' => $admin->user_id, 'updated_by' => $admin->user_id, 'status' => 'Draft',
        ]);
        $this->assertTrue($category->knowledgeBase->contains($article));
        $this->assertTrue($admin->createdKnowledge->contains($article));
        $this->assertTrue($article->creator->is($admin));
    }

    public function test_disabled_secret_keys_cannot_be_used_by_bypassing_the_form(): void
    {
        $barangay = Barangay::factory()->create(['key_status' => 'Disabled']);
        $issue = Issue::factory()->create();
        $this->postJson('/submit-request/barangay', [
            'barangay_id' => $barangay->barangay_id, 'secret_key' => $barangay->secret_key_hash,
            'requesters_name' => 'Requester', 'category_id' => $issue->category_id,
            'issue_id' => $issue->issue_id, 'description' => 'Device needs repair',
        ])->assertUnprocessable()->assertJsonValidationErrors('barangay_id');
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_submission_rejects_inactive_or_wrong_category_issues(): void
    {
        $barangay = Barangay::factory()->create();
        $issue = Issue::factory()->create();
        $category = Category::factory()->create();
        $payload = [
            'barangay_id' => $barangay->barangay_id, 'secret_key' => $barangay->secret_key_hash,
            'requesters_name' => 'Requester', 'category_id' => $category->category_id,
            'issue_id' => $issue->issue_id, 'description' => 'Device needs repair',
        ];
        $this->postJson('/submit-request/barangay', $payload)->assertUnprocessable()->assertJsonValidationErrors('issue_id');
        $issue->update(['status' => 'Archived']);
        $payload['category_id'] = $issue->category_id;
        $this->postJson('/submit-request/barangay', $payload)->assertUnprocessable()->assertJsonValidationErrors('issue_id');
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('requesters', 0);
    }

    public function test_office_submission_rejects_an_inactive_office_or_division_key(): void
    {
        $office = Office::factory()->create(['status' => 'Archived']);
        $division = Division::factory()->create(['office_id' => $office->office_id]);
        $issue = Issue::factory()->create();
        $payload = [
            'division_id' => $division->division_id, 'secret_key' => $division->secret_key_hash,
            'requesters_name' => 'Requester', 'category_id' => $issue->category_id,
            'issue_id' => $issue->issue_id, 'description' => 'Device needs repair',
        ];
        $this->postJson('/submit-request/office', $payload)->assertUnprocessable()->assertJsonValidationErrors('division_id');
        $office->update(['status' => 'Active']);
        $division->update(['key_status' => 'Disabled']);
        $this->postJson('/submit-request/office', $payload)->assertUnprocessable()->assertJsonValidationErrors('division_id');
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_submission_without_configured_priority_does_not_leave_a_requester(): void
    {
        $barangay = Barangay::factory()->create();
        $issue = Issue::factory()->create(['default_priority_level_id' => null]);
        $this->postJson('/submit-request/barangay', [
            'barangay_id' => $barangay->barangay_id, 'secret_key' => $barangay->secret_key_hash,
            'requesters_name' => 'Requester', 'category_id' => $issue->category_id,
            'issue_id' => $issue->issue_id, 'description' => 'Device needs repair',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('requesters', 0);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_assignment_writes_history_and_cannot_reopen_closed_tickets(): void
    {
        $staff = $this->signIn();
        $admin = $this->signIn('admin');
        $ticket = Ticket::factory()->create();
        $this->postJson('/admin/tickets/assign', ['ticket_id' => $ticket->ticket_id, 'assigned_to' => $staff->user_id])->assertOk();
        $this->assertDatabaseHas('ticket_assignments', [
            'ticket_id' => $ticket->ticket_id, 'assigned_to' => $staff->user_id, 'assigned_by' => $admin->user_id, 'assignment_type' => 'Initial Assignment',
        ]);
        $this->assertDatabaseHas('ticket_status_history', ['ticket_id' => $ticket->ticket_id, 'old_status' => 'Pending', 'new_status' => 'Confirmed']);
        $this->postJson('/admin/tickets/assign', ['ticket_id' => $ticket->ticket_id, 'assigned_to' => $staff->user_id])->assertOk();
        $this->assertDatabaseCount('ticket_assignments', 1);
        $ticket->update(['ticket_status' => 'Resolved']);
        $this->postJson('/admin/tickets/assign', ['ticket_id' => $ticket->ticket_id, 'assigned_to' => $staff->user_id])->assertUnprocessable();
        $this->postJson('/admin/tickets/cancel', ['ticket_id' => $ticket->ticket_id, 'cancellation_reason' => 'Invalid'])->assertUnprocessable();
        $this->assertSame('Resolved', $ticket->fresh()->ticket_status);
    }

    public function test_assignment_rejects_disabled_staff_and_administrators(): void
    {
        $staff = $this->signIn();
        $staff->update(['status' => 'Disabled']);
        $admin = $this->signIn('admin');
        $ticket = Ticket::factory()->create();
        foreach ([$staff, $admin] as $assignee) {
            $this->postJson('/admin/tickets/assign', ['ticket_id' => $ticket->ticket_id, 'assigned_to' => $assignee->user_id])
                ->assertUnprocessable()->assertJsonValidationErrors('assigned_to');
        }
        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertDatabaseCount('ticket_assignments', 0);
    }

    public function test_bulk_archive_is_atomic_and_preserves_ticket_records(): void
    {
        $this->signIn('admin');
        $resolved = Ticket::factory()->resolved()->create();
        $pending = Ticket::factory()->create();
        $this->postJson('/admin/tickets/soft-delete', ['ticket_ids' => [$resolved->ticket_id, $pending->ticket_id]])->assertUnprocessable();
        $this->assertSame('Resolved', $resolved->fresh()->ticket_status);
        $this->assertDatabaseCount('ticket_status_history', 0);
        $this->postJson('/admin/tickets/soft-delete', ['ticket_ids' => [$resolved->ticket_id, $resolved->ticket_id]])->assertOk();
        $this->assertSame('Soft Delete', $resolved->fresh()->ticket_status);
        $this->assertDatabaseCount('tickets', 2);
        $this->assertDatabaseCount('ticket_status_history', 1);
    }

    public function test_admin_staff_page_works_with_the_test_database(): void
    {
        $this->signIn('admin');
        $this->get('/admin/staff')->assertOk();
    }

    public function test_pages_still_load_when_the_settings_migration_has_not_been_applied(): void
    {
        $this->signIn('admin');
        // RefreshDatabase isolates this schema change to SQLite :memory:.
        Schema::drop('system_settings');
        $this->get('/admin/profile')->assertOk()->assertSee('City of Biringan EnchantaTech');
        $this->get('/admin/settings')->assertOk();
        $this->postJson('/admin/settings', [])->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_activity_date_filter_uses_the_selected_display_timezone(): void
    {
        SystemSetting::create(['timezone' => 'UTC']);
        $admin = $this->signIn('admin');
        // Timestamps are stored in Philippine time; 03:00 on Dec 11 PHT is 19:00 on Dec 10 UTC.
        AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => 'Inside UTC day', 'created_at' => '2026-12-11 03:00:00']);
        AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => 'Before UTC day', 'created_at' => '2026-12-10 07:59:59']);
        AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => 'After UTC day', 'created_at' => '2026-12-11 08:00:00']);
        $this->get('/admin/history?date=2026-12-10')->assertOk()->assertSee('Inside UTC day')
            ->assertDontSee('Before UTC day')->assertDontSee('After UTC day');
    }

    public function test_ticket_and_admin_activity_timestamps_use_philippine_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 18:30:00', 'Asia/Manila'));
        $admin = $this->signIn('admin');
        $activity = AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => 'Evening activity']);
        $history = TicketStatusHistory::factory()->create(['changed_by' => $admin->user_id]);
        AdminTransaction::factory()->create(['handled_by' => $admin->user_id, 'description' => 'Yesterday activity', 'created_at' => now()->subDay()]);

        $this->assertSame('2026-12-11 18:30:00', $activity->fresh()->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 18:30:00', $history->fresh()->created_at->format('Y-m-d H:i:s'));

        $this->get('/admin/history?date=2026-12-11')->assertOk()
            ->assertSee('Evening activity')
            ->assertSee('12/11/2026 06:30 PM')
            ->assertDontSee('Yesterday activity')
            ->assertDontSee('12/10/2026 06:30 PM');
    }

    public function test_settings_keep_one_record_and_do_not_accept_a_submitted_setting_id(): void
    {
        $this->signIn('admin');
        $payload = ['setting_id' => 99, 'system_name' => 'City Helpdesk', 'timezone' => 'UTC', 'date_format' => 'ymd'];
        $this->postJson('/admin/settings', $payload)->assertOk();
        $this->postJson('/admin/settings', $payload)->assertOk();
        $this->assertDatabaseCount('system_settings', 1);
        $this->assertDatabaseHas('system_settings', ['setting_id' => 1, 'timezone' => 'UTC']);
    }
}
