<?php

namespace Tests\Feature\Admin;

use App\Events\TicketAssigned;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TicketControllerTest extends TestCase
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

    private function actingAsAdmin(): User
    {
        $user = $this->createAdminUser();

        $this->signInAs($user);

        return $user;
    }

    public function test_ticket_page_includes_requester_name_for_modal(): void
    {
        $this->actingAsAdmin();
        Ticket::factory()->create(['requesters_name' => 'Maria Santos']);

        $this->get('/admin/tickets')
            ->assertOk()
            ->assertSee('data-requesters-name="Maria Santos"', false)
            ->assertSee('Requester Name:');
    }

    public function test_filters_page_rows_but_global_selection_covers_every_matching_ticket(): void
    {
        $this->actingAsAdmin();
        $first = Ticket::factory()->resolved()->create();
        $rest = Ticket::factory()->count(50)->resolved()->create(
            $first->only(['requester_id', 'issue_id', 'priority_level_id'])
        );
        $last = $rest->last();
        $filters = ['status' => 'Resolved'];

        $this->postJson(route('admin.tickets.filter'), $filters)
            ->assertOk()->assertJsonPath('page', 1)->assertJsonPath('lastPage', 2)
            ->assertDontSee($last->ticket_ref_num);
        $this->postJson(route('admin.tickets.filter'), [...$filters, 'page' => 2])
            ->assertOk()->assertJsonPath('page', 2)->assertSee($last->ticket_ref_num);
        $this->postJson(route('admin.tickets.filter'), [...$filters, 'selection' => true])
            ->assertOk()->assertJsonCount(51, 'selection')
            ->assertJsonPath('selection.'.$last->ticket_id, 'Resolved');
    }

    public function test_assigning_ticket_notifies_only_the_selected_staff_member(): void
    {
        Event::fake([TicketAssigned::class]);

        $admin = $this->actingAsAdmin();
        $staff = $this->createStaffUser();
        $otherStaff = $this->createStaffUser();

        $ticket = Ticket::factory()->create();

        $response = $this->postJson('/admin/tickets/assign', [
            'ticket_id' => $ticket->ticket_id,
            'assigned_to' => $staff->user_id,
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'message' => 'Ticket assigned successfully.',
        ]);

        $ticket->refresh();

        $this->assertSame($staff->user_id, $ticket->assigned_to);
        $this->assertSame('Confirmed', $ticket->ticket_status);

        $notification = Notification::where('user_id', $staff->user_id)->first();

        $this->assertNotNull($notification);
        $this->assertSame('Ticket Assigned', $notification->notification_title);
        $this->assertSame(
            'Ticket '.$ticket->ticket_ref_num.' has been assigned to you.',
            $notification->notification_message
        );
        $this->assertSame(route('dashboard'), $notification->target_url);
        $this->assertSame('Unread', $notification->notification_status);

        $this->assertSame(0, Notification::where('user_id', $otherStaff->user_id)->count());
        $this->assertSame(0, Notification::where('user_id', $admin->user_id)->count());

        Event::assertDispatched(TicketAssigned::class, function (TicketAssigned $event) use ($ticket, $staff) {
            return $event->ticketId === $ticket->ticket_id
                && $event->ticketRefNum === $ticket->ticket_ref_num
                && $event->assignedName === $staff->information->first_name.' '.$staff->information->last_name
                && $event->ticketStatus === 'Confirmed';
        });
    }

    public function test_filtered_rows_keep_status_and_modal_data_for_realtime_refresh(): void
    {
        $this->actingAsAdmin();

        $ticket = Ticket::factory()->create([
            'requesters_name' => 'Maria Santos',
            'description' => 'Printer is offline',
        ]);

        $response = $this->postJson('/admin/tickets/filter', []);

        $response->assertOk()->assertJsonPath('success', true);

        $html = $response->json('html');

        $this->assertStringContainsString('data-ticket-status="Pending"', $html);
        $this->assertStringContainsString('data-requesters-name="Maria Santos"', $html);
        $this->assertStringContainsString('data-description="Printer is offline"', $html);
        $this->assertStringContainsString("deleteSingleTicket({$ticket->ticket_id}, 'Pending')", $html);
    }

    public function test_non_admin_cannot_assign_tickets(): void
    {
        $staff = $this->createStaffUser();
        $otherStaff = $this->createStaffUser();

        $this->signInAs($staff);

        $ticket = Ticket::factory()->create();

        $response = $this->postJson('/admin/tickets/assign', [
            'ticket_id' => $ticket->ticket_id,
            'assigned_to' => $otherStaff->user_id,
        ]);

        $response->assertRedirect(route('dashboard'));

        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertSame(0, Notification::where('user_id', $otherStaff->user_id)->count());
    }
}
