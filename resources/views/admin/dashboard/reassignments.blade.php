<x-table
    :columns="['Ticket No.', 'Assigned Staff', 'Reason', 'Relative Time']"
    maxHeight="484px"
    minWidth="350px"
>
    <x-slot:body>
        @forelse($reassignmentRequests as $req)
            <tr id="reassign-row-{{ $req['ticket_ref_num'] }}">
                <td class="px-4 py-3 text-gray-900">{{ $req['ticket_ref_num'] }}</td>
                <td class="px-4 py-3 text-gray-900">{{ $req['assignee_name'] }}</td>
                <td class="px-4 py-3 text-gray-900 break-words">{{ $req['reason'] }}</td>
                <td class="px-4 py-3 text-gray-400">{{ $req['created_at']->diffForHumans() }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="px-4 py-6 text-center text-gray-400 text-xs">No reassignment requests</td>
            </tr>
        @endforelse
    </x-slot:body>
</x-table>
