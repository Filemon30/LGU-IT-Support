@extends('layouts.app')

@section('title', 'Activity Logs')

@section('content')
    <div class="mt-2.5 space-y-6">

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-card :fill="false">
                <div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-list-details text-xl" aria-hidden="true"></i></span><div><p class="text-xs text-gray-500">Total activities</p><p class="mt-1 text-lg font-bold text-gray-900">{{ number_format($totalActivities) }}</p></div></div>
            </x-card>
            <x-card :fill="false">
                <div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-lg bg-orange-50 text-orange-600"><i class="ti ti-calendar-event text-xl" aria-hidden="true"></i></span><div><p class="text-xs text-gray-500">Activities today</p><p class="mt-1 text-lg font-bold text-gray-900">{{ number_format($todayActivities) }}</p></div></div>
            </x-card>
            <x-card :fill="false">
                <div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-lg bg-green-50 text-green-600"><i class="ti ti-users text-xl" aria-hidden="true"></i></span><div><p class="text-xs text-gray-500">Users with activity</p><p class="mt-1 text-lg font-bold text-gray-900">{{ number_format($activeUsers) }}</p></div></div>
            </x-card>
        </div>

        <x-card :fill="false">
            <div class="flex flex-col gap-4 border-b border-gray-100 pb-4 sm:flex-row sm:items-start sm:justify-between">
                <div><h2 class="text-sm font-semibold text-gray-900">Activity log</h2><p class="mt-1 text-xs text-gray-500">Search and filter recorded system activity.</p></div>
            </div>
            <form method="GET" action="{{ route('admin.history') }}" class="grid gap-3 md:grid-cols-3">
                <div><label for="activity-search" class="mb-1.5 block text-xs font-medium text-gray-600">Search</label><input id="activity-search" name="search" value="{{ request('search') }}" type="search" maxlength="200" placeholder="Search activity or user" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700"></div>
                <div><label for="activity-action" class="mb-1.5 block text-xs font-medium text-gray-600">Action</label><select id="activity-action" name="action" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700"><option value="">All actions</option>@foreach ($actions as $action)<option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>@endforeach</select></div>
                <div><label for="activity-date" class="mb-1.5 block text-xs font-medium text-gray-600">Date</label><input id="activity-date" name="date" value="{{ request('date') }}" type="date" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700"></div>
                <div class="flex items-center gap-3"><button type="submit" class="rounded-lg bg-[#071f45] px-4 py-2 text-xs font-semibold text-white hover:bg-[#0a2d5e]">Apply filters</button><a href="{{ route('admin.history') }}" class="text-xs text-gray-500 hover:underline">Clear</a></div>
            </form>
            <div class="mt-4 overflow-x-auto rounded-lg border border-gray-100">
                <table class="w-full min-w-[640px] text-left">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500"><tr><th scope="col" class="px-4 py-3">Date &amp; time</th><th scope="col" class="px-4 py-3">User</th><th scope="col" class="px-4 py-3">Action</th><th scope="col" class="px-4 py-3">Details</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 text-xs text-gray-700">
                        @forelse ($activities as $activity)
                            <tr><td class="whitespace-nowrap px-4 py-3">{{ $systemSettings->formatDate($activity->created_at) }}</td><td class="px-4 py-3">{{ trim($activity->handler?->information?->first_name.' '.$activity->handler?->information?->last_name) ?: 'Unknown user' }}</td><td class="px-4 py-3">{{ $activity->action_type }}</td><td class="px-4 py-3">{{ $activity->description ?: $activity->entity_type.' #'.$activity->entity_id }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-14 text-center"><span class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-gray-50 text-gray-400"><i class="ti ti-clipboard-list text-2xl" aria-hidden="true"></i></span><p class="mt-4 text-sm font-semibold text-gray-800">No activity records found</p><p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-gray-500">Recorded actions will appear here. Try clearing the filters.</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $activities->links() }}
        </x-card>
    </div>
@endsection
