<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Issue;
use App\Models\PriorityLevel;
use App\Models\Requester;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffRecycleBinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(today()->setTime(12, 0));
    }

    private function staff(string $status = 'Soft Delete', int $daysAgo = 30): User
    {
        $role = Role::firstOrCreate(['role_name' => 'Staff']);
        $account = UserAccount::factory()->create();
        $information = UserInformation::factory()->create();

        return User::factory()->create([
            'role_id' => $role->role_id,
            'user_acc_id' => $account->user_acc_id,
            'user_info_id' => $information->user_info_id,
            'status' => $status,
            'updated_at' => now()->subDays($daysAgo),
        ]);
    }

    private function admin(): User
    {
        $admin = $this->staff('Active', 0);
        $admin->update(['role_id' => Role::firstOrCreate(['role_name' => 'Admin'])->role_id]);
        $this->session([
            'logged_in' => true,
            'role' => 'admin',
            'user_id' => $admin->user_id,
            'user_name' => 'Test Admin',
            'staff_ref_num' => $admin->staff_ref_num,
        ]);

        return $admin;
    }

    public function test_recycle_bin_permanently_deletes_only_expired_staff_and_their_accounts(): void
    {
        $this->admin();
        $expired = $this->staff();
        $overdue = $this->staff('Soft Delete', 35);
        $recent = $this->staff('Soft Delete', 29);
        $active = $this->staff('Active', 40);
        $disabled = $this->staff('Disabled', 40);

        $this->get(route('admin.staff.recycle_bin'))
            ->assertOk()
            ->assertDontSee($expired->staff_ref_num)
            ->assertDontSee($overdue->staff_ref_num)
            ->assertSee($recent->staff_ref_num);

        foreach ([$expired, $overdue] as $staff) {
            $this->assertDatabaseMissing('users', ['user_id' => $staff->user_id]);
            $this->assertDatabaseMissing('user_accounts', ['user_acc_id' => $staff->user_acc_id]);
            $this->assertDatabaseMissing('user_informations', ['user_info_id' => $staff->user_info_id]);
        }

        foreach ([$recent, $active, $disabled] as $staff) {
            $this->assertDatabaseHas('users', ['user_id' => $staff->user_id]);
        }
    }

    public function test_ajax_search_also_cleans_up_expired_staff(): void
    {
        $this->admin();
        $expired = $this->staff();
        $recent = $this->staff('Soft Delete', 25);

        $response = $this->postJson(route('admin.staff.searchArchives'), ['search' => $recent->staff_ref_num])
            ->assertOk()->assertJsonPath('count', 1);

        $this->assertStringContainsString($recent->staff_ref_num, $response->json('html'));
        $this->assertDatabaseMissing('users', ['user_id' => $expired->user_id]);
    }

    public function test_remaining_days_are_red_for_ten_or_fewer_days_on_both_render_paths(): void
    {
        $this->admin();
        $eleven = $this->staff('Soft Delete', 19);
        $ten = $this->staff('Soft Delete', 20);
        $one = $this->staff('Soft Delete', 29);

        $html = $this->get(route('admin.staff.recycle_bin'))->assertOk()->getContent();
        $ajax = $this->postJson(route('admin.staff.searchArchives'))->assertOk()->json('html');

        foreach ([$html, $ajax] as $markup) {
            $document = new \DOMDocument;
            @$document->loadHTML($markup);
            $xpath = new \DOMXPath($document);

            foreach ([[$eleven, 11, false], [$ten, 10, true], [$one, 1, true]] as [$staff, $days, $red]) {
                $cells = $xpath->query('//tr[td[contains(., "'.$staff->staff_ref_num.'")]]/td[4]');
                $this->assertSame(1, $cells->length);
                $this->assertSame($days.' days', trim($cells->item(0)->textContent));
                $this->assertSame($red, str_contains($cells->item(0)->getAttribute('class'), 'text-red-600'));
            }
        }
    }

    public function test_staff_are_retained_until_the_exact_thirty_day_expiry(): void
    {
        $this->admin();
        $staff = $this->staff();
        DB::table('users')->where('user_id', $staff->user_id)->update(['updated_at' => now()->subDays(30)->addSecond()]);

        $this->get(route('admin.staff.recycle_bin'))->assertOk()->assertSee($staff->staff_ref_num);
        $this->assertDatabaseHas('users', ['user_id' => $staff->user_id]);

        $this->travel(1)->seconds();

        $this->get(route('admin.staff.recycle_bin'))->assertOk()->assertDontSee($staff->staff_ref_num);
        $this->assertDatabaseMissing('users', ['user_id' => $staff->user_id]);
    }

    public function test_expired_staff_cannot_be_restored(): void
    {
        $this->admin();
        $expired = $this->staff();

        $this->postJson(route('admin.staff.unarchive'), ['user_id' => $expired->user_id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $this->assertDatabaseMissing('users', ['user_id' => $expired->user_id]);
    }

    public function test_unexpired_staff_can_be_restored_and_are_not_later_purged(): void
    {
        $this->admin();
        $recent = $this->staff('Soft Delete', 29);

        $this->postJson(route('admin.staff.unarchive'), ['user_id' => $recent->user_id])
            ->assertOk()->assertJsonPath('success', true);
        $this->travel(31)->days();
        $this->artisan('staff:purge-expired')->assertSuccessful();

        $this->assertDatabaseHas('users', ['user_id' => $recent->user_id, 'status' => 'Active']);
    }

    public function test_cleanup_preserves_ticket_and_audit_records(): void
    {
        $this->admin();
        $expired = $this->staff();
        $category = Category::factory()->create();
        $issue = Issue::factory()->create(['category_id' => $category->category_id]);
        $requester = Requester::factory()->create();
        $priority = PriorityLevel::factory()->create();
        $ticket = Ticket::factory()->create([
            'requester_id' => $requester->requester_id,
            'issue_id' => $issue->issue_id,
            'priority_level_id' => $priority->priority_level_id,
            'assigned_to' => $expired->user_id,
        ]);
        $references = [
            'ticket_assignments' => ['assignment_id', [
                'ticket_id' => $ticket->ticket_id, 'assigned_to' => $expired->user_id,
                'assigned_by' => $expired->user_id, 'assignment_type' => 'Initial Assignment',
                'created_at' => now(),
            ], ['assigned_to', 'assigned_by']],
            'ticket_status_history' => ['history_id', [
                'ticket_id' => $ticket->ticket_id, 'new_status' => 'Pending',
                'changed_by' => $expired->user_id, 'created_at' => now(),
            ], ['changed_by']],
            'ticket_comments' => ['comment_id', [
                'ticket_id' => $ticket->ticket_id, 'user_id' => $expired->user_id,
                'comment' => 'Keep this ticket comment', 'created_at' => now(), 'updated_at' => now(),
            ], ['user_id']],
            'ticket_attachments' => ['attachment_id', [
                'ticket_id' => $ticket->ticket_id, 'uploaded_by' => $expired->user_id,
                'file_name' => 'keep.txt', 'file_path' => 'tickets/keep.txt', 'created_at' => now(),
            ], ['uploaded_by']],
            'admin_transactions' => ['admin_transaction_id', [
                'admin_transaction_ref' => 'PURGE-TEST', 'handled_by' => $expired->user_id,
                'action_type' => 'New Staff Added', 'entity_type' => 'User',
                'entity_id' => $expired->user_id, 'created_at' => now(),
            ], ['handled_by']],
            'knowledge_base' => ['knowledge_id', [
                'category_id' => $category->category_id, 'knowledge_ref_num' => 'KB-PURGE-TEST',
                'knowledge_title' => 'Keep knowledge', 'knowledge_description' => 'Keep this article',
                'created_by' => $expired->user_id, 'updated_by' => $expired->user_id,
                'created_at' => now(), 'updated_at' => now(),
            ], ['created_by', 'updated_by']],
        ];
        $ids = [];

        foreach ($references as $table => [$primaryKey, $data]) {
            $ids[$table] = DB::table($table)->insertGetId($data, $primaryKey);
        }

        DB::table('notifications')->insert([
            'notification_ref_num' => 'NOTIF-PURGE', 'user_id' => $expired->user_id,
            'notification_message' => 'Private notification', 'created_at' => now(),
        ]);

        $this->artisan('staff:purge-expired')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['user_id' => $expired->user_id]);
        $this->assertDatabaseHas('tickets', ['ticket_id' => $ticket->ticket_id, 'assigned_to' => null]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $expired->user_id]);

        foreach ($references as $table => [$primaryKey, $data, $columns]) {
            $this->assertDatabaseHas($table, [$primaryKey => $ids[$table], ...array_fill_keys($columns, null)]);
        }
    }

    public function test_cleanup_command_is_idempotent_and_is_scheduled(): void
    {
        $expired = $this->staff();

        $this->artisan('staff:purge-expired')->assertSuccessful();
        $this->artisan('staff:purge-expired')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['user_id' => $expired->user_id]);
        $events = app(Schedule::class)->events();
        $this->assertTrue(collect($events)->contains(fn ($event) => str_contains($event->command ?? '', 'staff:purge-expired')));
    }

    public function test_active_staff_cannot_be_restored_through_the_recycle_bin(): void
    {
        $this->admin();
        $active = $this->staff('Active', 0);

        $this->postJson(route('admin.staff.unarchive'), ['user_id' => $active->user_id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    public function test_unauthorized_requests_cannot_trigger_cleanup(): void
    {
        $expired = $this->staff();

        $this->get(route('admin.staff.recycle_bin'))->assertUnauthorized();
        $this->postJson(route('admin.staff.searchArchives'))->assertUnauthorized();
        $this->session(['logged_in' => true, 'role' => 'staff', 'user_id' => $expired->user_id]);
        $this->get(route('admin.staff.recycle_bin'))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('users', ['user_id' => $expired->user_id]);
    }
}
