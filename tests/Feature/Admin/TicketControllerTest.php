<?php

namespace Tests\Feature\Admin;

use App\Models\Notification;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->session([
            'logged_in' => true,
            'user_id' => $user->user_id,
            'role' => 'admin',
            'user_name' => $user->information->first_name.' '.$user->information->last_name,
            'staff_ref_num' => $user->staff_ref_num,
        ]);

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

    public function test_assigning_ticket_notifies_only_the_selected_staff_member(): void
    {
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
    }

    public function test_non_admin_cannot_assign_tickets(): void
    {
        $staff = $this->createStaffUser();
        $otherStaff = $this->createStaffUser();

        $this->session([
            'logged_in' => true,
            'user_id' => $staff->user_id,
            'role' => 'staff',
            'user_name' => $staff->information->first_name.' '.$staff->information->last_name,
            'staff_ref_num' => $staff->staff_ref_num,
        ]);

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
