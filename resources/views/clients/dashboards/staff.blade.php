@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @php
        $statusStyles = [
            'Pending' => ['color' => 'orange', 'icon' => 'ti ti-clock'],
            'Confirmed' => ['color' => 'green', 'icon' => 'ti ti-circle-check'],
            'On Progress' => ['color' => 'yellow', 'icon' => 'ti ti-loader'],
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

    <div id="staff-dashboard-content" class="mt-2.5 space-y-6">

        {{-- Summary --}}
        <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-3">
            <x-card class="h-full lg:col-span-2">
                <div class="grid h-full grid-cols-2 gap-6 lg:grid-cols-3">
                    <x-overview_card
                        icon="ti ti-ticket"
                        label="My Tickets"
                        :total="$totalTickets"
                        color="d-blue"
                        id="stat-total"
                    />

                    <x-overview_card
                        icon="ti ti-loader"
                        label="On Progress"
                        :total="$inProgressCount"
                        color="yellow"
                        id="stat-in-progress"
                    />

                    <x-overview_card
                        icon="ti ti-player-pause"
                        label="On Hold"
                        :total="$onHoldCount"
                        color="cyan"
                        id="stat-on-hold"
                    />

                    <x-overview_card
                        icon="ti ti-rosette-discount-check"
                        label="Resolved Tickets"
                        :total="$resolvedCount"
                        color="green"
                        id="stat-resolved"
                    />

                    <x-overview_card
                        icon="ti ti-alert-triangle"
                        label="Critical Priorities"
                        :total="$criticalCount"
                        color="red"
                        id="stat-critical"
                    />

                    <x-overview_card
                        icon="ti ti-arrow-up"
                        label="High Priorities"
                        :total="$highCount"
                        color="orange"
                        id="stat-high"
                    />
                </div>
            </x-card>

            <x-card class="h-full">
                <x-bar_graph
                    label="My Ticket Priorities"
                    :items="$priorityBreakdown"
                />
            </x-card>
        </div>

        {{-- Recent assignments and status summary --}}
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-3">
            <x-card
                label="RECENT ASSIGNED TICKETS"
                :fill="false"
                class="xl:col-span-2"
            >
                <x-slot:actions>
                    <x-button
                        href="{{ route('tickets.index') }}"
                        color="outline-blue"
                        size="sm"
                        icon="ti ti-arrow-right"
                        iconPosition="right"
                    >
                        View All
                    </x-button>
                </x-slot:actions>

                <x-table
                    :columns="['Ticket No.', 'Requester', 'Category', 'Priority', 'Status', 'Date Assigned']"
                    maxHeight="420px"
                    minWidth="820px"
                >
                    <x-slot:body>
                        @forelse ($recentTickets as $ticket)
                            @php
                                $categoryStyle = $categoryStyles[$ticket['category_name']] ?? $defaultStyle;
                                $priorityStyle = $priorityStyles[$ticket['priority_name']] ?? $defaultStyle;
                                $displayStatus = $ticket['ticket_status'] === 'Confirmed' ? 'Pending' : $ticket['ticket_status'];
                                $statusStyle = $statusStyles[$displayStatus] ?? $defaultStyle;
                            @endphp

                            <tr class="border-b border-gray-100 transition-colors hover:bg-gray-50">
                                <td class="whitespace-nowrap px-4 py-3 text-gray-900">
                                    {{ $ticket['ticket_ref_num'] }}
                                </td>
                                <td class="px-4 py-3 text-gray-900">
                                    {{ $ticket['requester_name'] }}
                                </td>
                                <td class="px-4 py-3">
                                    <x-badge
                                        :label="$ticket['category_name']"
                                        :color="$categoryStyle['color']"
                                        :icon="$categoryStyle['icon']"
                                    />
                                </td>
                                <td class="px-4 py-3">
                                    <x-badge
                                        :label="$ticket['priority_name']"
                                        :color="$priorityStyle['color']"
                                        :icon="$priorityStyle['icon']"
                                    />
                                </td>
                                <td class="px-4 py-3">
                                    <x-badge
                                        :label="$displayStatus"
                                        :color="$statusStyle['color']"
                                        :icon="$statusStyle['icon']"
                                    />
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-400">
                                    {{ $ticket['created_at']?->setTimezone('Asia/Manila')->format('m/d/Y h:i A') ?? '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center">
                                    <div class="flex flex-col items-center gap-1">
                                        <i class="ti ti-ticket-off text-2xl text-gray-300"></i>
                                        <p class="text-xs font-semibold text-gray-500">
                                            No tickets are currently assigned to you.
                                        </p>
                                        <p class="text-[0.7rem] font-normal text-gray-400">
                                            New assignments will appear here.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </x-slot:body>
                </x-table>
            </x-card>

            <x-card>
                <x-bar_graph
                    label="My Ticket Status"
                    :items="$statusBreakdown"
                />
            </x-card>
        </div>
    </div>
@endsection
