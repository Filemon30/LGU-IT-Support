@php
    $statusStyles = [
        'Pending' => ['color' => 'orange', 'icon' => 'ti ti-clock'],
        'Confirmed' => ['color' => 'green', 'icon' => 'ti ti-circle-check'],
        'On Progress' => ['color' => 'yellow', 'icon' => 'ti ti-loader'],
        'On Hold' => ['color' => 'orange', 'icon' => 'ti ti-player-pause'],
        'Request Reassignment' => ['color' => 'orange', 'icon' => 'ti ti-user-share'],
        'Resolved' => ['color' => 'blue', 'icon' => 'ti ti-circle-check-filled'],
        'Cancelled' => ['color' => 'red', 'icon' => 'ti ti-circle-x'],
    ];

    $priorityStyles = [
        'Critical' => ['color' => 'red', 'icon' => 'ti ti-alert-triangle'],
        'High' => ['color' => 'orange', 'icon' => 'ti ti-arrow-up'],
        'Medium' => ['color' => 'yellow', 'icon' => 'ti ti-circle-half-vertical'],
        'Low' => ['color' => 'green', 'icon' => 'ti ti-arrow-down'],
    ];

    $categoryStyles = [
        'Hardware' => ['color' => 'orange', 'icon' => 'ti ti-devices-2'],
        'Software' => ['color' => 'blue', 'icon' => 'ti ti-apps'],
        'Network' => ['color' => 'green', 'icon' => 'ti ti-wifi'],
        'Others' => ['color' => 'gray', 'icon' => 'ti ti-tag'],
    ];

    $defaultStyle = ['color' => 'gray', 'icon' => 'ti ti-help-circle'];
@endphp

        <div id="staff-ticket-cards" class="grid sm:grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            @forelse ($tickets as $ticket)
                @php
                    $categoryStyle = $categoryStyles[$ticket['category_name']] ?? $defaultStyle;
                    $priorityStyle = $priorityStyles[$ticket['priority_name']] ?? $defaultStyle;
                    $displayStatus = $ticket['ticket_status'] === 'Confirmed' ? 'Pending' : $ticket['ticket_status'];
                    $statusStyle = $statusStyles[$displayStatus] ?? $defaultStyle;
                    $submittedAt = $ticket['created_at']?->setTimezone('Asia/Manila')->format('m/d/Y h:i A') ?? '-';
                @endphp

                <a
                    href="#"
                    data-modal-open="ticket-info-modal"
                    data-ticket-card
                    data-search="{{ $ticket['ticket_ref_num'].' '.$ticket['requester_name'].' '.$ticket['category_name'].' '.$ticket['priority_name'].' '.$displayStatus }}"
                    data-ticket-ref="{{ $ticket['ticket_ref_num'] }}"
                    data-update-url="{{ route('tickets.update-status', $ticket['ticket_id']) }}"
                    data-reassignment-url="{{ route('tickets.request-reassignment', $ticket['ticket_id']) }}"
                    data-original-status="{{ $ticket['ticket_status'] }}"
                    data-requester="{{ $ticket['requester_name'] }}"
                    data-requesters-name="{{ $ticket['requesters_name'] }}"
                    data-category="{{ $ticket['category_name'] }}"
                    data-category-color="{{ $categoryStyle['color'] }}"
                    data-category-icon="{{ $categoryStyle['icon'] }}"
                    data-priority="{{ $ticket['priority_name'] }}"
                    data-priority-color="{{ $priorityStyle['color'] }}"
                    data-priority-icon="{{ $priorityStyle['icon'] }}"
                    data-status="{{ $displayStatus }}"
                    data-status-color="{{ $statusStyle['color'] }}"
                    data-status-icon="{{ $statusStyle['icon'] }}"
                    data-issue="{{ $ticket['issue_description'] }}"
                    data-description="{{ $ticket['description'] }}"
                    data-date="{{ $submittedAt }}"
                    class="block"
                >
                    <x-card class="transition-all duration-200 hover:shadow-md hover:-translate-y-0.5 cursor-pointer">
                        <div class="flex items-center gap-3">
                            <x-icon_container
                                icon="{{ $categoryStyle['icon'] }}"
                                color="{{ $categoryStyle['color'] }}"
                            />
                            <div class="grid grid-cols-1 gap-1">
                                <span class="text-lg font-semibold break-words">{{ $ticket['category_name'] }}</span>
                                <div class="flex flex-col gap-1">
                                    <x-badge
                                        icon="{{ $priorityStyle['icon'] }}"
                                        color="{{ $priorityStyle['color'] }}"
                                        label="{{ $ticket['priority_name'] }}"
                                    />
                                </div>
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-2">
                            <span class="text-xs text-gray-400 font-semibold"> Reference No: </span>
                            <span class="text-xs text-black font-bold"> {{ $ticket['ticket_ref_num'] }} </span>
                        </div>
                        <!-- <div class="flex flex-wrap gap-2">
                            <span class="text-xs text-gray-400 font-semibold"> Requester: </span>
                            <span class="text-xs text-black break-words"> {{ $ticket['requester_name'] }} </span>
                        </div> -->
                        <div class="flex flex-wrap gap-2 mt-3">
                            <span class="text-xs text-gray-400 font-semibold"> Date Submitted: </span>
                            <span class="text-xs text-black"> {{ $submittedAt }} </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 mt-3">
                            <span class="text-xs text-gray-400 font-semibold"> Status: </span>
                            <x-badge
                                icon="{{ $statusStyle['icon'] }}"
                                color="{{ $statusStyle['color'] }}"
                                        label="{{ $displayStatus }}"
                            />
                        </div>
                    </x-card>
                </a>
            @empty
                <div class="col-span-full">
                    <div class="flex flex-col items-center justify-center gap-1 py-10">
                        <i class="ti ti-ticket-off text-2xl text-gray-300"></i>
                        <p class="text-xs font-semibold text-gray-500">
                            No tickets are currently assigned to you.
                        </p>
                        <p class="text-[0.7rem] font-normal text-gray-400">
                            New assignments will appear here.
                        </p>
                    </div>
                </div>
            @endforelse
        </div>
        @if ($tickets->hasPages())
            <div class="mt-4">{{ $tickets->links() }}</div>
        @endif
