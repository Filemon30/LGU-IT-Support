<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\PriorityLevel;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    private const STATUSES = [
        'Pending',
        'Confirmed',
        'On Progress',
        'Resolved',
        'Cancelled',
    ];

    private const PRIORITY_COLORS = [
        'Critical' => '#dc2626',
        'High' => '#f97316',
        'Medium' => '#eab308',
        'Low' => '#22c55e',
    ];

    /**
     * Admin reports.
     */
    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $report = $this->buildReport($filters);

        $categories = Category::orderBy('category_name')
            ->pluck('category_name', 'category_name')
            ->all();

        $priorities = PriorityLevel::orderBy('priority_level_id')
            ->pluck('priority_name', 'priority_name')
            ->all();

        return $this->ajaxView('admin.reports.index', array_merge($report, [
            'filters' => $filters,
            'categories' => $categories,
            'priorities' => $priorities,
            'exportUrl' => $this->exportUrl($filters),
        ]));
    }

    /**
     * Export the filtered report as a CSV file.
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $tickets = $this->filteredQuery($filters)
            ->with([
                'requester.barangay',
                'requester.division.office',
                'issue.category',
                'priority',
                'assignee.information',
            ])
            ->orderBy('created_at')
            ->get();

        $filename = 'ticket-report-'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($tickets) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Ticket Reference',
                'Requester',
                'Requester Type',
                'Category',
                'Issue',
                'Priority',
                'Status',
                'Assigned Staff',
                'Date Submitted',
                'Date Resolved',
                'Resolution Time (hours)',
            ]);

            foreach ($tickets as $ticket) {
                $resolutionMinutes = ($ticket->resolved_at && $ticket->created_at)
                    ? abs($ticket->created_at->diffInMinutes($ticket->resolved_at))
                    : null;

                fputcsv($handle, [
                    $this->csvValue($ticket->ticket_ref_num),
                    $this->csvValue($this->requesterName($ticket)),
                    $this->csvValue($ticket->requester?->requester_type),
                    $this->csvValue($ticket->issue?->category?->category_name),
                    $this->csvValue($ticket->issue?->description),
                    $this->csvValue($ticket->priority?->priority_name),
                    $this->csvValue($ticket->ticket_status),
                    $this->csvValue($this->assigneeName($ticket)),
                    $this->csvValue($ticket->created_at?->setTimezone('Asia/Manila')->format('Y-m-d h:i A')),
                    $this->csvValue($ticket->resolved_at?->setTimezone('Asia/Manila')->format('Y-m-d h:i A')),
                    $resolutionMinutes !== null ? round($resolutionMinutes / 60, 2) : '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Validate the report filters and apply sensible defaults.
     */
    private function filters(Request $request): array
    {
        $rules = [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'category' => ['nullable', 'string', 'max:150'],
            'priority' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'requester_type' => ['nullable', 'in:Barangay,Office Division'],
        ];

        if ($request->filled('date_from')) {
            $rules['date_to'][] = 'after_or_equal:date_from';
        }

        $validated = $request->validate($rules);

        return [
            'date_from' => $request->has('date_from')
                ? ($validated['date_from'] ?? null)
                : now()->startOfMonth()->toDateString(),
            'date_to' => $request->has('date_to')
                ? ($validated['date_to'] ?? null)
                : now()->toDateString(),
            'category' => $validated['category'] ?? null,
            'priority' => $validated['priority'] ?? null,
            'status' => $validated['status'] ?? null,
            'requester_type' => $validated['requester_type'] ?? null,
        ];
    }

    /**
     * Build all report data for the selected filters.
     */
    private function buildReport(array $filters): array
    {
        $tickets = $this->filteredQuery($filters)
            ->with([
                'requester.barangay',
                'requester.division.office',
                'issue.category',
                'priority',
                'assignee.information',
            ])
            ->orderBy('created_at')
            ->get();

        $total = $tickets->count();
        $resolvedTickets = $tickets->where('ticket_status', 'Resolved');
        $resolved = $resolvedTickets->count();
        $open = $tickets->whereIn('ticket_status', ['Pending', 'Confirmed', 'On Progress'])->count();
        $cancelled = $tickets->where('ticket_status', 'Cancelled')->count();

        $averageResolutionMinutes = $resolvedTickets
            ->filter(fn (Ticket $ticket) => $ticket->resolved_at !== null)
            ->avg(fn (Ticket $ticket) => abs($ticket->created_at->diffInMinutes($ticket->resolved_at)));

        return [
            'summary' => [
                'total' => $total,
                'resolved' => $resolved,
                'open' => $open,
                'cancelled' => $cancelled,
                'resolution_rate' => $total > 0 ? round(($resolved / $total) * 100, 1) : 0,
                'average_resolution' => $this->formatDuration($averageResolutionMinutes),
            ],
            'statusBreakdown' => $this->statusBreakdown($tickets),
            'categoryBreakdown' => $this->categoryBreakdown($tickets),
            'priorityBreakdown' => $this->priorityBreakdown($tickets),
            'staffBreakdown' => $this->staffBreakdown($tickets),
            'volumeChart' => $this->volumeChart($tickets, $filters),
        ];
    }

    /**
     * Base query shared by the page and the CSV export.
     */
    private function filteredQuery(array $filters)
    {
        return Ticket::query()
            ->where('ticket_status', '!=', 'Soft Delete')
            ->when($filters['date_from'], fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'], fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->when($filters['category'], fn ($query, $category) => $query->whereHas(
                'issue.category',
                fn ($categoryQuery) => $categoryQuery->where('category_name', $category)
            ))
            ->when($filters['priority'], fn ($query, $priority) => $query->whereHas(
                'priority',
                fn ($priorityQuery) => $priorityQuery->where('priority_name', $priority)
            ))
            ->when($filters['status'], fn ($query, $status) => $query->where('ticket_status', $status))
            ->when($filters['requester_type'], fn ($query, $type) => $query->whereHas(
                'requester',
                fn ($requesterQuery) => $requesterQuery->where('requester_type', $type)
            ));
    }

    /**
     * Status totals for the distribution chart.
     */
    private function statusBreakdown($tickets): array
    {
        return collect(self::STATUSES)
            ->map(fn (string $status) => [
                'label' => $status,
                'count' => $tickets->where('ticket_status', $status)->count(),
            ])
            ->values()
            ->all();
    }

    /**
     * Totals and resolution rate per issue category.
     */
    private function categoryBreakdown($tickets): array
    {
        return $tickets
            ->groupBy(fn (Ticket $ticket) => $ticket->issue?->category?->category_name ?: 'Uncategorized')
            ->map(function ($group, string $category) {
                $total = $group->count();
                $resolved = $group->where('ticket_status', 'Resolved')->count();

                return [
                    'category' => $category,
                    'total' => $total,
                    'resolved' => $resolved,
                    'open' => $group->whereIn('ticket_status', ['Pending', 'Confirmed', 'On Progress'])->count(),
                    'cancelled' => $group->where('ticket_status', 'Cancelled')->count(),
                    'resolution_rate' => $total > 0 ? round(($resolved / $total) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    /**
     * Priority totals, kept in urgency order.
     */
    private function priorityBreakdown($tickets): array
    {
        $order = array_flip(array_keys(self::PRIORITY_COLORS));

        return $tickets
            ->groupBy(fn (Ticket $ticket) => $ticket->priority?->priority_name ?: 'Unspecified')
            ->map(fn ($group, string $priority) => [
                'label' => $priority,
                'count' => $group->count(),
                'color' => self::PRIORITY_COLORS[$priority] ?? '#6b7280',
            ])
            ->sortBy(fn (array $item) => $order[$item['label']] ?? 99)
            ->values()
            ->all();
    }

    /**
     * Assigned ticket totals and resolution performance per staff member.
     */
    private function staffBreakdown($tickets): array
    {
        return $tickets
            ->filter(fn (Ticket $ticket) => $ticket->assignee !== null)
            ->groupBy('assigned_to')
            ->map(function ($group) {
                $resolvedTickets = $group->where('ticket_status', 'Resolved');
                $total = $group->count();
                $resolved = $resolvedTickets->count();

                $averageResolutionMinutes = $resolvedTickets
                    ->filter(fn (Ticket $ticket) => $ticket->resolved_at !== null)
                    ->avg(fn (Ticket $ticket) => abs($ticket->created_at->diffInMinutes($ticket->resolved_at)));

                return [
                    'staff' => $this->assigneeName($group->first()),
                    'total' => $total,
                    'resolved' => $resolved,
                    'open' => $group->whereIn('ticket_status', ['Pending', 'Confirmed', 'On Progress'])->count(),
                    'resolution_rate' => $total > 0 ? round(($resolved / $total) * 100, 1) : 0,
                    'average_resolution' => $this->formatDuration($averageResolutionMinutes),
                ];
            })
            ->sortByDesc('resolved')
            ->values()
            ->all();
    }

    /**
     * Submitted vs. resolved counts for the volume trend chart.
     */
    private function volumeChart($tickets, array $filters): array
    {
        $earliest = $tickets->sortBy('created_at')->first()?->created_at;
        $latest = $tickets->sortByDesc('created_at')->first()?->created_at;

        $from = $filters['date_from']
            ? Carbon::parse($filters['date_from'])->startOfDay()
            : ($earliest?->copy()->startOfDay() ?? now()->subDays(29)->startOfDay());

        $to = $filters['date_to']
            ? Carbon::parse($filters['date_to'])->endOfDay()
            : ($latest?->copy()->endOfDay() ?? now()->endOfDay());

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $monthly = $from->diffInDays($to) > 62;
        $keyFormat = $monthly ? 'Y-m' : 'Y-m-d';
        $labelFormat = $monthly ? 'M Y' : 'M j';

        $submitted = $tickets
            ->groupBy(fn (Ticket $ticket) => $ticket->created_at->format($keyFormat))
            ->map->count();

        $resolved = $tickets
            ->filter(fn (Ticket $ticket) => $ticket->ticket_status === 'Resolved' && $ticket->resolved_at !== null)
            ->groupBy(fn (Ticket $ticket) => $ticket->resolved_at->format($keyFormat))
            ->map->count();

        $labels = [];
        $submittedData = [];
        $resolvedData = [];

        $cursor = $monthly ? $from->copy()->startOfMonth() : $from->copy();
        $end = $to->copy();

        while ($cursor->lte($end)) {
            $key = $cursor->format($keyFormat);

            $labels[] = $cursor->format($labelFormat);
            $submittedData[] = (int) ($submitted[$key] ?? 0);
            $resolvedData[] = (int) ($resolved[$key] ?? 0);

            if ($monthly) {
                $cursor->addMonth();
            } else {
                $cursor->addDay();
            }
        }

        return [
            'labels' => $labels,
            'submitted' => $submittedData,
            'resolved' => $resolvedData,
        ];
    }

    /**
     * Build the export URL while preserving the current filters.
     */
    private function exportUrl(array $filters): string
    {
        $query = array_filter([
            'category' => $filters['category'],
            'priority' => $filters['priority'],
            'status' => $filters['status'],
            'requester_type' => $filters['requester_type'],
        ], fn ($value) => $value !== null && $value !== '');

        $query['date_from'] = $filters['date_from'] ?? '';
        $query['date_to'] = $filters['date_to'] ?? '';

        return route('admin.reports.export', $query);
    }

    /**
     * Resolve a readable requester label.
     */
    private function requesterName(Ticket $ticket): string
    {
        $requester = $ticket->requester;

        if ($requester === null) {
            return '-';
        }

        if ($requester->requester_type === 'Barangay') {
            return 'Barangay - '.($requester->barangay?->barangay_name ?? '-');
        }

        return 'Office ('.($requester->division?->office?->office_name ?? '-').') - '
            .($requester->division?->division_name ?? '-');
    }

    /**
     * Resolve a readable assignee label.
     */
    private function assigneeName(Ticket $ticket): string
    {
        $information = $ticket->assignee?->information;

        if ($information === null) {
            return 'Unassigned';
        }

        $name = trim(($information->first_name ?? '').' '.($information->last_name ?? ''));

        return $name !== '' ? $name : 'Assigned Staff';
    }

    /**
     * Format a minute duration for display.
     */
    private function formatDuration(?float $minutes): string
    {
        if ($minutes === null || $minutes <= 0) {
            return '-';
        }

        if ($minutes < 60) {
            return round($minutes).'m';
        }

        $hours = $minutes / 60;

        if ($hours < 24) {
            return round($hours, 1).'h';
        }

        return round($hours / 24, 1).'d';
    }

    /**
     * Prevent spreadsheet formula injection in exported values.
     */
    private function csvValue(mixed $value): string
    {
        $value = (string) ($value ?? '');

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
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
