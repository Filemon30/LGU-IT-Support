<?php

namespace App\Http\Controllers\Admin;

use App\Events\TicketAssigned;
use App\Events\TicketCancelled;
use App\Events\TicketSoftDeleted;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketAssignment;
use App\Models\TicketStatusHistory;
use App\Models\User;
use App\Traits\LogsTransactions;
use App\Traits\SendsNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketController extends Controller
{
    use LogsTransactions, SendsNotifications;

    private const PAGE_SIZE = 50;

    public function index(Request $request)
    {
        $tickets = $this->ticketList($request)->paginate(self::PAGE_SIZE)->withQueryString();

        $staff = User::with(['information'])
            ->where('status', 'Active')
            ->whereHas('role', function ($q) {
                $q->where('role_name', 'Staff');
            })
            ->get();

        return view('admin.tickets.index', compact('tickets', 'staff'));
    }

    public function assign(Request $request)
    {
        $request->validate([
            'ticket_id' => 'required|integer|exists:tickets,ticket_id',
            'assigned_to' => 'required|integer|exists:users,user_id',
        ]);

        [$ticket, $assignee, $changed] = DB::transaction(function () use ($request) {
            $ticket = Ticket::lockForUpdate()->findOrFail($request->ticket_id);
            if (in_array($ticket->ticket_status, ['Resolved', 'Cancelled', 'Soft Delete'], true)) {
                throw ValidationException::withMessages(['ticket_id' => 'Closed tickets cannot be assigned.']);
            }
            $assignee = User::with('information')->where('status', 'Active')
                ->whereHas('role', fn ($query) => $query->where('role_name', 'Staff'))
                ->lockForUpdate()->find($request->assigned_to);
            if (! $assignee) {
                throw ValidationException::withMessages(['assigned_to' => 'Choose an active staff member.']);
            }
            if ((int) $ticket->assigned_to === (int) $assignee->user_id && $ticket->ticket_status !== 'Request Reassignment') {
                return [$ticket, $assignee, false];
            }
            $old = $ticket->only(['assigned_to', 'ticket_status']);
            TicketAssignment::create([
                'ticket_id' => $ticket->ticket_id, 'assigned_to' => $assignee->user_id,
                'assigned_by' => session('user_id'),
                'assignment_type' => $ticket->assigned_to === null ? 'Initial Assignment' : 'Reassignment',
            ]);
            $ticket->update(['assigned_to' => $assignee->user_id, 'ticket_status' => 'Confirmed', 'resolved_at' => null, 'cancelled_at' => null]);
            TicketStatusHistory::create([
                'ticket_id' => $ticket->ticket_id, 'old_status' => $old['ticket_status'],
                'new_status' => 'Confirmed', 'changed_by' => session('user_id'), 'remarks' => 'Assigned to '.$assignee->staff_ref_num,
            ]);
            $this->logTransaction('Re-assigned Ticket', 'Ticket', $ticket->ticket_id,
                'Assigned ticket '.$ticket->ticket_ref_num.' to '.$assignee->information->first_name.' '.$assignee->information->last_name,
                $old, $ticket->only(['assigned_to', 'ticket_status']));

            return [$ticket, $assignee, true];
        });
        if (! $changed) {
            return response()->json(['success' => true, 'message' => 'Ticket is already assigned to this staff member.']);
        }
        $assignedName = $assignee->information->first_name.' '.$assignee->information->last_name;

        try {
            event(new TicketAssigned(
                $ticket->ticket_id,
                $ticket->ticket_ref_num,
                $assignedName,
                'Confirmed'
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->notifyAllAdmins('Ticket Assigned', 'Ticket '.$ticket->ticket_ref_num.' assigned to '.$assignedName, session('user_id'), route('admin.tickets.index', ['search' => $ticket->ticket_ref_num]));

        $this->notifyUser(
            $assignee->user_id,
            'Ticket Assigned',
            'Ticket '.$ticket->ticket_ref_num.' has been assigned to you.',
            route('dashboard')
        );

        return response()->json([
            'success' => true,
            'message' => 'Ticket assigned successfully.',
        ]);
    }

    public function cancel(Request $request)
    {
        $request->validate([
            'ticket_id' => 'required|integer|exists:tickets,ticket_id',
            'cancellation_reason' => 'required|string|max:500',
        ]);

        [$ticket, $oldStatus] = DB::transaction(function () use ($request) {
            $ticket = Ticket::lockForUpdate()->findOrFail($request->ticket_id);
            $oldStatus = $ticket->ticket_status;
            if (in_array($oldStatus, ['Resolved', 'Cancelled', 'Soft Delete'], true)) {
                throw ValidationException::withMessages(['ticket_id' => 'Closed tickets cannot be cancelled.']);
            }
            $ticket->update(['ticket_status' => 'Cancelled', 'cancelled_at' => now()]);
            TicketStatusHistory::create([
                'ticket_id' => $ticket->ticket_id, 'old_status' => $oldStatus, 'new_status' => 'Cancelled',
                'changed_by' => session('user_id'), 'remarks' => $request->cancellation_reason,
            ]);
            $this->logTransaction('Ticket Updated', 'Ticket', $ticket->ticket_id, 'Cancelled ticket '.$ticket->ticket_ref_num,
                ['ticket_status' => $oldStatus], ['ticket_status' => 'Cancelled']);

            return [$ticket, $oldStatus];
        });

        $this->notifyAllAdmins('Ticket Cancelled', 'Ticket '.$ticket->ticket_ref_num.' cancelled', session('user_id'), route('admin.tickets.index', ['search' => $ticket->ticket_ref_num]));

        try {
            event(new TicketCancelled(
                $ticket->ticket_id, $ticket->ticket_ref_num, $oldStatus, $ticket->issue->category->category_name ?? ''
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'success' => true,
            'message' => 'Ticket cancelled successfully.',
        ]);
    }

    public function softDelete(Request $request)
    {
        $request->validate([
            'ticket_ids' => 'required|array|min:1',
            'ticket_ids.*' => 'integer',
        ]);

        $ticketIds = array_unique($request->ticket_ids);

        $tickets = DB::transaction(function () use ($ticketIds) {
            $tickets = Ticket::with('issue.category')->whereIn('ticket_id', $ticketIds)->lockForUpdate()->get();
            if ($tickets->count() !== count($ticketIds)) {
                throw ValidationException::withMessages(['ticket_ids' => 'One or more selected tickets no longer exist.']);
            }
            if ($tickets->contains(fn ($ticket) => ! in_array($ticket->ticket_status, ['Resolved', 'Cancelled'], true))) {
                throw ValidationException::withMessages(['ticket_ids' => 'Only resolved or cancelled tickets can be deleted.']);
            }
            foreach ($tickets as $ticket) {
                TicketStatusHistory::create([
                    'ticket_id' => $ticket->ticket_id, 'old_status' => $ticket->ticket_status,
                    'new_status' => 'Soft Delete', 'changed_by' => session('user_id'), 'remarks' => 'Ticket soft deleted by admin.',
                ]);
                $this->logTransaction('Ticket Updated', 'Ticket', $ticket->ticket_id, 'Deleted ticket '.$ticket->ticket_ref_num,
                    ['ticket_status' => $ticket->ticket_status], ['ticket_status' => 'Soft Delete']);
            }
            Ticket::whereIn('ticket_id', $ticketIds)->update(['ticket_status' => 'Soft Delete']);
            Ticket::invalidateStatistics();

            return $tickets;
        });
        foreach ($tickets as $ticket) {
            try {
                event(new TicketSoftDeleted($ticket->ticket_id, $ticket->ticket_ref_num, $ticket->ticket_status, $ticket->issue->category->category_name ?? ''));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $this->notifyAllAdmins('Tickets Deleted', count($ticketIds).' ticket(s) deleted by admin', session('user_id'), route('admin.tickets.index'));

        return response()->json([
            'success' => true,
            'message' => count($ticketIds).' ticket(s) deleted successfully.',
        ]);
    }

    private function ticketList(Request $request): Builder
    {
        $request->validate([
            'search' => 'nullable|string|max:200',
            'priority' => 'nullable|string|max:100',
            'status' => 'nullable|string|max:100',
            'assigned' => 'nullable|in:Assigned,Unassigned',
            'page' => 'sometimes|integer|min:1',
        ]);

        $query = Ticket::with(['requester.barangay', 'requester.division.office', 'issue.category', 'priority', 'assignee.information'])
            ->where('ticket_status', '!=', 'Soft Delete')
            ->orderBy('created_at')
            ->orderBy('ticket_id');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('ticket_ref_num', 'like', "%{$search}%")
                    ->orWhereHas('requester', function ($q2) use ($search) {
                        $q2->whereHas('barangay', function ($q3) use ($search) {
                            $q3->where('barangay_name', 'like', "%{$search}%");
                        })->orWhereHas('division', function ($q3) use ($search) {
                            $q3->where('division_name', 'like', "%{$search}%");
                        });
                    });
            });
        }

        if ($request->filled('priority')) {
            $query->whereHas('priority', function ($q) use ($request) {
                $q->where('priority_name', $request->priority);
            });
        }

        if ($request->filled('status')) {
            $query->where('ticket_status', $request->status);
        }

        if ($request->filled('assigned')) {
            if ($request->assigned === 'Assigned') {
                $query->whereNotNull('assigned_to');
            } elseif ($request->assigned === 'Unassigned') {
                $query->whereNull('assigned_to');
            }
        }

        return $query;
    }

    public function filter(Request $request)
    {
        $query = $this->ticketList($request);
        if ($request->boolean('selection')) {
            return response()->json(['success' => true, 'selection' => $query->pluck('ticket_status', 'ticket_id')]);
        }

        $tickets = $query->paginate(self::PAGE_SIZE)->withPath(route('admin.tickets.index'));

        $html = '';

        foreach ($tickets as $ticket) {
            $priorityColor = match (strtolower($ticket->priority->priority_name ?? '')) {
                'critical' => 'red',
                'high' => 'orange',
                'medium' => 'yellow',
                'low' => 'green',
                default => 'gray',
            };

            $priorityIcon = match (strtolower($ticket->priority->priority_name ?? '')) {
                'critical' => 'ti ti-alert-circle',
                'high' => 'ti ti-circle-arrow-up',
                'medium' => 'ti ti-circle-half',
                'low' => 'ti ti-circle-arrow-down',
                default => 'ti ti-help-circle',
            };

            $statusColor = match ($ticket->ticket_status) {
                'Pending' => 'orange',
                'Confirmed' => 'green',
                'On Progress' => 'yellow',
                'On Hold' => 'orange',
                'Request Reassignment' => 'orange',
                'Resolved' => 'blue',
                'Cancelled' => 'red',
                default => 'gray',
            };

            $statusIcon = match ($ticket->ticket_status) {
                'Pending' => 'ti ti-clock',
                'Confirmed' => 'ti ti-circle-check',
                'On Progress' => 'ti ti-loader',
                'On Hold' => 'ti ti-player-pause',
                'Request Reassignment' => 'ti ti-user-share',
                'Resolved' => 'ti ti-circle-check-filled',
                'Cancelled' => 'ti ti-circle-x',
                default => 'ti ti-help-circle',
            };

            $isAssigned = $ticket->assigned_to !== null;
            $requesterName = $ticket->requester->requester_type === 'Barangay'
                ? 'Barangay - '.($ticket->requester->barangay->barangay_name ?? '-')
                : 'Office ('.($ticket->requester->division->office->office_name ?? '-').') - '.($ticket->requester->division->division_name ?? '-');
            $assignedName = $isAssigned
                ? $ticket->assignee->information->first_name.' '.$ticket->assignee->information->last_name
                : 'Unassigned';
            $date = $ticket->created_at->setTimezone('Asia/Manila')->format('m/d/Y h:i A');

            $priorityRgb = match ($priorityColor) {
                'red' => '239, 68, 68',
                'orange' => '249, 115, 22',
                'yellow' => '234, 179, 8',
                'green' => '34, 197, 94',
                default => '107, 114, 128',
            };
            $priorityHex = match ($priorityColor) {
                'red' => '#f87171',
                'orange' => '#fb923c',
                'yellow' => '#facc15',
                'green' => '#4ade80',
                default => '#9ca3af',
            };

            $statusRgb = match ($statusColor) {
                'orange' => '249, 115, 22',
                'green' => '34, 197, 94',
                'yellow' => '234, 179, 8',
                'blue' => '59, 130, 246',
                'red' => '239, 68, 68',
                default => '107, 114, 128',
            };
            $statusHex = match ($statusColor) {
                'orange' => '#fb923c',
                'green' => '#4ade80',
                'yellow' => '#facc15',
                'blue' => '#60a5fa',
                'red' => '#f87171',
                default => '#9ca3af',
            };

            $html .= '<tr class="border-b border-gray-100 transition-colors hover:bg-gray-50">';
            $html .= '<td class="whitespace-nowrap px-4 py-3 text-gray-900">'.e($ticket->ticket_ref_num).'</td>';
            $html .= '<td class="whitespace-nowrap px-4 py-3 text-gray-900">'.e($requesterName).'</td>';
            $html .= '<td class="whitespace-nowrap px-4 py-3"><span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold whitespace-nowrap" style="background-color: rgba('.$priorityRgb.', 0.10); color: '.$priorityHex.'; border-color: rgba('.$priorityRgb.', 0.30);"><i class="'.$priorityIcon.' text-[0.7rem]"></i><span class="text-[0.7rem]">'.e($ticket->priority->priority_name ?? '-').'</span></span></td>';
            $html .= '<td class="whitespace-nowrap px-4 py-3"><span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold whitespace-nowrap" style="background-color: rgba('.$statusRgb.', 0.10); color: '.$statusHex.'; border-color: rgba('.$statusRgb.', 0.30);"><i class="'.$statusIcon.' text-[0.7rem]"></i><span class="text-[0.7rem]">'.e($ticket->ticket_status).'</span></span></td>';

            if ($isAssigned) {
                $html .= '<td class="whitespace-nowrap px-4 py-3"><span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold whitespace-nowrap" style="background-color: rgba(34, 197, 94, 0.10); color: #4ade80; border-color: rgba(34, 197, 94, 0.30);"><i class="ti ti-user text-[0.7rem]"></i><span class="text-[0.7rem]">Assigned</span></span></td>';
            } else {
                $html .= '<td class="whitespace-nowrap px-4 py-3"><span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold whitespace-nowrap" style="background-color: rgba(107, 114, 128, 0.10); color: #9ca3af; border-color: rgba(107, 114, 128, 0.30);"><i class="ti ti-user-off text-[0.7rem]"></i><span class="text-[0.7rem]">Unassigned</span></span></td>';
            }

            $html .= '<td class="whitespace-nowrap px-4 py-3 text-gray-900">'.e($date).'</td>';
            $html .= '<td class="px-4 py-3"><div class="flex items-center gap-1.5">';
            $html .= '<input type="checkbox" class="ticket-checkbox h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer" data-ticket-id="'.$ticket->ticket_id.'" data-ticket-status="'.e($ticket->ticket_status).'" onchange="selectTicket(this)" style="display: none;" />';
            $html .= '<button type="button" class="ticket-action-btn inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-blue-600 hover:bg-blue-700 hover:shadow-sm active:scale-95 transition-all duration-200 ease-in-out" title="Update Ticket" data-modal-open="update-ticket-modal" data-ticket-id="'.$ticket->ticket_id.'" data-ticket-ref="'.e($ticket->ticket_ref_num).'" data-requester="'.e($requesterName).'" data-requesters-name="'.e($ticket->requesters_name ?: '-').'" data-priority="'.e($ticket->priority->priority_name ?? '-').'" data-status="'.e($ticket->ticket_status).'" data-description="'.e($ticket->description ?? '-').'" data-issue="'.e($ticket->issue->description ?? '-').'" data-category="'.e($ticket->issue->category->category_name ?? '-').'" data-assigned="'.e($assignedName).'" data-assigned-id="'.($ticket->assigned_to ?? '').'" data-date="'.e($date).'"><i class="ti ti-refresh text-xs text-white"></i></button>';
            $html .= '<button type="button" class="ticket-action-btn inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-red-500 hover:bg-red-600 hover:shadow-sm active:scale-95 transition-all duration-200 ease-in-out" title="Delete Ticket" onclick="deleteSingleTicket('.$ticket->ticket_id.', \''.e($ticket->ticket_status).'\')"><i class="ti ti-trash text-xs text-white"></i></button>';
            $html .= '</div></td>';
            $html .= '</tr>';
        }

        if ($tickets->isEmpty()) {
            $html = '<tr><td colspan="6" class="px-4 py-8 text-center text-sm text-gray-500">No tickets found.</td></tr>';
        }

        return response()->json([
            'success' => true,
            'html' => $html,
            'pagination' => $tickets->links()->render(),
            'page' => $tickets->currentPage(),
            'lastPage' => $tickets->lastPage(),
        ]);
    }
}
