<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Admin dashboard.
     */
    public function index()
    {
        $statusCounts = Ticket::where('ticket_status', '!=', 'Soft Delete')
            ->select('ticket_status', DB::raw('count(*) as total'))
            ->groupBy('ticket_status')
            ->pluck('total', 'ticket_status');

        $totalTickets = (int) $statusCounts->sum();
        $pendingCount = (int) ($statusCounts['Pending'] ?? 0) + (int) ($statusCounts['Request Reassignment'] ?? 0);
        $confirmedCount = (int) ($statusCounts['Confirmed'] ?? 0);
        $inProgressCount = (int) ($statusCounts['On Progress'] ?? 0);
        $cancelledCount = (int) ($statusCounts['Cancelled'] ?? 0);
        $unassignedCount = Ticket::whereNull('assigned_to')
            ->whereNotIn('ticket_status', ['Cancelled', 'Resolved', 'Soft Delete'])
            ->count();

        $priorityCounts = Ticket::query()
            ->join('priority_levels', 'tickets.priority_level_id', '=', 'priority_levels.priority_level_id')
            ->where('tickets.ticket_status', '!=', 'Soft Delete')
            ->select('priority_levels.priority_name', DB::raw('count(*) as total'))
            ->groupBy('priority_levels.priority_name')
            ->pluck('total', 'priority_name');

        $criticalCount = (int) ($priorityCounts['Critical'] ?? 0);
        $highCount = (int) ($priorityCounts['High'] ?? 0);
        $mediumCount = (int) ($priorityCounts['Medium'] ?? 0);
        $lowCount = (int) ($priorityCounts['Low'] ?? 0);

        $oneHourAgo = now()->subHour();

        $recentTickets = Ticket::with(['requester.barangay', 'requester.division.office', 'issue.category', 'priority'])
            ->where('ticket_status', '!=', 'Soft Delete')
            ->where('created_at', '>=', $oneHourAgo)
            ->latest('created_at')
            ->limit(10)
            ->get()
            ->map(function ($ticket) {
                $requesterType = $ticket->requester->requester_type ?? 'Unknown';
                $requesterName = 'Unknown';
                if ($requesterType === 'Barangay' && $ticket->requester->barangay) {
                    $requesterName = $ticket->requester->barangay->barangay_name;
                } elseif ($ticket->requester->division) {
                    $officeName = $ticket->requester->division->office->office_name ?? '';
                    $divName = $ticket->requester->division->division_name ?? '';
                    $requesterName = $officeName.' - '.$divName;
                }

                return [
                    'ticket_ref_num' => $ticket->ticket_ref_num,
                    'requester_name' => $requesterName,
                    'category_name' => $ticket->issue->category->category_name ?? '-',
                    'ticket_status' => $ticket->ticket_status,
                    'created_at' => $ticket->created_at,
                ];
            });

        $reassignmentRequests = Ticket::with(['assignee.information', 'statusHistory' => fn ($query) => $query->where('new_status', 'Request Reassignment')->orderByDesc('history_id')])
            ->where('ticket_status', 'Request Reassignment')
            ->latest('updated_at')
            ->limit(10)
            ->get()
            ->map(function ($ticket) {
                $assigneeName = 'Unassigned';
                if ($ticket->assignee && $ticket->assignee->information) {
                    $info = $ticket->assignee->information;
                    $assigneeName = $info->last_name.', '.$info->first_name;
                }

                return [
                    'ticket_ref_num' => $ticket->ticket_ref_num,
                    'assignee_name' => $assigneeName,
                    'ticket_status' => $ticket->ticket_status,
                    'reason' => $ticket->statusHistory->first()?->remarks ?: '-',
                    'created_at' => $ticket->statusHistory->first()?->created_at ?? $ticket->updated_at,
                ];
            });

        return $this->ajaxView('admin.dashboard.index', compact(
            'totalTickets',
            'pendingCount',
            'confirmedCount',
            'inProgressCount',
            'cancelledCount',
            'unassignedCount',
            'criticalCount',
            'highCount',
            'mediumCount',
            'lowCount',
            'recentTickets',
            'reassignmentRequests',
        ));
    }

    /**
     * Admin ticket dashboard.
     */
    public function ticketDashboard()
    {
        $dashboardDate = now()->startOfDay();
        $nextDay = $dashboardDate->copy()->addDay();

        $statusCounts = Ticket::whereNotIn('ticket_status', ['Cancelled', 'Soft Delete'])
            ->where('tickets.created_at', '>=', $dashboardDate)
            ->where('tickets.created_at', '<', $nextDay)
            ->select('ticket_status', DB::raw('count(*) as total'))
            ->groupBy('ticket_status')
            ->pluck('total', 'ticket_status');

        $totalTickets = (int) $statusCounts->sum();
        $pendingCount = (int) ($statusCounts['Pending'] ?? 0) + (int) ($statusCounts['Request Reassignment'] ?? 0);
        $confirmedCount = (int) ($statusCounts['Confirmed'] ?? 0);
        $inProgressCount = (int) ($statusCounts['On Progress'] ?? 0);
        $resolvedCount = (int) ($statusCounts['Resolved'] ?? 0);
        $onHoldCount = (int) ($statusCounts['On Hold'] ?? 0);
        $unassignedCount = Ticket::whereNull('assigned_to')
            ->where('tickets.created_at', '>=', $dashboardDate)
            ->where('tickets.created_at', '<', $nextDay)
            ->whereNotIn('ticket_status', ['Cancelled', 'Resolved', 'Soft Delete'])
            ->count();

        $priorityCounts = Ticket::query()
            ->join('priority_levels', 'tickets.priority_level_id', '=', 'priority_levels.priority_level_id')
            ->where('tickets.created_at', '>=', $dashboardDate)
            ->where('tickets.created_at', '<', $nextDay)
            ->whereNotIn('tickets.ticket_status', ['Cancelled', 'Soft Delete'])
            ->select('priority_levels.priority_name', DB::raw('count(*) as total'))
            ->groupBy('priority_levels.priority_name')
            ->pluck('total', 'priority_name');

        $criticalCount = (int) ($priorityCounts['Critical'] ?? 0);
        $highCount = (int) ($priorityCounts['High'] ?? 0);
        $mediumCount = (int) ($priorityCounts['Medium'] ?? 0);
        $lowCount = (int) ($priorityCounts['Low'] ?? 0);

        $categoryStatuses = [
            'Hardware' => [],
            'Software' => [],
            'Network' => [],
            'Others' => [],
        ];

        $categoryRows = Ticket::whereNotIn('tickets.ticket_status', ['Cancelled', 'Soft Delete'])
            ->where('tickets.created_at', '>=', $dashboardDate)
            ->where('tickets.created_at', '<', $nextDay)
            ->join('issues', 'tickets.issue_id', '=', 'issues.issue_id')
            ->join('categories', 'issues.category_id', '=', 'categories.category_id')
            ->select(
                'categories.category_name',
                'tickets.ticket_status',
                DB::raw('count(*) as total')
            )
            ->groupBy('categories.category_name', 'tickets.ticket_status')
            ->get();

        foreach ($categoryRows as $row) {
            if (! array_key_exists($row->category_name, $categoryStatuses)) {
                continue;
            }

            $status = $row->ticket_status === 'Request Reassignment' ? 'Pending' : $row->ticket_status;
            $categoryStatuses[$row->category_name][$status] = ($categoryStatuses[$row->category_name][$status] ?? 0) + (int) $row->total;
        }

        $hardwareStatuses = $categoryStatuses['Hardware'];
        $softwareStatuses = $categoryStatuses['Software'];
        $networkStatuses = $categoryStatuses['Network'];
        $othersStatuses = $categoryStatuses['Others'];

        $hwTotal = array_sum($hardwareStatuses);
        $swTotal = array_sum($softwareStatuses);
        $netTotal = array_sum($networkStatuses);
        $othersTotal = array_sum($othersStatuses);

        return $this->ajaxView('admin.tickets.ticket_dashboard', compact(
            'dashboardDate',
            'totalTickets',
            'pendingCount',
            'confirmedCount',
            'inProgressCount',
            'resolvedCount',
            'onHoldCount',
            'unassignedCount',
            'criticalCount',
            'highCount',
            'mediumCount',
            'lowCount',
            'hwTotal',
            'swTotal',
            'netTotal',
            'othersTotal',
            'hardwareStatuses',
            'softwareStatuses',
            'networkStatuses',
            'othersStatuses',
        ));
    }

    public function pollNewTickets(Request $request)
    {
        $lastCheck = $request->input('last_check');

        $tickets = Ticket::with(['requester.division.office', 'issue.category', 'priority'])
            ->where('created_at', '>', $lastCheck)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($ticket) {
                $requesterType = $ticket->requester->requester_type ?? 'Unknown';
                $requesterName = 'Unknown';
                if ($requesterType === 'Barangay' && $ticket->requester->barangay) {
                    $requesterName = $ticket->requester->barangay->barangay_name;
                } elseif ($ticket->requester->division) {
                    $requesterName = $ticket->requester->division->office->office_name.' - '.$ticket->requester->division->division_name;
                }

                return [
                    'ticket_ref_num' => $ticket->ticket_ref_num,
                    'requester_name' => $requesterName,
                    'requester_type' => $requesterType,
                    'category_name' => $ticket->issue->category->category_name ?? '-',
                    'priority_name' => $ticket->priority->priority_name ?? '-',
                    'ticket_status' => $ticket->ticket_status,
                    'created_at' => $ticket->created_at->toDateTimeString(),
                ];
            });

        return response()->json([
            'tickets' => $tickets,
            'last_check' => now()->toDateTimeString(),
        ]);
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
