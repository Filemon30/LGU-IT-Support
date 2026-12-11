<?php

namespace App\Http\Controllers;

use App\Events\NewTicketSubmitted;
use App\Models\Barangay;
use App\Models\Category;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Office;
use App\Models\PriorityLevel;
use App\Models\Requester;
use App\Models\Ticket;
use App\Traits\SendsNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubmitRequestController extends Controller
{
    use SendsNotifications;

    public const FORM_OPTIONS_CACHE = 'public-ticket-form.options';

    /**
     * Show the submit request form.
     */
    public function showSubmitRequestForm()
    {
        $options = Cache::remember(self::FORM_OPTIONS_CACHE, 60, fn () => [
            'barangays' => Barangay::where('key_status', 'Active')->orderBy('barangay_name')
                ->get(['barangay_id', 'barangay_name']),
            'offices' => Office::where('status', 'Active')->orderBy('office_name')
                ->get(['office_id', 'office_name']),
            'divisions' => Division::where('status', 'Active')->where('key_status', 'Active')
                ->whereHas('office', fn ($query) => $query->where('status', 'Active'))
                ->orderBy('division_name')->get(['division_id', 'division_name', 'office_id']),
            'categories' => Category::where('status', 'Active')->orderBy('category_name')
                ->get(['category_id', 'category_name']),
            'issues' => Issue::where('status', 'Active')->orderBy('description')
                ->get(['issue_id', 'description', 'category_id']),
        ]);

        return view('submit_request', $options);
    }

    /**
     * Handle barangay ticket submission.
     */
    public function submitBarangay(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'barangay_id' => ['required', 'integer', Rule::exists('barangays', 'barangay_id')->where('key_status', 'Active')],
            'requesters_name' => 'required|string|max:250',
            'category_id' => ['required', 'integer', Rule::exists('categories', 'category_id')->where('status', 'Active')],
            'issue_id' => ['required', 'integer', Rule::exists('issues', 'issue_id')->where('category_id', $request->integer('category_id'))->where('status', 'Active')],
            'description' => 'required|string|max:10000',
            'secret_key' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $barangay = Barangay::findOrFail($request->barangay_id);

        if (strtolower($request->secret_key) !== strtolower($barangay->secret_key_hash)) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'secret_key' => ['Invalid Secret Key.'],
                ],
            ], 422);
        }

        $issue = Issue::with('category')->findOrFail($request->issue_id);
        $ticket = $this->createTicket($request, $issue, 'barangay_id', $barangay->barangay_id, 'Barangay');

        try {
            event(new NewTicketSubmitted(
                $ticket->ticket_ref_num,
                $barangay->barangay_name,
                'Barangay',
                $issue->category->category_name,
                $ticket->priority->priority_name ?? 'Medium',
                'Pending',
                $ticket->created_at->toDateTimeString()
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->notifyAllAdmins('New Ticket Submitted', 'Ticket '.$ticket->ticket_ref_num.' from Barangay - '.$barangay->barangay_name, null, route('admin.tickets.index', ['search' => $ticket->ticket_ref_num]));

        return response()->json([
            'success' => true,
            'message' => 'Ticket submitted successfully!',
            'ticket_ref_num' => $ticket->ticket_ref_num,
        ]);
    }

    /**
     * Handle office ticket submission.
     */
    public function submitOffice(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'division_id')->where('status', 'Active')->where('key_status', 'Active')],
            'requesters_name' => 'required|string|max:250',
            'category_id' => ['required', 'integer', Rule::exists('categories', 'category_id')->where('status', 'Active')],
            'issue_id' => ['required', 'integer', Rule::exists('issues', 'issue_id')->where('category_id', $request->integer('category_id'))->where('status', 'Active')],
            'description' => 'required|string|max:10000',
            'secret_key' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $division = Division::with('office')->findOrFail($request->division_id);

        if ($division->office?->status !== 'Active') {
            return response()->json(['success' => false, 'errors' => ['division_id' => ['This office is not accepting requests.']]], 422);
        }

        if (strtolower($request->secret_key) !== strtolower($division->secret_key_hash)) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'secret_key' => ['The secret key does not match this division.'],
                ],
            ], 422);
        }

        $issue = Issue::with('category')->findOrFail($request->issue_id);
        $ticket = $this->createTicket($request, $issue, 'division_id', $division->division_id, 'Office Division');

        $requesterName = $division->office->office_name.' - '.$division->division_name;

        try {
            event(new NewTicketSubmitted(
                $ticket->ticket_ref_num,
                $requesterName,
                'Office Division',
                $issue->category->category_name,
                $ticket->priority->priority_name ?? 'Medium',
                'Pending',
                $ticket->created_at->toDateTimeString()
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->notifyAllAdmins('New Ticket Submitted', 'Ticket '.$ticket->ticket_ref_num.' from Office - '.$requesterName, null, route('admin.tickets.index', ['search' => $ticket->ticket_ref_num]));

        return response()->json([
            'success' => true,
            'message' => 'Ticket submitted successfully!',
            'ticket_ref_num' => $ticket->ticket_ref_num,
        ]);
    }

    /**
     * Get divisions by office.
     */
    public function getDivisionsByOffice($officeId)
    {
        $divisions = Division::where('office_id', $officeId)
            ->where('status', 'Active')->where('key_status', 'Active')
            ->whereHas('office', fn ($query) => $query->where('status', 'Active'))
            ->orderBy('division_name')
            ->get(['division_id', 'division_name']);

        return response()->json($divisions);
    }

    /**
     * Get issues by category.
     */
    public function getIssuesByCategory($categoryId)
    {
        $issues = Issue::where('category_id', $categoryId)
            ->where('status', 'Active')
            ->orderBy('description')
            ->get(['issue_id', 'description']);

        return response()->json($issues);
    }

    /**
     * Check if a secret key is disabled.
     */
    public function checkKeyStatus(Request $request)
    {
        $type = $request->input('type');
        $secretKey = $request->input('secret_key');

        if (! $type || ! $secretKey) {
            return response()->json(['status' => 'active']);
        }

        if ($type === 'barangay') {
            $barangay = Barangay::find($request->input('barangay_id'));
            if (! $barangay) {
                return response()->json(['status' => 'active']);
            }
            if (strtolower($secretKey) !== strtolower($barangay->secret_key_hash)) {
                return response()->json(['status' => 'active']);
            }

            return response()->json(['status' => $barangay->key_status ?? 'Active']);
        } else {
            $division = Division::find($request->input('division_id'));
            if (! $division) {
                return response()->json(['status' => 'active']);
            }
            if (strtolower($secretKey) !== strtolower($division->secret_key_hash)) {
                return response()->json(['status' => 'active']);
            }

            return response()->json(['status' => $division->key_status ?? 'Active']);
        }
    }

    /**
     * Save the organization requester and immutable ticket name together.
     */
    private function createTicket(Request $request, Issue $issue, string $organizationKey, int $organizationId, string $type): Ticket
    {
        return DB::transaction(function () use ($request, $issue, $organizationKey, $organizationId, $type) {
            // Lock the organization to serialize requester creation for its unique key.
            $organization = $organizationKey === 'barangay_id'
                ? Barangay::lockForUpdate()->findOrFail($organizationId)
                : Division::lockForUpdate()->findOrFail($organizationId);
            abort_if($organization->key_status !== 'Active', 422, 'This secret key is disabled.');

            $requester = Requester::firstOrCreate([$organizationKey => $organizationId], [
                'requester_type' => $type, 'requesters_name' => $request->input('requesters_name'), 'status' => 'Active',
            ]);
            abort_if($requester->status !== 'Active', 422, 'This requester is disabled.');
            $requester->update(['requesters_name' => $request->input('requesters_name')]);

            $priority = $issue->default_priority_level_id ?? PriorityLevel::where('priority_name', 'Medium')->value('priority_level_id');
            abort_if($priority === null, 422, 'Please contact an administrator to configure an issue priority.');

            return Ticket::create([
                'ticket_ref_num' => $this->generateTicketRefNum(),
                'requester_id' => $requester->requester_id,
                'requesters_name' => $request->input('requesters_name'),
                'issue_id' => $issue->issue_id,
                'description' => $request->input('description'),
                'priority_level_id' => $priority,
                'ticket_status' => 'Pending',
            ]);
        });
    }

    /**
     * Generate unique ticket reference number.
     */
    private function generateTicketRefNum(): string
    {
        do {
            $refNum = 'TKT-'.date('Y').'-'.str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        } while (Ticket::where('ticket_ref_num', $refNum)->exists());

        return $refNum;
    }
}
