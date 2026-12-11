@extends('layouts.app')

@section('title', 'History')

@section('content')
    <div class="mt-2.5 space-y-6">
        <x-card>
            <div class="flex flex-col gap-2 border-b border-gray-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-history text-xl" aria-hidden="true"></i></span>
                    <div><h2 class="text-sm font-semibold text-gray-900">Activity history</h2><p class="mt-1 text-xs text-gray-500">A record of your ticket activity.</p></div>
                </div>
            </div>
            @if ($history->isEmpty())
            <div class="flex flex-col items-center px-4 py-14 text-center">
                <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-50 text-gray-400"><i class="ti ti-clipboard-list text-2xl" aria-hidden="true"></i></span>
                <h3 class="mt-4 text-sm font-semibold text-gray-800">No ticket activity yet</h3>
                <p class="mt-1 max-w-sm text-xs leading-relaxed text-gray-500">Status updates for your assigned tickets will appear here.</p>
                <a href="{{ route('tickets.index') }}" class="mt-5 inline-flex items-center gap-2 rounded-lg bg-[#071f45] px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-[#0a2d5e] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#071f45]">
                    View my tickets <i class="ti ti-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-xs text-gray-700">
                        <thead class="bg-gray-50 font-semibold text-gray-500"><tr><th class="px-4 py-3" scope="col">Date &amp; time</th><th class="px-4 py-3" scope="col">Ticket</th><th class="px-4 py-3" scope="col">Status change</th><th class="px-4 py-3" scope="col">Changed by</th><th class="px-4 py-3" scope="col">Remarks</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($history as $entry)
                                <tr><td class="whitespace-nowrap px-4 py-3">{{ $systemSettings->formatDate($entry->created_at) }}</td><td class="px-4 py-3">{{ $entry->ticket->ticket_ref_num }}</td><td class="px-4 py-3">{{ $entry->old_status ?: 'New' }} &rarr; {{ $entry->new_status }}</td><td class="px-4 py-3">{{ trim($entry->changer?->information?->first_name.' '.$entry->changer?->information?->last_name) ?: 'Unknown user' }}</td><td class="px-4 py-3">{{ $entry->remarks ?: '-' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $history->links() }}
            @endif
        </x-card>
    </div>
@endsection
