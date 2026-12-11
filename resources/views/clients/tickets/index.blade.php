@extends('layouts.app')

@section('title', 'Tickets')

@section('content')

    <script src="{{ asset('assets/js/modal.js') }}"></script>

    <div class="space-y-6">
        <x-card>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <x-input_white
                        name="search"
                        :value="request('search')"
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
            <div id="staff-ticket-list">
                @include('clients.tickets.list')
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
            var results = document.getElementById('staff-ticket-list');
            var searchTimer;
            var searchRequest;

            async function loadTickets(url) {
                clearTimeout(searchTimer);
                if (searchRequest) searchRequest.abort();
                const request = new AbortController();
                searchRequest = request;
                results.setAttribute('aria-busy', 'true');
                try {
                    const response = await fetch(url, {
                        headers: { 'X-Ticket-Fragment': 'list' },
                        signal: request.signal,
                    });
                    if (!response.ok) throw new Error('Unable to load tickets.');
                    const html = await response.text();
                    if (searchRequest !== request) return;
                    results.innerHTML = html;
                    window.history.replaceState({}, '', url);
                } catch (error) {
                    if (error.name !== 'AbortError') console.error(error);
                } finally {
                    if (searchRequest === request) results.removeAttribute('aria-busy');
                }
            }

            function applyFilter() {
                const url = new URL(window.location.href);
                url.searchParams.delete('page');
                const term = searchInput.value.trim();
                if (term) url.searchParams.set('search', term);
                else url.searchParams.delete('search');
                loadTickets(url);
            }

            results.addEventListener('click', function (event) {
                const link = event.target.closest('nav a');
                if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                loadTickets(link.href);
            });

            window.addEventListener('ticket-list-changed', function () {
                loadTickets(window.location.href);
            });

            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    clearTimeout(searchTimer);
                    searchTimer = setTimeout(applyFilter, 250);
                });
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
