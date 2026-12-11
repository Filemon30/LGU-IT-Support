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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportsControllerTest extends TestCase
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

    private function actingAsAdmin(): void
    {
        $user = $this->createAdminUser();

        $this->signInAs($user);
    }

    private function createTicket(
        string $categoryName,
        string $status,
        string $createdAt,
        ?string $resolvedAt = null
    ): Ticket {
        $category = Category::factory()->create(['category_name' => $categoryName]);
        $issue = Issue::factory()->create(['category_id' => $category->category_id]);
        $priority = PriorityLevel::factory()->create();
        $requester = Requester::factory()->create();

        $ticket = Ticket::factory()->create([
            'requester_id' => $requester->requester_id,
            'issue_id' => $issue->issue_id,
            'priority_level_id' => $priority->priority_level_id,
            'ticket_status' => $status,
            'resolved_at' => $resolvedAt,
        ]);

        $ticket->forceFill(['created_at' => $createdAt])->save();

        return $ticket;
    }

    public function test_admin_can_access_reports_page(): void
    {
        $this->actingAsAdmin();

        $response = $this->get('/admin/reports');

        $response->assertOk();
        $response->assertSee('Report Filters');
        $response->assertSee('Ticket Volume');
        $response->assertSee('Export CSV');
        $response->assertViewHas('summary');
    }

    public function test_reports_apply_date_and_category_filters(): void
    {
        $this->actingAsAdmin();

        $this->createTicket(
            'Hardware',
            'Resolved',
            '2026-11-05 10:00:00',
            '2026-11-05 12:30:00'
        );

        $this->createTicket('Software', 'Pending', '2026-11-06 09:00:00');

        $response = $this->get('/admin/reports?date_from=2026-11-01&date_to=2026-11-30&category=Hardware');

        $response->assertOk();
        $response->assertViewHas('summary', function (array $summary) {
            return $summary['total'] === 1
                && $summary['resolved'] === 1
                && $summary['resolution_rate'] === 100.0;
        });
        $response->assertViewHas('categoryBreakdown', function (array $rows) {
            return count($rows) === 1 && $rows[0]['category'] === 'Hardware';
        });
        $response->assertSee('Hardware');
    }

    public function test_export_returns_filtered_csv(): void
    {
        $this->actingAsAdmin();

        $ticket = $this->createTicket(
            'Network',
            'Resolved',
            '2026-11-05 10:00:00',
            '2026-11-05 12:30:00'
        );

        $response = $this->get('/admin/reports/export?date_from=2026-11-01&date_to=2026-11-30');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString('Ticket Reference', $content);
        $this->assertStringContainsString($ticket->ticket_ref_num, $content);
        $this->assertStringContainsString('Network', $content);
    }

    public function test_cached_summary_is_refreshed_after_ticket_changes(): void
    {
        $this->actingAsAdmin();
        $ticket = $this->createTicket('Hardware', 'Pending', '2026-11-05 10:00:00');
        $url = '/admin/reports?date_from=&date_to=';

        $this->get($url)->assertOk()->assertViewHas('summary.open', 1);
        $this->get($url)->assertOk()->assertViewHas('summary.open', 1);

        $ticket->update(['ticket_status' => 'Resolved', 'resolved_at' => '2026-11-05 11:00:00']);

        $this->get($url)->assertOk()->assertViewHas('summary.open', 0)->assertViewHas('summary.resolved', 1);
    }

    public function test_guest_cannot_access_reports(): void
    {
        $this->get('/admin/reports')->assertStatus(401);
    }

    public function test_non_admin_is_redirected_from_reports(): void
    {
        $this->signInAs($this->createUserForRole('Staff'));

        $this->get('/admin/reports')->assertRedirect(route('dashboard'));
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $this->actingAsAdmin();

        $response = $this->from('/admin/reports')->get('/admin/reports?date_from=2026-11-10&date_to=2026-11-01');

        $response->assertRedirect('/admin/reports');
        $response->assertSessionHasErrors('date_to');
    }
}
