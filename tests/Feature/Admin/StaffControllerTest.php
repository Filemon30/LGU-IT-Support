<?php

namespace Tests\Feature\Admin;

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
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaffControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): User
    {
        $role = Role::factory()->admin()->create();

        $account = UserAccount::factory()->create([
            'email' => 'admin@biringancity.gov.ph',
            'password_hash' => Hash::make('password'),
        ]);

        $information = UserInformation::factory()->create();

        return User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $information->user_info_id,
            'user_acc_id' => $account->user_acc_id,
        ]);
    }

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

    private function actingAsAdmin(): void
    {
        $user = $this->createAdminUser();

        $this->session([
            'logged_in' => true,
            'user_id' => $user->user_id,
            'role' => 'admin',
            'user_name' => $user->information->first_name.' '.$user->information->last_name,
            'staff_ref_num' => $user->staff_ref_num,
        ]);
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

    private function createOfficeRequester(string $officeName, string $divisionName): Requester
    {
        $office = Office::factory()->create([
            'office_name' => $officeName,
        ]);

        $division = Division::factory()->create([
            'office_id' => $office->office_id,
            'division_name' => $divisionName,
        ]);

        return Requester::factory()->officeDivision()->create([
            'division_id' => $division->division_id,
        ]);
    }

    private function createTicket(
        ?User $assignee = null,
        string $status = 'Pending',
        string $priorityName = 'Medium',
        ?Requester $requester = null,
        ?Issue $issue = null,
        string $description = 'Test ticket description'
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
            'description' => $description,
        ]);
    }

    public function test_staff_information_lists_only_tickets_assigned_to_viewed_staff(): void
    {
        $this->actingAsAdmin();

        $staff = $this->createStaffUser();
        $otherStaff = $this->createStaffUser();

        $ownTicket = $this->createTicket($staff, 'Pending', 'Critical');
        $otherTicket = $this->createTicket($otherStaff, 'Confirmed', 'High');
        $unassignedTicket = $this->createTicket(null, 'Pending', 'Low');
        $softDeletedTicket = $this->createTicket($staff, 'Soft Delete', 'Medium');

        $response = $this->get('/admin/staff/staff_information?id='.$staff->user_id);

        $response->assertOk();
        $response->assertViewIs('admin.staff.staff_information');
        $response->assertViewHas('tickets', function ($tickets) use ($ownTicket) {
            return $tickets->count() === 1
                && $tickets->first()->ticket_ref_num === $ownTicket->ticket_ref_num;
        });

        $response->assertSee($ownTicket->ticket_ref_num);
        $response->assertDontSee($otherTicket->ticket_ref_num);
        $response->assertDontSee($unassignedTicket->ticket_ref_num);
        $response->assertDontSee($softDeletedTicket->ticket_ref_num);
    }

    public function test_staff_information_renders_ticket_row_and_modal_data(): void
    {
        $this->actingAsAdmin();

        $staff = $this->createStaffUser();

        $category = Category::factory()->create([
            'category_name' => 'Hardware',
        ]);

        $issue = Issue::factory()->create([
            'category_id' => $category->category_id,
            'description' => 'Printer is not responding',
        ]);

        $requester = $this->createBarangayRequester('Amihan');

        $ticket = $this->createTicket(
            $staff,
            'On Progress',
            'High',
            $requester,
            $issue,
            'Cannot print documents'
        );

        $response = $this->get('/admin/staff/staff_information?id='.$staff->user_id);

        $response->assertOk();
        $response->assertSee('Ticket Assigned');
        $response->assertSee('Barangay - Amihan');
        $response->assertSee('Hardware');
        $response->assertSee('High');
        $response->assertSee('Processing');
        $response->assertDontSee('On Progress');
        $response->assertSee($ticket->ticket_ref_num);
        $response->assertSee('ticket-information-modal');
        $response->assertSee('id="ticket-modal-ref"', false);
        $response->assertSee('id="ticket-modal-category"', false);
        $response->assertSee('id="ticket-modal-priority"', false);
        $response->assertSee('id="ticket-modal-status"', false);
        $response->assertSee('id="ticket-modal-issue"', false);
        $response->assertSee('id="ticket-modal-description"', false);
        $response->assertSee('data-ticket-ref="'.$ticket->ticket_ref_num.'"', false);
        $response->assertSee('data-requester="Barangay - Amihan"', false);
        $response->assertSee('data-category="Hardware"', false);
        $response->assertSee('data-priority="High"', false);
        $response->assertSee('data-status="Processing"', false);
        $response->assertSee('data-issue="Printer is not responding"', false);
        $response->assertSee('data-description="Cannot print documents"', false);
    }

    public function test_staff_information_maps_ticket_statuses_for_display(): void
    {
        $this->actingAsAdmin();

        $staff = $this->createStaffUser();

        $this->createTicket($staff, 'Pending', 'Low');
        $this->createTicket($staff, 'Confirmed', 'Medium');
        $this->createTicket($staff, 'On Progress', 'High');
        $this->createTicket($staff, 'Resolved', 'Critical');

        $response = $this->get('/admin/staff/staff_information?id='.$staff->user_id);

        $response->assertOk();
        $response->assertSee('Pending');
        $response->assertSee('Processing');
        $response->assertSee('Completed');
        $response->assertDontSee('Confirmed');
        $response->assertDontSee('On Progress');
        $response->assertDontSee('Resolved');
        $response->assertSee('data-status="Pending"', false);
        $response->assertSee('data-status="Processing"', false);
        $response->assertSee('data-status="Completed"', false);
        $this->assertSame(2, substr_count($response->getContent(), 'data-status="Pending"'));
    }

    public function test_staff_information_formats_office_requester(): void
    {
        $this->actingAsAdmin();

        $staff = $this->createStaffUser();

        $requester = $this->createOfficeRequester('City Hall', 'IT Division');

        $this->createTicket($staff, 'Pending', 'Medium', $requester);

        $response = $this->get('/admin/staff/staff_information?id='.$staff->user_id);

        $response->assertOk();
        $response->assertSee('Office (City Hall) - IT Division');
    }

    public function test_staff_information_orders_tickets_newest_first(): void
    {
        $this->actingAsAdmin();

        $staff = $this->createStaffUser();

        $olderTicket = $this->createTicket($staff, 'Pending', 'Low');
        $olderTicket->forceFill(['created_at' => now()->subDay()])->save();

        $newerTicket = $this->createTicket($staff, 'Confirmed', 'High');

        $response = $this->get('/admin/staff/staff_information?id='.$staff->user_id);

        $response->assertOk();
        $response->assertViewHas('tickets', function ($tickets) use ($newerTicket, $olderTicket) {
            return $tickets->count() === 2
                && $tickets->first()->ticket_ref_num === $newerTicket->ticket_ref_num
                && $tickets->last()->ticket_ref_num === $olderTicket->ticket_ref_num;
        });
    }

    public function test_staff_information_shows_empty_state_when_staff_has_no_tickets(): void
    {
        $this->actingAsAdmin();

        $staff = $this->createStaffUser();

        $response = $this->get('/admin/staff/staff_information?id='.$staff->user_id);

        $response->assertOk();
        $response->assertViewHas('tickets', function ($tickets) {
            return $tickets->isEmpty();
        });
        $response->assertSee('No tickets are assigned to this staff member.');
    }
}
