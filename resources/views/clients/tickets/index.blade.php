@extends('layouts.app')

@section('title', 'Tickets')

@section('content')

    <script src="{{ asset('assets/js/modal.js') }}"></script>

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

    <div class="space-y-6">
        <x-card>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <x-input_white
                        name="search"
                        type="text"
                        placeholder="Search by ticket reference number"
                        icon="ti ti-search"
                        class="w-full sm:w-[20rem]"
                    />
                    <x-button
                        id="ticket-search-btn"
                        color="d-blue"
                        type="button"
                        class="w-full sm:w-auto h-9 text-xs"
                    >
                        Search
                    </x-button>
                </div>
            </div>
        </x-card>

        <x-card>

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
        </x-card>
    </div>

    <x-modal_form
        id="ticket-info-modal"
        icon="ti ti-ticket"
        title="Ticket Information"
        width="max-w-md"
    >

        <x-card
            color="gray" class="w-full p-4"
        >
            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Date Submitted:</span>
                <span id="ticket-modal-date" class="text-xs font-semibold text-gray-900 text-right"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Reference:</span>
                <span id="ticket-modal-ref" class="text-xs font-semibold text-gray-900 text-right break-all"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Requester:</span>
                <span id="ticket-modal-requester" class="text-xs font-semibold text-gray-900 text-right break-words"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Requester Name:</span>
                <span id="ticket-modal-requesters-name" class="text-xs font-semibold text-gray-900 text-right break-words"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Category:</span>
                <span id="ticket-modal-category" class="justify-self-start"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Issue:</span>
                <span id="ticket-modal-issue" class="text-xs font-semibold text-gray-900 text-right break-words"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Priority:</span>
                <span id="ticket-modal-priority" class="justify-self-start"></span>
            </div>

            <div class="flex justify-between gap-4 py-2 border-b border-gray-200">
                <span class="text-xs text-gray-500 whitespace-nowrap">Status:</span>
                <span id="ticket-modal-status" class="justify-self-start"></span>
            </div>

            <div class="py-2">
                <span class="text-xs text-gray-500 block mb-1">Details</span>
                <p id="ticket-modal-description" class="text-xs font-semibold text-gray-900 text-justify break-words whitespace-normal m-0"></p>
            </div>

        </x-card>

        <div id="ticket-modal-actions" class="flex justify-center gap-3 mt-5">
            <x-button type="button" color="outline-red" data-modal-close="ticket-info-modal" data-modal-open="ticket-reassignment-modal">Request Re-assignment</x-button>
            <x-button
                type="button"
                color="outline-gray"
                data-modal-close="ticket-info-modal"
                data-modal-open="ticket-status-modal"
            >
                Update
            </x-button>
        </div>

    </x-modal_form>

    <x-modal_form
        id="ticket-status-modal"
        icon="ti ti-refresh"
        title="Update Ticket Status"
        width="max-w-md"
    >
        <label for="ticket-update-status" class="block text-xs font-semibold text-gray-700 mb-2">Select status</label>
        <select id="ticket-update-status" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
            <option value="">Select status</option>
            <option value="On Progress">On Progress</option>
            <option value="On Hold">On Hold</option>
            <option value="Resolved">Resolved</option>
        </select>
        <p id="ticket-update-error" class="mt-2 hidden text-xs text-red-600" role="alert"></p>
        <div class="flex justify-end mt-5">
            <x-button type="button" color="outline-blue" id="save-ticket-status">Update</x-button>
        </div>
    </x-modal_form>

    <x-loading_modal id="ticket-status-loading" text="Updating ticket status..." />
    <x-success_modal id="ticket-status-success" text="Ticket status updated successfully!" />

    <x-modal_form id="ticket-reassignment-modal" icon="ti ti-user-share" title="Request Re-assignment" width="max-w-md">
        <label for="reassignment-reason" class="block text-xs font-semibold text-gray-700 mb-2">Reason for re-assignment</label>
        <textarea id="reassignment-reason" rows="4" maxlength="500" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100"></textarea>
        <p id="reassignment-error" class="mt-2 hidden text-xs text-red-600" role="alert"></p>
        <div class="flex justify-end mt-5">
            <x-button type="button" color="outline-blue" id="confirm-reassignment">Confirm</x-button>
        </div>
    </x-modal_form>
    <x-loading_modal id="reassignment-loading" text="Requesting re-assignment..." />
    <x-success_modal id="reassignment-success" text="Re-assignment requested successfully!" />

    <script>
        (function () {
            var selectedCard = null;
            var badgeColors = {
                red: { bg: '239, 68, 68', text: '#f87171' },
                orange: { bg: '249, 115, 22', text: '#fb923c' },
                yellow: { bg: '234, 179, 8', text: '#facc15' },
                green: { bg: '34, 197, 94', text: '#4ade80' },
                blue: { bg: '59, 130, 246', text: '#60a5fa' },
                gray: { bg: '107, 114, 128', text: '#9ca3af' }
            };

            function buildBadge(label, colorKey, icon) {
                var style = badgeColors[colorKey] || badgeColors.gray;

                var badge = document.createElement('span');
                badge.className = 'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold whitespace-nowrap';
                badge.style.backgroundColor = 'rgba(' + style.bg + ', 0.10)';
                badge.style.color = style.text;
                badge.style.borderColor = 'rgba(' + style.bg + ', 0.30)';

                var iconElement = document.createElement('i');
                iconElement.className = (icon || 'ti ti-help-circle') + ' text-[0.7rem]';

                var labelElement = document.createElement('span');
                labelElement.className = 'text-[0.7rem]';
                labelElement.textContent = label;

                badge.appendChild(iconElement);
                badge.appendChild(labelElement);

                return badge;
            }

            function renderBadge(containerId, label, colorKey, icon) {
                var container = document.getElementById(containerId);

                if (!container) {
                    return;
                }

                container.replaceChildren(buildBadge(label, colorKey, icon));
            }

            document.addEventListener('click', function (event) {
                var card = event.target.closest('[data-ticket-card]');

                if (!card) {
                    return;
                }

                selectedCard = card;
                document.getElementById('ticket-modal-actions').classList.toggle('hidden', card.getAttribute('data-original-status') === 'Resolved');
                var statusSelect = document.getElementById('ticket-update-status');
                statusSelect.value = '';
                statusSelect.querySelector('option[value="Resolved"]').disabled = ['Pending', 'Confirmed'].includes(card.getAttribute('data-original-status'));
                document.getElementById('ticket-update-error').classList.add('hidden');
                document.getElementById('reassignment-reason').value = '';
                document.getElementById('reassignment-error').classList.add('hidden');

                document.getElementById('ticket-modal-date').textContent =
                    card.getAttribute('data-date') || '-';

                document.getElementById('ticket-modal-ref').textContent =
                    card.getAttribute('data-ticket-ref') || '-';

                document.getElementById('ticket-modal-requester').textContent =
                    card.getAttribute('data-requester') || '-';

                document.getElementById('ticket-modal-requesters-name').textContent =
                    card.getAttribute('data-requesters-name') || '-';

                document.getElementById('ticket-modal-issue').textContent =
                    card.getAttribute('data-issue') || '-';

                document.getElementById('ticket-modal-description').textContent =
                    card.getAttribute('data-description') || '-';

                renderBadge(
                    'ticket-modal-category',
                    card.getAttribute('data-category') || '-',
                    card.getAttribute('data-category-color'),
                    card.getAttribute('data-category-icon')
                );

                renderBadge(
                    'ticket-modal-priority',
                    card.getAttribute('data-priority') || '-',
                    card.getAttribute('data-priority-color'),
                    card.getAttribute('data-priority-icon')
                );

                renderBadge(
                    'ticket-modal-status',
                    card.getAttribute('data-status') || '-',
                    card.getAttribute('data-status-color'),
                    card.getAttribute('data-status-icon')
                );
            });

            document.getElementById('confirm-reassignment').addEventListener('click', async function () {
                var reason = document.getElementById('reassignment-reason').value.trim();
                var error = document.getElementById('reassignment-error');
                if (!selectedCard || !reason) {
                    error.textContent = 'Please enter a reason for re-assignment.';
                    error.classList.remove('hidden');
                    return;
                }
                this.disabled = true;
                closeModal('ticket-reassignment-modal');
                openModal('reassignment-loading');
                try {
                    var response = await fetch(selectedCard.getAttribute('data-reassignment-url'), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: JSON.stringify({ reason: reason })
                    });
                    var result = await response.json();
                    if (!response.ok) throw new Error(result.errors?.reason?.[0] || result.message || 'Unable to request re-assignment.');
                    closeModal('reassignment-loading');
                    openModal('reassignment-success');
                    window.dispatchEvent(new Event('ticket-data-changed'));
                    setTimeout(function () { closeModal('reassignment-success'); document.body.classList.remove('overflow-hidden'); }, 1200);
                } catch (exception) {
                    closeModal('reassignment-loading');
                    openModal('ticket-reassignment-modal');
                    error.textContent = exception.message || 'Unable to request re-assignment.';
                    error.classList.remove('hidden');
                } finally {
                    this.disabled = false;
                }
            });

            document.getElementById('save-ticket-status').addEventListener('click', async function () {
                var status = document.getElementById('ticket-update-status').value;
                var error = document.getElementById('ticket-update-error');
                if (!selectedCard || !status) {
                    error.textContent = 'Please select a status.';
                    error.classList.remove('hidden');
                    return;
                }
                this.disabled = true;
                closeModal('ticket-status-modal');
                openModal('ticket-status-loading');
                try {
                    var response = await fetch(selectedCard.getAttribute('data-update-url'), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: JSON.stringify({ status: status })
                    });
                    var result = await response.json();
                    if (!response.ok) throw new Error(result.message || 'Unable to update ticket status.');
                    closeModal('ticket-status-loading');
                    openModal('ticket-status-success');
                    window.dispatchEvent(new Event('ticket-data-changed'));
                    setTimeout(function () { closeModal('ticket-status-success'); document.body.classList.remove('overflow-hidden'); }, 1200);
                } catch (exception) {
                    closeModal('ticket-status-loading');
                    openModal('ticket-status-modal');
                    error.textContent = exception.message || 'Unable to update ticket status.';
                    error.classList.remove('hidden');
                } finally {
                    this.disabled = false;
                }
            });

            var searchInput = document.getElementById('search');
            var searchButton = document.getElementById('ticket-search-btn');

            function applyFilter() {
                if (!searchInput) {
                    return;
                }

                var term = (searchInput.value || '').trim().toLowerCase();

                document.querySelectorAll('[data-ticket-card]').forEach(function (card) {
                    var haystack = (card.getAttribute('data-search') || '').toLowerCase();
                    card.classList.toggle('hidden', term !== '' && haystack.indexOf(term) === -1);
                });
            }

            if (searchInput) {
                searchInput.addEventListener('input', applyFilter);
                searchInput.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        applyFilter();
                    }
                });
            }

            if (searchButton) {
                searchButton.addEventListener('click', applyFilter);
            }
        })();
    </script>
@endsection
