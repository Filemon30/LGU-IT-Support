<?php

namespace Tests\Feature\Client;

use App\Events\TicketStatusUpdated;
use App\Models\Barangay;
use App\Models\Category;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Office;
use App\Models\PriorityLevel;
use App\Models\Requester;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createStaffUser(): User
    {
        $role = Role::factory()->staff()->create();

        $account = UserAccount::factory()->create();

        $information = UserInformation::factory()->create();

        return User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $information->user_info_id,
            'user_acc_id' => $account->user_acc_id,
        ]);
    }

    public function test_ticket_search_spans_all_pages_and_excludes_other_staff_tickets(): void
    {
        $staff = $this->actingAsStaff();
        $other = $this->createStaffUser();
        $own = Ticket::factory()->confirmed()->create([
            'assigned_to' => $staff->getKey(),
            'ticket_ref_num' => 'TKT-FIND-OLD',
            'created_at' => now()->subDay(),
        ]);
        Ticket::factory()->count(50)->create($own->only(['requester_id', 'issue_id', 'priority_level_id', 'assigned_to']));
        Ticket::factory()->create([
            ...$own->only(['requester_id', 'issue_id', 'priority_level_id']),
            'assigned_to' => $other->getKey(),
            'ticket_ref_num' => 'TKT-FIND-OTHER',
        ]);

        $this->get('/tickets')->assertOk()->assertDontSee($own->ticket_ref_num);
        $this->get('/tickets?search=FIND', ['X-Ticket-Fragment' => 'list'])
            ->assertOk()->assertSee($own->ticket_ref_num)->assertDontSee('TKT-FIND-OTHER')
            ->assertDontSee('csrf-token');
    }

    private function actingAsStaff(?User $user = null): User
    {
        $user ??= $this->createStaffUser();
        $user->loadMissing('information');

        $this->signInAs($user);

        return $user;
    }

    private function createBarangayRequester(?string $barangayName = null): Requester
    {
        $barangay = Barangay::factory()->create(
            $barangayName === null ? [] : ['barangay_name' => $barangayName]
        );

        return Requester::factory()->barangay()->create([
            'barangay_id' => $barangay->barangay_id,
        ]);
    }

    private function createOfficeRequester(
        ?string $officeName = null,
        ?string $divisionName = null
    ): Requester {
        $office = Office::factory()->create(
            $officeName === null ? [] : ['office_name' => $officeName]
        );

        $division = Division::factory()->create(array_filter([
            'office_id' => $office->office_id,
            'division_name' => $divisionName,
        ], fn ($value) => $value !== null));

        return Requester::factory()->officeDivision()->create([
            'division_id' => $division->division_id,
        ]);
    }

    private function createTicket(
        ?User $assignee = null,
        string $status = 'Pending',
        string $priorityName = 'Medium',
        ?Requester $requester = null,
        ?Issue $issue = null
    ): Ticket {
        $requester ??= $this->createBarangayRequester();
        $issue ??= Issue::factory()->create();

        $priority = PriorityLevel::factory()->create([
            'priority_name' => $priorityName,
        ]);

        return Ticket::factory()->create([
            'requester_id' => $requester->requester_id,
            'issue_id' => $issue->issue_id,
            'priority_level_id' => $priority->priority_level_id,
            'assigned_to' => $assignee?->user_id,
            'ticket_status' => $status,
        ]);
    }

    public function test_staff_ticket_modal_includes_requester_name(): void
    {
        $staff = $this->actingAsStaff();
        $ticket = $this->createTicket($staff);
        $ticket->update(['requesters_name' => 'Ana Cruz']);

        $this->get('/tickets')
            ->assertOk()
            ->assertSee('data-requesters-name="Ana Cruz"', false)
            ->assertSee('Requester Name:')
            ->assertSee('id="ticket-modal-actions"', false)
            ->assertSee('data-modal-open="ticket-status-modal"', false)
            ->assertSee('On Progress')
            ->assertSee('On Hold')
            ->assertSee('Resolved');
    }

    public function test_staff_ticket_page_displays_confirmed_as_pending(): void
    {
        $staff = $this->actingAsStaff();
        $ticket = $this->createTicket($staff, 'Confirmed');

        $this->get('/tickets')
            ->assertOk()
            ->assertSee('data-status="Pending"', false)
            ->assertDontSee('data-status="Confirmed"', false);

        $this->assertSame('Confirmed', $ticket->fresh()->ticket_status);
    }

    public function test_staff_dashboard_counts_confirmed_as_pending(): void
    {
        $staff = $this->actingAsStaff();
        $ticket = $this->createTicket($staff, 'Confirmed');

        $this->get('/dashboard')
            ->assertOk()
            ->assertViewHas('statusBreakdown', fn ($items) => collect($items)->firstWhere('label', 'Pending')['count'] === 1
                && collect($items)->firstWhere('label', 'Confirmed') === null)
            ->assertDontSee('Confirmed');

        $this->assertSame('Confirmed', $ticket->fresh()->ticket_status);
    }

    public function test_staff_dashboard_counts_reassignment_as_pending_and_open(): void
    {
        $staff = $this->actingAsStaff();
        $this->createTicket($staff, 'Request Reassignment');

        $this->get('/dashboard')->assertOk()
            ->assertViewHas('openTickets', 1)
            ->assertViewHas('statusBreakdown', fn ($items) => collect($items)->firstWhere('label', 'Pending')['count'] === 1);
    }

    public function test_staff_dashboard_displays_on_hold_count(): void
    {
        $staff = $this->actingAsStaff();
        $this->createTicket($staff, 'On Hold');

        $this->get('/dashboard')->assertOk()
            ->assertViewHas('onHoldCount', 1)
            ->assertSee('On Hold')
            ->assertDontSee('Open Tickets');
    }

    public function test_staff_can_update_assigned_ticket_and_cannot_resolve_pending(): void
    {
        $staff = $this->actingAsStaff();
        $ticket = $this->createTicket($staff, 'Confirmed');
        Event::fake([TicketStatusUpdated::class]);
        $url = '/tickets/'.$ticket->ticket_id.'/status';

        $this->postJson($url, ['status' => 'Resolved'])->assertStatus(422);
        Event::assertNotDispatched(TicketStatusUpdated::class);
        $this->assertSame('Confirmed', $ticket->fresh()->ticket_status);
        $this->postJson($url, ['status' => 'On Progress'])->assertOk();
        Event::assertDispatched(TicketStatusUpdated::class, fn ($event) => $event->ticketId === $ticket->ticket_id && $event->status === 'On Progress');
        $this->postJson($url, ['status' => 'On Hold'])->assertOk();
        $this->postJson($url, ['status' => 'Resolved'])->assertOk();
        $this->assertNotNull($ticket->fresh()->resolved_at);
        $this->assertDatabaseHas('ticket_status_history', ['ticket_id' => $ticket->ticket_id, 'old_status' => 'On Hold', 'new_status' => 'Resolved', 'changed_by' => $staff->user_id]);
    }

    public function test_staff_cannot_update_another_users_ticket(): void
    {
        $this->actingAsStaff();
        $ticket = $this->createTicket(null, 'Confirmed');

        $this->postJson('/tickets/'.$ticket->ticket_id.'/status', ['status' => 'On Progress'])->assertNotFound();
        $this->assertSame('Confirmed', $ticket->fresh()->ticket_status);
    }

    public function test_staff_can_request_reassignment_with_a_reason(): void
    {
        $staff = $this->actingAsStaff();
        $ticket = $this->createTicket($staff, 'On Progress');
        Event::fake([TicketStatusUpdated::class]);

        $this->postJson('/tickets/'.$ticket->ticket_id.'/reassignment', ['reason' => 'Requires another specialist'])
            ->assertOk()->assertJsonPath('success', true);

        $this->assertSame('Request Reassignment', $ticket->fresh()->ticket_status);
        $this->assertSame($staff->user_id, $ticket->fresh()->assigned_to);
        $this->assertDatabaseHas('ticket_status_history', ['ticket_id' => $ticket->ticket_id, 'old_status' => 'On Progress', 'new_status' => 'Request Reassignment', 'changed_by' => $staff->user_id, 'remarks' => 'Requires another specialist']);
        Event::assertDispatched(TicketStatusUpdated::class);
        $this->postJson('/tickets/'.$ticket->ticket_id.'/reassignment', ['reason' => 'Repeated'])->assertStatus(422);
    }

    public function test_reassignment_requires_reason_and_assigned_staff(): void
    {
        $staff = $this->actingAsStaff();
        $ticket = $this->createTicket($staff, 'Confirmed');
        $other = $this->createTicket(null, 'Confirmed');

        $this->postJson('/tickets/'.$ticket->ticket_id.'/reassignment', ['reason' => ''])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson('/tickets/'.$other->ticket_id.'/reassignment', ['reason' => 'Please reassign'])->assertNotFound();
        $this->assertSame('Confirmed', $ticket->fresh()->ticket_status);
        $this->assertSame('Confirmed', $other->fresh()->ticket_status);
    }

    public function test_staff_can_access_dashboard(): void
    {
        $this->actingAsStaff();

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertViewIs('clients.dashboards.staff');
        $response->assertViewHas('totalTickets', 0);
        $response->assertSee('My Tickets');
        $response->assertSee('RECENT ASSIGNED TICKETS');
        $response->assertSee('No tickets are currently assigned to you.');
    }

    public function test_staff_profile_displays_session_details(): void
    {
        $staff = $this->actingAsStaff();

        $this->get('/profile')->assertOk()
            ->assertSee('My Profile')
            ->assertSee($staff->information->first_name.' '.$staff->information->last_name)
            ->assertSee($staff->staff_ref_num)
            ->assertSee('Not available')
            ->assertSee('Change Password')
            ->assertSee('name="current_password"', false)
            ->assertSee($staff->account->email);
    }

    public function test_staff_settings_and_history_pages_render(): void
    {
        $this->actingAsStaff();

        $this->get('/settings')->assertOk()->assertSee('Account settings');
        $this->get('/history')->assertOk()->assertSee('No ticket activity yet');
    }

    public function test_dashboard_only_includes_tickets_assigned_to_logged_in_staff(): void
    {
        $staff = $this->actingAsStaff();
        $otherStaff = $this->createStaffUser();

        $ownTicket = $this->createTicket($staff, 'Pending', 'Critical');
        $otherTicket = $this->createTicket($otherStaff, 'Confirmed', 'High');
        $unassignedTicket = $this->createTicket(null, 'Pending', 'Low');
        $softDeletedTicket = $this->createTicket($staff, 'Soft Delete', 'Medium');

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertViewHas('totalTickets', 1);
        $response->assertViewHas('openTickets', 1);
        $response->assertViewHas('criticalCount', 1);
        $response->assertViewHas('highCount', 0);
        $response->assertViewHas('recentTickets', function ($tickets) use ($ownTicket) {
            return $tickets->count() === 1
                && $tickets->first()['ticket_ref_num'] === $ownTicket->ticket_ref_num;
        });

        $response->assertSee($ownTicket->ticket_ref_num);
        $response->assertDontSee($otherTicket->ticket_ref_num);
        $response->assertDontSee($unassignedTicket->ticket_ref_num);
        $response->assertDontSee($softDeletedTicket->ticket_ref_num);
    }

    public function test_dashboard_displays_ticket_details(): void
    {
        $staff = $this->actingAsStaff();

        $category = Category::factory()->create([
            'category_name' => 'Hardware',
        ]);

        $issue = Issue::factory()->create([
            'category_id' => $category->category_id,
        ]);

        $barangayTicket = $this->createTicket(
            $staff,
            'On Progress',
            'Critical',
            $this->createBarangayRequester('Amihan'),
            $issue
        );

        $officeTicket = $this->createTicket(
            $staff,
            'Pending',
            'High',
            $this->createOfficeRequester('City Hall', 'IT Division'),
            $issue
        );

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee($barangayTicket->ticket_ref_num);
        $response->assertSee($officeTicket->ticket_ref_num);
        $response->assertSee('Barangay - Amihan');
        $response->assertSee('City Hall - IT Division');
        $response->assertSee('Hardware');
        $response->assertSee('Critical');
        $response->assertSee('High');
        $response->assertSee('On Progress');
        $response->assertSee('Pending');
    }

    public function test_dashboard_summarizes_assigned_ticket_counts(): void
    {
        $staff = $this->actingAsStaff();

        $this->createTicket($staff, 'Pending', 'Critical');
        $this->createTicket($staff, 'Confirmed', 'High');
        $this->createTicket($staff, 'On Progress', 'Medium');
        $this->createTicket($staff, 'Resolved', 'Low');
        $this->createTicket($staff, 'Cancelled', 'Low');

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertViewHas('totalTickets', 5);
        $response->assertViewHas('openTickets', 3);
        $response->assertViewHas('inProgressCount', 1);
        $response->assertViewHas('resolvedCount', 1);
        $response->assertViewHas('criticalCount', 1);
        $response->assertViewHas('highCount', 1);
        $response->assertViewHas('priorityBreakdown', function (array $items) {
            $counts = collect($items)->pluck('count', 'label');

            return $counts['Critical'] === 1
                && $counts['High'] === 1
                && $counts['Medium'] === 1
                && $counts['Low'] === 2;
        });
        $response->assertViewHas('statusBreakdown', function (array $items) {
            $counts = collect($items)->pluck('count', 'label');

            return $counts['Pending'] === 2
                && ! $counts->has('Confirmed')
                && $counts['On Progress'] === 1
                && $counts['Resolved'] === 1
                && $counts['Cancelled'] === 1;
        });
    }

    public function test_admin_is_redirected_from_client_dashboard(): void
    {
        $this->signInAs($this->createUserForRole('Admin'));

        $this->get('/dashboard')->assertRedirect(route('admin.history'));
    }

    public function test_guest_cannot_access_client_dashboard(): void
    {
        $this->get('/dashboard')->assertStatus(401);
    }
}
