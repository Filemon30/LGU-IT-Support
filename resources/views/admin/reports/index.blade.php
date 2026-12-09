@extends('layouts.app')

@section('title', 'Reports')

@section('content')
    @php
        $fromLabel = $filters['date_from']
            ? \Carbon\Carbon::parse($filters['date_from'])->format('M j, Y')
            : 'All time';

        $toLabel = $filters['date_to']
            ? \Carbon\Carbon::parse($filters['date_to'])->format('M j, Y')
            : 'Present';

        $periodLabel = ($filters['date_from'] || $filters['date_to'])
            ? $fromLabel . ' - ' . $toLabel
            : 'All time';
    @endphp

    <div class="mt-2.5 space-y-6">

        {{-- Filters --}}
        <x-card>
            <form
                method="GET"
                action="{{ route('admin.reports') }}"
                class="flex flex-col gap-4"
            >
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-gray-800">Report Filters</h2>
                        <p class="text-xs text-gray-500">
                            Review ticket volume, issue types, and resolution performance.
                        </p>
                    </div>

                    <div class="text-left sm:text-right">
                        <p class="text-[0.65rem] font-semibold uppercase tracking-wide text-gray-400">
                            Report period
                        </p>
                        <p class="text-xs font-semibold text-gray-700">{{ $periodLabel }}</p>
                    </div>
                </div>

                @if ($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    <x-date_picker
                        name="date_from"
                        label="From"
                        :value="$filters['date_from']"
                        :max="now()->toDateString()"
                    />

                    <x-date_picker
                        name="date_to"
                        label="To"
                        :value="$filters['date_to']"
                        :max="now()->toDateString()"
                    />

                    <x-dropdown
                        name="category"
                        label="Issue Category"
                        placeholder="All Categories"
                        :options="$categories"
                        :selected="$filters['category']"
                    />

                    <x-dropdown
                        name="priority"
                        label="Priority"
                        placeholder="All Priorities"
                        :options="$priorities"
                        :selected="$filters['priority']"
                    />

                    <x-dropdown
                        name="status"
                        label="Status"
                        placeholder="All Statuses"
                        :options="[
                            'Pending' => 'Pending',
                            'Confirmed' => 'Confirmed',
                            'On Progress' => 'On Progress',
                            'Resolved' => 'Resolved',
                            'Cancelled' => 'Cancelled',
                        ]"
                        :selected="$filters['status']"
                    />

                    <x-dropdown
                        name="requester_type"
                        label="Request Source"
                        placeholder="All Sources"
                        :options="[
                            'Barangay' => 'Barangay',
                            'Office Division' => 'Office Division',
                        ]"
                        :selected="$filters['requester_type']"
                    />
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                    <x-button
                        type="submit"
                        color="d-blue"
                        icon="ti ti-filter"
                        class="h-9 w-full text-xs sm:w-auto"
                    >
                        Apply Filters
                    </x-button>

                    <x-button
                        href="{{ route('admin.reports') }}"
                        color="outline-gray"
                        icon="ti ti-refresh"
                        class="h-9 w-full text-xs sm:w-auto"
                    >
                        Reset
                    </x-button>

                    <x-button
                        href="{{ $exportUrl }}"
                        color="outline-green"
                        icon="ti ti-file-spreadsheet"
                        class="h-9 w-full text-xs sm:w-auto"
                    >
                        Export CSV
                    </x-button>
                </div>
            </form>
        </x-card>

        {{-- Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-overview_card
                icon="ti ti-ticket"
                label="Total Tickets"
                :total="$summary['total']"
                color="d-blue"
            />

            <x-overview_card
                icon="ti ti-circle-check"
                label="Resolved Tickets"
                :total="$summary['resolved']"
                color="green"
            />

            <x-overview_card
                icon="ti ti-clock-hour-5"
                label="Open Tickets"
                :total="$summary['open']"
                color="orange"
            />

            <x-overview_card
                icon="ti ti-circle-x"
                label="Cancelled Tickets"
                :total="$summary['cancelled']"
                color="red"
            />

            <x-overview_card
                icon="ti ti-chart-pie"
                label="Resolution Rate"
                :total="$summary['resolution_rate'] . '%'"
                color="cyan"
            />

            <x-overview_card
                icon="ti ti-hourglass"
                label="Avg. Resolution Time"
                :total="$summary['average_resolution']"
                color="purple"
            />
        </div>

        {{-- Trend and status charts --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <x-card class="lg:col-span-2">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-700">Ticket Volume</h3>
                        <p class="text-xs text-gray-400">
                            Submitted tickets compared with resolved tickets.
                        </p>
                    </div>

                    <span class="text-xs font-semibold text-gray-500">
                        {{ $summary['total'] }} submitted
                    </span>
                </div>

                @if ($summary['total'] > 0)
                    <div class="relative mt-4 h-72 w-full">
                        <canvas id="report-volume-chart"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-72 items-center justify-center rounded-lg bg-gray-50 text-xs text-gray-400">
                        No tickets match the selected filters.
                    </div>
                @endif
            </x-card>

            <x-card>
                <div>
                    <h3 class="text-sm font-semibold text-gray-700">Status Distribution</h3>
                    <p class="text-xs text-gray-400">Tickets grouped by current status.</p>
                </div>

                @if ($summary['total'] > 0)
                    <div class="relative mt-4 h-72 w-full">
                        <canvas id="report-status-chart"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-72 items-center justify-center rounded-lg bg-gray-50 text-xs text-gray-400">
                        No status data available.
                    </div>
                @endif
            </x-card>
        </div>

        {{-- Issue type and priority charts --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-card>
                <div>
                    <h3 class="text-sm font-semibold text-gray-700">Issue Types</h3>
                    <p class="text-xs text-gray-400">Number of tickets per issue category.</p>
                </div>

                @if ($summary['total'] > 0)
                    <div class="relative mt-4 h-64 w-full">
                        <canvas id="report-category-chart"></canvas>
                    </div>
                @else
                    <div class="mt-4 flex h-64 items-center justify-center rounded-lg bg-gray-50 text-xs text-gray-400">
                        No category data available.
                    </div>
                @endif
            </x-card>

            <x-card>
                <x-bar_graph
                    label="Ticket Priorities"
                    :items="$priorityBreakdown"
                />
            </x-card>
        </div>

        {{-- Detailed breakdowns --}}
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            <x-card
                label="ISSUE CATEGORY PERFORMANCE"
                :fill="false"
            >
                <x-table
                    :columns="['Category', 'Total', 'Resolved', 'Open', 'Cancelled', 'Resolution Rate']"
                    maxHeight="380px"
                    minWidth="650px"
                >
                    <x-slot:body>
                        @forelse ($categoryBreakdown as $row)
                            @php
                                $rateColor = $row['resolution_rate'] >= 75
                                    ? 'green'
                                    : ($row['resolution_rate'] >= 50 ? 'yellow' : 'red');
                            @endphp

                            <tr class="border-b border-gray-100 transition-colors hover:bg-gray-50">
                                <td class="px-4 py-3 text-gray-900">{{ $row['category'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['total'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['resolved'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['open'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['cancelled'] }}</td>
                                <td class="px-4 py-3">
                                    <x-badge
                                        :label="number_format($row['resolution_rate'], 1) . '%'"
                                        :color="$rateColor"
                                        icon="ti ti-chart-pie"
                                    />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-gray-500">
                                    No category data matches the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </x-slot:body>
                </x-table>
            </x-card>

            <x-card
                label="STAFF RESOLUTION PERFORMANCE"
                :fill="false"
            >
                <x-table
                    :columns="['Staff', 'Assigned', 'Resolved', 'Open', 'Resolution Rate', 'Avg. Resolution']"
                    maxHeight="380px"
                    minWidth="700px"
                >
                    <x-slot:body>
                        @forelse ($staffBreakdown as $row)
                            @php
                                $rateColor = $row['resolution_rate'] >= 75
                                    ? 'green'
                                    : ($row['resolution_rate'] >= 50 ? 'yellow' : 'red');
                            @endphp

                            <tr class="border-b border-gray-100 transition-colors hover:bg-gray-50">
                                <td class="px-4 py-3 text-gray-900">{{ $row['staff'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['total'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['resolved'] }}</td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['open'] }}</td>
                                <td class="px-4 py-3">
                                    <x-badge
                                        :label="number_format($row['resolution_rate'], 1) . '%'"
                                        :color="$rateColor"
                                        icon="ti ti-chart-pie"
                                    />
                                </td>
                                <td class="px-4 py-3 text-gray-900">{{ $row['average_resolution'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-gray-500">
                                    No assigned tickets match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </x-slot:body>
                </x-table>
            </x-card>
        </div>

        <p class="text-center text-[0.7rem] text-gray-400">
            The CSV export uses the same filters currently applied to this report.
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            var volumeData = @json($volumeChart);
            var statusData = @json($statusBreakdown);
            var categoryData = @json($categoryBreakdown);

            function initReportCharts() {
                if (typeof Chart === 'undefined') {
                    return;
                }

                if (window.__reportCharts) {
                    Object.values(window.__reportCharts).forEach(function (chart) {
                        if (chart && typeof chart.destroy === 'function') {
                            chart.destroy();
                        }
                    });
                }

                var charts = {};

                Chart.defaults.font.family = "'Figtree', ui-sans-serif, system-ui, sans-serif";
                Chart.defaults.color = '#6b7280';

                var volumeCanvas = document.getElementById('report-volume-chart');

                if (volumeCanvas) {
                    charts.volume = new Chart(volumeCanvas.getContext('2d'), {
                        type: 'line',
                        data: {
                            labels: volumeData.labels,
                            datasets: [
                                {
                                    label: 'Submitted',
                                    data: volumeData.submitted,
                                    borderColor: '#3b82f6',
                                    backgroundColor: 'rgba(59, 130, 246, 0.08)',
                                    fill: true,
                                    tension: 0.35,
                                    borderWidth: 2,
                                    pointRadius: 3,
                                    pointHoverRadius: 5,
                                    pointBackgroundColor: '#3b82f6',
                                    pointBorderColor: '#ffffff',
                                    pointBorderWidth: 2
                                },
                                {
                                    label: 'Resolved',
                                    data: volumeData.resolved,
                                    borderColor: '#22c55e',
                                    backgroundColor: 'transparent',
                                    fill: false,
                                    tension: 0.35,
                                    borderWidth: 2,
                                    pointRadius: 3,
                                    pointHoverRadius: 5,
                                    pointBackgroundColor: '#22c55e',
                                    pointBorderColor: '#ffffff',
                                    pointBorderWidth: 2
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: {
                                mode: 'index',
                                intersect: false
                            },
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        usePointStyle: true,
                                        pointStyle: 'circle',
                                        boxWidth: 6,
                                        boxHeight: 6,
                                        padding: 16
                                    }
                                }
                            },
                            scales: {
                                x: {
                                    grid: {
                                        display: false
                                    },
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 0
                                    }
                                },
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        precision: 0
                                    }
                                }
                            }
                        }
                    });
                }

                var statusCanvas = document.getElementById('report-status-chart');

                if (statusCanvas) {
                    var statusColors = {
                        'Pending': '#f97316',
                        'Confirmed': '#22c55e',
                        'On Progress': '#eab308',
                        'Resolved': '#3b82f6',
                        'Cancelled': '#ef4444'
                    };

                    var visibleStatuses = statusData.filter(function (item) {
                        return item.count > 0;
                    });

                    charts.status = new Chart(statusCanvas.getContext('2d'), {
                        type: 'doughnut',
                        data: {
                            labels: visibleStatuses.map(function (item) {
                                return item.label;
                            }),
                            datasets: [{
                                data: visibleStatuses.map(function (item) {
                                    return item.count;
                                }),
                                backgroundColor: visibleStatuses.map(function (item) {
                                    return statusColors[item.label] || '#6b7280';
                                }),
                                borderWidth: 0,
                                hoverOffset: 4
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            cutout: '68%',
                            plugins: {
                                legend: {
                                    position: 'bottom',
                                    labels: {
                                        usePointStyle: true,
                                        pointStyle: 'circle',
                                        boxWidth: 6,
                                        boxHeight: 6,
                                        padding: 14
                                    }
                                }
                            }
                        }
                    });
                }

                var categoryCanvas = document.getElementById('report-category-chart');

                if (categoryCanvas) {
                    var categoryColors = [
                        '#3b82f6',
                        '#f97316',
                        '#22c55e',
                        '#a855f7',
                        '#06b6d4',
                        '#eab308',
                        '#ef4444',
                        '#6b7280'
                    ];

                    charts.category = new Chart(categoryCanvas.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: categoryData.map(function (item) {
                                return item.category;
                            }),
                            datasets: [{
                                label: 'Tickets',
                                data: categoryData.map(function (item) {
                                    return item.total;
                                }),
                                backgroundColor: categoryData.map(function (item, index) {
                                    return categoryColors[index % categoryColors.length];
                                }),
                                borderRadius: 6,
                                maxBarThickness: 28
                            }]
                        },
                        options: {
                            indexAxis: 'y',
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: false
                                }
                            },
                            scales: {
                                x: {
                                    beginAtZero: true,
                                    ticks: {
                                        precision: 0
                                    }
                                },
                                y: {
                                    grid: {
                                        display: false
                                    }
                                }
                            }
                        }
                    });
                }

                window.__reportCharts = charts;
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initReportCharts);
            } else {
                initReportCharts();
            }
        })();
    </script>
@endsection
