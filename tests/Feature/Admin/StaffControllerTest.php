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
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[DataProvider('staffBirthdates')]
    public function test_information_step_enforces_the_minimum_staff_age(?string $birthdate, bool $allowed): void
    {
        $this->travelTo(today()->setDate(2026, 12, 9)->setTime(12, 0));
        $this->actingAsAdmin();

        $response = $this->postJson(route('admin.staff.validateStep'), [
            ...$this->newStaffData($birthdate),
            'step' => 'info',
        ]);

        if ($allowed) {
            $response->assertOk()->assertJsonPath('success', true);
        } else {
            $response->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors('birthdate');
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_accounts', 1);
        $this->assertDatabaseCount('user_informations', 1);
    }

    #[DataProvider('staffBirthdates')]
    public function test_staff_creation_enforces_the_minimum_age(?string $birthdate, bool $allowed): void
    {
        $this->travelTo(today()->setDate(2026, 12, 9)->setTime(12, 0));
        $this->actingAsAdmin();

        $response = $this->postJson(route('admin.staff.store'), $this->newStaffData($birthdate));

        if ($allowed) {
            $response->assertOk()->assertJsonPath('success', true);

            $staff = User::findOrFail($response->json('staff.user_id'));
            $this->assertSame($birthdate, $staff->information->birth_date->toDateString());
            $this->assertSame('newstaff@biringancity.gov.ph', $staff->account->email);
        } else {
            $response->assertUnprocessable()
                ->assertJsonPath('success', false)
                ->assertJsonValidationErrors('birthdate');
            $this->assertDatabaseMissing('user_accounts', ['email' => 'newstaff@biringancity.gov.ph']);
            $this->assertDatabaseCount('admin_transactions', 0);
            $this->assertDatabaseCount('notifications', 0);
        }

        $expectedCount = $allowed ? 2 : 1;
        $this->assertDatabaseCount('users', $expectedCount);
        $this->assertDatabaseCount('user_accounts', $expectedCount);
        $this->assertDatabaseCount('user_informations', $expectedCount);
    }

    public static function staffBirthdates(): array
    {
        return [
            'eighteenth birthday today' => ['2008-12-09', true],
            'older than eighteen' => ['1990-06-15', true],
            'eighteenth birthday tomorrow' => ['2008-12-10', false],
            'seventeen years old' => ['2009-12-09', false],
            'born today' => ['2026-12-09', false],
            'future birthdate' => ['2027-01-01', false],
            'invalid birthdate' => ['not-a-date', false],
            'missing birthdate' => [null, false],
        ];
    }

    public function test_underage_staff_receive_a_clear_validation_message(): void
    {
        $this->travelTo(today()->setDate(2026, 12, 9)->setTime(12, 0));
        $this->actingAsAdmin();

        $this->postJson(route('admin.staff.validateStep'), [
            ...$this->newStaffData('2008-12-10'),
            'step' => 'info',
        ])->assertJsonPath('errors.birthdate.0', 'Staff must be at least 18 years old.');

        $this->from(route('admin.staff'))->post(route('admin.staff.store'), $this->newStaffData('2008-12-10'))
            ->assertRedirect(route('admin.staff'))
            ->assertSessionHasErrors(['birthdate' => 'Staff must be at least 18 years old.']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_new_staff_birthdate_picker_limits_dates_to_eighteen_years_ago(): void
    {
        $this->travelTo(today()->setDate(2026, 12, 9)->setTime(12, 0));
        $this->actingAsAdmin();

        $response = $this->get(route('admin.staff'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $inputs = (new \DOMXPath($document))->query('//input[@name="birthdate" and @type="date"]');

        $this->assertSame(1, $inputs->length);
        $this->assertSame('2008-12-09', $inputs->item(0)->getAttribute('max'));
    }

    public function test_guests_and_non_admins_cannot_add_staff(): void
    {
        $data = $this->newStaffData('1990-06-15');

        foreach (['admin.staff.validateStep', 'admin.staff.store'] as $route) {
            $this->postJson(route($route), [...$data, 'step' => 'info'])->assertUnauthorized();
        }

        $this->session(['logged_in' => true, 'role' => 'staff', 'user_id' => 1]);

        foreach (['admin.staff.validateStep', 'admin.staff.store'] as $route) {
            $this->postJson(route($route), [...$data, 'step' => 'info'])->assertRedirect(route('dashboard'));
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_new_staff_form_offers_optional_suffix_choices(): void
    {
        $this->actingAsAdmin();

        $response = $this->get(route('admin.staff'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $options = (new \DOMXPath($document))->query(
            '//details[input[@name="suffix"]]//button[@data-dropdown-option]'
        );
        $values = [];

        foreach ($options as $option) {
            $values[] = $option->getAttribute('data-value');
        }

        $this->assertSame(['', 'Jr.', 'Sr.', 'II', 'III', 'IV', 'V'], $values);
    }

    #[DataProvider('staffSuffixes')]
    public function test_new_staff_can_be_saved_with_an_optional_suffix(?string $suffix): void
    {
        $this->actingAsAdmin();
        $data = [...$this->newStaffData('1990-06-15'), 'suffix' => $suffix];

        $this->postJson(route('admin.staff.validateStep'), [...$data, 'step' => 'info'])
            ->assertOk()->assertJsonPath('success', true);

        $response = $this->postJson(route('admin.staff.store'), $data)
            ->assertOk()->assertJsonPath('success', true);

        $staff = User::findOrFail($response->json('staff.user_id'));
        $this->assertSame($suffix, $staff->information->suffix);
    }

    public static function staffSuffixes(): array
    {
        return array_map(fn ($suffix) => [$suffix], [null, 'Jr.', 'Sr.', 'II', 'III', 'IV', 'V']);
    }

    #[DataProvider('invalidStaffContacts')]
    public function test_staff_contact_requires_exactly_eleven_digits_in_both_steps(mixed $contact): void
    {
        $this->actingAsAdmin();
        $data = [...$this->newStaffData('1990-06-15'), 'contact' => $contact];

        foreach (['admin.staff.validateStep', 'admin.staff.store'] as $route) {
            $this->postJson(route($route), [...$data, 'step' => 'info'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('contact')
                ->assertJsonPath('success', false);
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_accounts', 1);
        $this->assertDatabaseCount('user_informations', 1);
    }

    public static function invalidStaffContacts(): array
    {
        return [
            'too short' => ['0912345678'],
            'too long' => ['091234567890'],
            'letters' => ['0912345678a'],
            'spaces' => ['09123 45678'],
            'punctuation' => ['09123-45678'],
            'international prefix' => ['+639123456789'],
            'numeric JSON value' => [91234567890],
            'missing' => [null],
        ];
    }

    public function test_staff_contact_is_saved_as_text_with_its_leading_zero(): void
    {
        $this->actingAsAdmin();
        $response = $this->postJson(route('admin.staff.store'), $this->newStaffData('1990-06-15'))
            ->assertOk()->assertJsonPath('staff.contact_number', '09123456789');

        $staff = User::findOrFail($response->json('staff.user_id'));
        $this->assertSame('09123456789', $staff->information->getRawOriginal('contact_number'));
        $this->assertContains(
            Schema::getColumnType('user_informations', 'contact_number'),
            ['varchar', 'string']
        );
    }

    public function test_new_staff_contact_input_limits_length_without_becoming_numeric_storage(): void
    {
        $this->actingAsAdmin();
        $response = $this->get(route('admin.staff'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $inputs = (new \DOMXPath($document))->query('//div[@id="info-staff-modal"]//input[@name="contact"]');

        $this->assertSame(1, $inputs->length);
        $this->assertSame('text', $inputs->item(0)->getAttribute('type'));
        $this->assertSame('numeric', $inputs->item(0)->getAttribute('inputmode'));
        $this->assertSame('11', $inputs->item(0)->getAttribute('minlength'));
        $this->assertSame('11', $inputs->item(0)->getAttribute('maxlength'));
        $this->assertSame('[0-9]{11}', $inputs->item(0)->getAttribute('pattern'));
    }

    private function newStaffData(?string $birthdate): array
    {
        $role = Role::firstOrCreate(['role_name' => 'Staff']);

        return [
            'last' => 'Dela Cruz',
            'first' => 'Juan',
            'middle' => null,
            'suffix' => null,
            'birthdate' => $birthdate,
            'gender' => 'Male',
            'contact' => '09123456789',
            'barangay' => 'Amihan',
            'city' => 'Biringan City',
            'province' => 'Encantadia',
            'role_id' => $role->role_id,
            'email' => 'newstaff@biringancity.gov.ph',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }
}
