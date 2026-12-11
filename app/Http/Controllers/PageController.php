<?php

namespace App\Http\Controllers;

use App\Events\TicketStatusUpdated;
use App\Models\AdminTransaction;
use App\Models\Barangay;
use App\Models\Office;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Traits\SendsNotifications;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PageController extends Controller
{
    use SendsNotifications;

    /**
     * Landing page.
     */
    public function home()
    {
        return view('landing_page');
    }

    /**
     * Client dashboard.
     */
    public function dashboard()
    {
        $userId = (int) session('user_id');

        $assignedTickets = Ticket::query()
            ->where('assigned_to', $userId)
            ->where('ticket_status', '!=', 'Soft Delete');

        $statusCounts = (clone $assignedTickets)
            ->select('ticket_status', DB::raw('count(*) as total'))
            ->groupBy('ticket_status')
            ->pluck('total', 'ticket_status');

        $priorityCounts = (clone $assignedTickets)
            ->join('priority_levels', 'tickets.priority_level_id', '=', 'priority_levels.priority_level_id')
            ->select('priority_levels.priority_name', DB::raw('count(*) as total'))
            ->groupBy('priority_levels.priority_name')
            ->pluck('total', 'priority_name');

        $pendingCount = (int) ($statusCounts['Pending'] ?? 0) + (int) ($statusCounts['Request Reassignment'] ?? 0);
        $confirmedCount = (int) ($statusCounts['Confirmed'] ?? 0);
        $inProgressCount = (int) ($statusCounts['On Progress'] ?? 0);
        $resolvedCount = (int) ($statusCounts['Resolved'] ?? 0);

        $totalTickets = (int) $statusCounts->sum();
        $openTickets = $pendingCount + $confirmedCount + $inProgressCount + (int) ($statusCounts['On Hold'] ?? 0);

        $priorityCount = fn (string $name): int => (int) ($priorityCounts[$name] ?? 0);

        $priorityBreakdown = [
            ['label' => 'Critical', 'count' => $priorityCount('Critical'), 'color' => '#dc2626'],
            ['label' => 'High', 'count' => $priorityCount('High'), 'color' => '#f97316'],
            ['label' => 'Medium', 'count' => $priorityCount('Medium'), 'color' => '#eab308'],
            ['label' => 'Low', 'count' => $priorityCount('Low'), 'color' => '#22c55e'],
        ];

        $statusBreakdown = [
            ['label' => 'Pending', 'count' => $pendingCount + $confirmedCount, 'color' => '#f97316'],
            ['label' => 'On Progress', 'count' => $inProgressCount, 'color' => '#eab308'],
            ['label' => 'On Hold', 'count' => (int) ($statusCounts['On Hold'] ?? 0), 'color' => '#f97316'],
            ['label' => 'Resolved', 'count' => $resolvedCount, 'color' => '#3b82f6'],
            ['label' => 'Cancelled', 'count' => (int) ($statusCounts['Cancelled'] ?? 0), 'color' => '#ef4444'],
        ];

        $recentTickets = (clone $assignedTickets)
            ->with([
                'requester.barangay',
                'requester.division.office',
                'issue.category',
                'priority',
            ])
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(fn (Ticket $ticket) => [
                'ticket_ref_num' => $ticket->ticket_ref_num,
                'requester_name' => $this->requesterName($ticket),
                'category_name' => $ticket->issue?->category?->category_name ?? 'Uncategorized',
                'priority_name' => $ticket->priority?->priority_name ?? 'Unspecified',
                'ticket_status' => $ticket->ticket_status,
                'created_at' => $ticket->created_at,
            ]);

        return $this->ajaxView('clients.dashboards.staff', [
            'totalTickets' => $totalTickets,
            'openTickets' => $openTickets,
            'onHoldCount' => (int) ($statusCounts['On Hold'] ?? 0),
            'inProgressCount' => $inProgressCount,
            'resolvedCount' => $resolvedCount,
            'criticalCount' => $priorityCount('Critical'),
            'highCount' => $priorityCount('High'),
            'priorityBreakdown' => $priorityBreakdown,
            'statusBreakdown' => $statusBreakdown,
            'recentTickets' => $recentTickets,
        ]);
    }

    /**
     * Client tickets.
     */
    public function tickets(Request $request)
    {
        $userId = (int) session('user_id');
        $search = trim((string) ($request->validate(['search' => 'nullable|string|max:200'])['search'] ?? ''));

        $query = Ticket::with([
            'requester.barangay',
            'requester.division.office',
            'issue.category',
            'priority',
        ])
            ->where('assigned_to', $userId)
            ->where('tickets.ticket_status', '!=', 'Soft Delete');

        if ($search !== '') {
            $this->searchAssignedTickets($query, $search);
        }

        $tickets = $query->latest('tickets.created_at')
            ->orderByDesc('tickets.ticket_id')
            ->paginate(50, ['tickets.*'])
            ->withQueryString()
            ->through(fn (Ticket $ticket) => [
                'ticket_ref_num' => $ticket->ticket_ref_num,
                'requester_name' => $this->requesterName($ticket),
                'requesters_name' => $ticket->requesters_name ?: '-',
                'ticket_id' => $ticket->ticket_id,
                'category_name' => $ticket->issue?->category?->category_name ?? 'Uncategorized',
                'priority_name' => $ticket->priority?->priority_name ?? 'Unspecified',
                'ticket_status' => $ticket->ticket_status,
                'issue_description' => $ticket->issue?->description ?? '-',
                'description' => $ticket->description ?? '-',
                'created_at' => $ticket->created_at,
            ]);

        if ($request->header('X-Ticket-Fragment') === 'list') {
            return response()->view('clients.tickets.list', compact('tickets'))
                ->header('Cache-Control', 'private, no-store');
        }

        return $this->ajaxView('clients.tickets.index', compact('tickets'));
    }

    private function searchAssignedTickets(Builder $tickets, string $search): void
    {
        $concat = fn (array $parts) => DB::getDriverName() === 'sqlite'
            ? '('.implode(' || ', $parts).')'
            : 'CONCAT('.implode(', ', $parts).')';
        $barangay = $concat(["'Barangay - '", "COALESCE(barangays.barangay_name, 'Unknown')"]);
        $office = $concat(['offices.office_name', "' - '", 'divisions.division_name']);
        $requester = "CASE WHEN requesters.requester_type = 'Barangay' THEN {$barangay}
            ELSE COALESCE({$office}, offices.office_name, divisions.division_name, 'Unknown requester') END";
        $searchText = $concat([
            'tickets.ticket_ref_num', "' '", $requester, "' '",
            "COALESCE(categories.category_name, 'Uncategorized')", "' '",
            "COALESCE(priority_levels.priority_name, 'Unspecified')", "' '",
            "CASE WHEN tickets.ticket_status = 'Confirmed' THEN 'Pending' ELSE tickets.ticket_status END",
        ]);
        $literal = strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']);

        $tickets->leftJoin('requesters', 'requesters.requester_id', '=', 'tickets.requester_id')
            ->leftJoin('barangays', 'barangays.barangay_id', '=', 'requesters.barangay_id')
            ->leftJoin('divisions', 'divisions.division_id', '=', 'requesters.division_id')
            ->leftJoin('offices', 'offices.office_id', '=', 'divisions.office_id')
            ->leftJoin('issues', 'issues.issue_id', '=', 'tickets.issue_id')
            ->leftJoin('categories', 'categories.category_id', '=', 'issues.category_id')
            ->leftJoin('priority_levels', 'priority_levels.priority_level_id', '=', 'tickets.priority_level_id')
            ->whereRaw("LOWER({$searchText}) LIKE ? ESCAPE '!'", ['%'.$literal.'%']);
    }

    public function updateTicketStatus(Request $request, int $ticket)
    {
        $validated = $request->validate(['status' => 'required|in:On Progress,On Hold,Resolved']);

        [$response, $changed] = DB::transaction(function () use ($ticket, $validated) {
            $record = Ticket::where('assigned_to', session('user_id'))->lockForUpdate()->findOrFail($ticket);
            $oldStatus = $record->ticket_status;
            if (! in_array($oldStatus, ['Pending', 'Confirmed', 'On Progress', 'On Hold'], true)) {
                return [response()->json(['message' => 'This ticket cannot be updated.'], 422), false];
            }
            if ($validated['status'] === 'Resolved' && in_array($oldStatus, ['Pending', 'Confirmed'], true)) {
                return [response()->json(['message' => 'Start work before resolving this ticket.'], 422), false];
            }
            if ($oldStatus !== $validated['status']) {
                $record->update(['ticket_status' => $validated['status'], 'resolved_at' => $validated['status'] === 'Resolved' ? now() : null]);
                TicketStatusHistory::create(['ticket_id' => $record->ticket_id, 'old_status' => $oldStatus, 'new_status' => $validated['status'], 'changed_by' => session('user_id')]);
            }

            return [response()->json(['success' => true, 'message' => 'Ticket status updated successfully.']), $oldStatus !== $validated['status']];
        });

        if ($changed) {
            try {
                event(new TicketStatusUpdated($ticket, $validated['status']));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }

    public function requestReassignment(Request $request, int $ticket)
    {
        $validated = $request->validate(['reason' => 'required|string|max:500']);

        $record = DB::transaction(function () use ($ticket, $validated) {
            $record = Ticket::where('assigned_to', session('user_id'))->lockForUpdate()->findOrFail($ticket);
            if (! in_array($record->ticket_status, ['Pending', 'Confirmed', 'On Progress', 'On Hold'], true)) {
                abort(422, 'This ticket cannot be submitted for reassignment.');
            }

            $oldStatus = $record->ticket_status;
            $record->update(['ticket_status' => 'Request Reassignment']);
            TicketStatusHistory::create([
                'ticket_id' => $record->ticket_id,
                'old_status' => $oldStatus,
                'new_status' => 'Request Reassignment',
                'changed_by' => session('user_id'),
                'remarks' => $validated['reason'],
            ]);

            return $record;
        });

        try {
            event(new TicketStatusUpdated($record->ticket_id, $record->ticket_status));
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->notifyAllAdmins('Reassignment Requested', 'Reassignment requested for ticket '.$record->ticket_ref_num.'.', null, route('admin.tickets.index', ['search' => $record->ticket_ref_num]));

        return response()->json(['success' => true, 'message' => 'Reassignment requested successfully.']);
    }

    /**
     * Client profile.
     */
    public function profile()
    {
        $user = User::with(['information', 'account', 'role'])->findOrFail(session('user_id'));

        return $this->ajaxView('clients.profile.index', compact('user'));
    }

    /**
     * Client settings.
     */
    public function settings()
    {
        return $this->ajaxView('clients.settings.index', ['systemSettings' => SystemSetting::current()]);
    }

    /**
     * Client history.
     */
    public function history()
    {
        $history = TicketStatusHistory::with(['ticket', 'changer.information'])
            ->whereHas('ticket', fn ($query) => $query->where('assigned_to', session('user_id'))->where('ticket_status', '!=', 'Soft Delete'))
            ->latest('created_at')->orderByDesc('history_id')->paginate(20)->withQueryString();

        return $this->ajaxView('clients.history.index', ['history' => $history, 'systemSettings' => SystemSetting::current()]);
    }

    /**
     * Admin dashboard.
     */
    public function adminDashboard()
    {
        return $this->ajaxView('admin.dashboard.index');
    }

    /**
     * Admin tickets.
     */
    public function adminTickets()
    {
        return $this->ajaxView('admin.tickets.index');
    }

    public function adminTicketDashboard()
    {
        return $this->ajaxView('admin.tickets.dashboard');
    }

    /**
     * Admin profile.
     */
    public function adminProfile()
    {
        $user = User::with(['information', 'account', 'role'])->findOrFail(session('user_id'));

        return $this->ajaxView('admin.profile.index', compact('user'));
    }

    /**
     * Admin settings.
     */
    public function adminSettings()
    {
        return $this->ajaxView('admin.settings.index', ['systemSettings' => SystemSetting::current()]);
    }

    /**
     * Admin history.
     */
    public function adminHistory(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:200',
            'action' => 'nullable|string|max:100',
            'date' => 'nullable|date_format:Y-m-d',
        ]);
        $systemSettings = SystemSetting::current();
        $storageTimezone = config('app.timezone');
        $today = now($systemSettings->timezone)->startOfDay()->setTimezone($storageTimezone);
        $tomorrow = $today->copy()->addDay();
        $query = AdminTransaction::with('handler.information');
        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($query) use ($search) {
                $query->where('description', 'like', $search)->orWhere('admin_transaction_ref', 'like', $search)
                    ->orWhereHas('handler.information', fn ($info) => $info->where('first_name', 'like', $search)->orWhere('last_name', 'like', $search));
            });
        }
        if (! empty($filters['action'])) {
            $query->where('action_type', $filters['action']);
        }
        if (! empty($filters['date'])) {
            $start = Carbon::parse($filters['date'], $systemSettings->timezone)->startOfDay()->setTimezone($storageTimezone);
            $query->where('created_at', '>=', $start)->where('created_at', '<', $start->copy()->addDay());
        }
        $activities = $query->latest('created_at')->orderByDesc('admin_transaction_id')->paginate(20)->withQueryString();
        $totalActivities = AdminTransaction::count();
        $todayActivities = AdminTransaction::where('created_at', '>=', $today)->where('created_at', '<', $tomorrow)->count();
        $activeUsers = AdminTransaction::distinct()->count('handled_by');
        $actions = AdminTransaction::distinct()->orderBy('action_type')->pluck('action_type');

        return $this->ajaxView('admin.history.index', compact('activities', 'totalActivities', 'todayActivities', 'activeUsers', 'actions', 'systemSettings'));
    }

    /**
     * Admin staff.
     */
    public function staff()
    {
        $staff = User::with(['role', 'information'])
            ->whereIn('status', ['Active', 'Disabled'])
            ->orderBy('user_id')
            ->get();

        $totalStaff = $staff->count();
        $activeStaff = $staff->where('status', 'Active')->count();
        $deactivatedStaff = $staff->where('status', 'Disabled')->count();

        $roles = Role::all();

        $barangays = Barangay::where('key_status', 'Active')->get();

        // Match StaffController's validation on both MySQL enums and SQLite strings.
        $genderOptions = ['Male', 'Female', 'Other'];

        return $this->ajaxView('admin.staff.index', compact('staff', 'totalStaff', 'activeStaff', 'deactivatedStaff', 'roles', 'genderOptions', 'barangays'));
    }

    /**
     * Admin barangays.
     */
    public function barangays()
    {
        $barangays = Barangay::orderBy('barangay_id')->get();

        return $this->ajaxView('admin.barangays.index', compact('barangays'));
    }

    /**
     * Admin Offices.
     */
    public function offices()
    {
        $offices = Office::withCount('divisions')->orderBy('office_id')->get();

        return $this->ajaxView('admin.offices.index', compact('offices'));
    }

    /**
     * Admin services.
     */
    public function services()
    {
        return $this->ajaxView('admin.services.index');
    }

    /**
     * Admin reports.
     */
    public function reports()
    {
        return $this->ajaxView('admin.reports.index');
    }

    /**
     * 404 fallback.
     */
    public function notFound()
    {
        return response()->view(
            'error.404',
            [],
            404
        );
    }

    /**
     * Resolve a readable requester label for a ticket.
     */
    private function requesterName(Ticket $ticket): string
    {
        $requester = $ticket->requester;

        if ($requester === null) {
            return 'Unknown requester';
        }

        if ($requester->requester_type === 'Barangay') {
            return 'Barangay - '.($requester->barangay?->barangay_name ?? 'Unknown');
        }

        $name = collect([
            $requester->division?->office?->office_name,
            $requester->division?->division_name,
        ])->filter()->implode(' - ');

        return $name !== '' ? $name : 'Unknown requester';
    }

    /**
     * Render a view, returning only the content section
     * for AJAX requests.
     */
    protected function ajaxView(string $view, array $data = [])
    {
        if (
            request()->ajax() ||
            request()->header('X-Requested-With') === 'XMLHttpRequest'
        ) {

            return response(
                view($view, $data)
                    ->renderSections()['content'] ?? ''
            );
        }

        return view($view, $data);
    }
}
