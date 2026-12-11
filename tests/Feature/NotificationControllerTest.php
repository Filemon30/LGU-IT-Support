<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAccount;
use App\Models\UserInformation;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createStaffUser(): User
    {
        $role = Role::factory()->staff()->create();

        $account = UserAccount::factory()->create([
            'email' => 'staff@biringancity.gov.ph',
            'password_hash' => Hash::make('password'),
        ]);

        $info = UserInformation::factory()->create();

        return User::factory()->active()->create([
            'role_id' => $role->role_id,
            'user_info_id' => $info->user_info_id,
            'user_acc_id' => $account->user_acc_id,
        ]);
    }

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

    private function createSecondAdminUser(): User
    {
        $role = Role::factory()->admin()->create();

        $account = UserAccount::factory()->create([
            'email' => 'admin2@biringancity.gov.ph',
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

        $this->signInAs($user);

        return $user;
    }

    private function actingAsStaff(): User
    {
        $user = $this->createStaffUser();

        $this->signInAs($user);

        return $user;
    }

    public function test_mark_notification_as_read(): void
    {
        $user = $this->actingAsAdmin();

        $notification = Notification::factory()->unread()->create([
            'user_id' => $user->user_id,
        ]);

        $response = $this->postJson("/admin/notifications/{$notification->notification_id}/read");

        $response->assertJson([
            'success' => true,
        ]);

        $notification->refresh();
        $this->assertEquals('Read', $notification->notification_status);
    }

    public function test_mark_all_notifications_as_read(): void
    {
        $user = $this->actingAsAdmin();

        Notification::factory()->unread()->count(3)->create([
            'user_id' => $user->user_id,
        ]);

        $response = $this->postJson('/admin/notifications/read-all');

        $response->assertJson([
            'success' => true,
        ]);

        $unreadCount = Notification::where('user_id', $user->user_id)
            ->where('notification_status', 'Unread')
            ->count();

        $this->assertEquals(0, $unreadCount);
    }

    public function test_get_unread_count(): void
    {
        $user = $this->actingAsAdmin();

        Notification::factory()->unread()->count(3)->create([
            'user_id' => $user->user_id,
        ]);

        Notification::factory()->read()->count(2)->create([
            'user_id' => $user->user_id,
        ]);

        $response = $this->getJson('/admin/notifications/unread-count');

        $response->assertJson([
            'success' => true,
            'unread_count' => 3,
        ]);
    }

    public function test_mark_own_notification_only(): void
    {
        $userA = $this->actingAsAdmin();

        $userB = $this->createSecondAdminUser();

        $notification = Notification::factory()->unread()->create([
            'user_id' => $userB->user_id,
        ]);

        $response = $this->postJson("/admin/notifications/{$notification->notification_id}/read");

        $response->assertStatus(404);
    }

    public function test_notifications_index_returns_json(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/admin/notifications/unread-count');

        $response->assertJsonStructure([
            'success',
            'unread_count',
        ]);
    }

    public function test_notification_broadcasts_on_admin_channel(): void
    {
        $event = new NotificationCreated(0, 'Title', 'Message', 'NOTIF-0000000001');

        $this->assertSame('private-admin.notifications', $event->broadcastOn()[0]->name);
    }

    public function test_notification_broadcasts_on_user_channel(): void
    {
        $event = new NotificationCreated(42, 'Title', 'Message', 'NOTIF-0000000002');

        $this->assertSame('private-notifications.42', $event->broadcastOn()[0]->name);
    }

    public function test_broadcasts_can_use_the_dedicated_worker_queue(): void
    {
        Queue::fake();
        config(['broadcasting.queue_events' => true]);

        event(new NotificationCreated(42, 'Title', 'Message', 'NOTIF-0000000002'));

        Queue::assertPushedOn('broadcasts', BroadcastEvent::class);
    }

    public function test_admin_layout_listens_to_admin_and_own_notification_channels(): void
    {
        $this->actingAsAdmin();

        $response = $this->get('/admin/dashboard');

        $response->assertOk();
        $response->assertSee("Echo.private('admin.notifications')", false);
        $response->assertSee("Echo.private('notifications.' + currentUserId)", false);
    }

    public function test_staff_layout_listens_to_own_notification_channel_only(): void
    {
        $this->actingAsStaff();

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee("Echo.private('notifications.' + currentUserId)", false);
        $response->assertDontSee("Echo.private('admin.notifications')", false);
    }

    public function test_private_channel_authorization_uses_the_current_session_role_and_account(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        require base_path('routes/channels.php');

        $endpoint = route('session.broadcasting.auth');
        $this->postJson($endpoint, ['socket_id' => '1.2', 'channel_name' => 'private-tickets'])->assertUnauthorized();

        $staff = $this->actingAsStaff();
        $this->postJson($endpoint, ['socket_id' => '1.2', 'channel_name' => 'private-tickets'])
            ->assertOk()->assertJsonStructure(['auth']);
        $this->postJson($endpoint, ['socket_id' => '1.2', 'channel_name' => 'private-notifications.'.$staff->getKey()])
            ->assertOk()->assertJsonStructure(['auth']);
        $this->postJson($endpoint, ['socket_id' => '1.2', 'channel_name' => 'private-admin.notifications'])->assertForbidden();
        $this->postJson($endpoint, ['socket_id' => '1.2', 'channel_name' => 'private-notifications.'.($staff->getKey() + 1)])->assertForbidden();
    }

    public function test_mark_as_read_sets_read_at(): void
    {
        $user = $this->actingAsAdmin();

        $notification = Notification::factory()->unread()->create([
            'user_id' => $user->user_id,
        ]);

        $this->assertNull($notification->read_at);

        $response = $this->postJson("/admin/notifications/{$notification->notification_id}/read");

        $response->assertJson(['success' => true]);

        $notification->refresh();
        $this->assertNotNull($notification->read_at);
    }
}
