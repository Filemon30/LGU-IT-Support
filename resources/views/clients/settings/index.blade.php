@extends('layouts.app')

@section('title', 'Settings')

@section('content')
    <div class="mt-2.5 space-y-6">

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-user-cog text-xl" aria-hidden="true"></i></span>
                        <div><h2 class="text-sm font-semibold text-gray-900">Account settings</h2><p class="mt-1 text-xs text-gray-500">Your current account information.</p></div>
                    </div>
                    <dl class="grid gap-x-6 gap-y-5 pt-5 sm:grid-cols-2">
                        <div><dt class="text-xs font-medium text-gray-500">Name</dt><dd class="mt-1.5 break-words text-sm font-semibold text-gray-900">{{ session('user_name') ?: 'Not available' }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Role</dt><dd class="mt-1.5 text-sm font-semibold text-gray-900">{{ ucfirst((string) session('role', 'staff')) }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Staff reference number</dt><dd class="mt-1.5 break-words text-sm font-semibold text-gray-900">{{ session('staff_ref_num') ?: 'Not available' }}</dd></div>
                    </dl>
                </x-card>

                <x-card :fill="false">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-bell text-xl" aria-hidden="true"></i></span>
                        <div><h2 class="text-sm font-semibold text-gray-900">Notifications</h2><p class="mt-1 text-xs leading-relaxed text-gray-500">Ticket assignments and updates appear in your notification panel.</p></div>
                    </div>
                    <div class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                        <div class="flex items-start justify-between gap-4"><div><p class="text-xs font-semibold text-gray-800">Ticket assignments</p><p class="mt-1 text-xs text-gray-500">Check the bell in the header for new assignments.</p></div><i class="ti ti-ticket text-lg text-gray-400" aria-hidden="true"></i></div>
                        <div class="flex items-start justify-between gap-4"><div><p class="text-xs font-semibold text-gray-800">Notification history</p><p class="mt-1 text-xs text-gray-500">Open the notification panel to review and mark messages as read.</p></div><i class="ti ti-checks text-lg text-gray-400" aria-hidden="true"></i></div>
                    </div>
                </x-card>

                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-shield-lock text-xl" aria-hidden="true"></i></span>
                        <div><h2 class="text-sm font-semibold text-gray-900">Security</h2><p class="mt-1 text-xs text-gray-500">Information about your account security.</p></div>
                    </div>
                    <div class="space-y-4 pt-4">
                        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <div><p class="text-xs font-semibold text-gray-800">Password</p><p class="mt-1 text-xs leading-relaxed text-gray-500">Change your password securely from your profile.</p></div>
                            <a href="{{ route('profile') }}" class="inline-flex w-fit shrink-0 items-center gap-1 text-xs font-semibold text-[#071f45] hover:underline">View profile <i class="ti ti-arrow-right" aria-hidden="true"></i></a>
                        </div>
                        <div class="border-t border-gray-100 pt-4"><p class="text-xs font-semibold text-gray-800">Signed-in session</p><p class="mt-1 text-xs leading-relaxed text-gray-500">Sign out when you finish using a shared device.</p></div>
                    </div>
                </x-card>

                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-adjustments-horizontal text-xl" aria-hidden="true"></i></span>
                        <div><h2 class="text-sm font-semibold text-gray-900">Application preferences</h2><p class="mt-1 text-xs text-gray-500">Display and notification preferences.</p></div>
                    </div>
                    <dl class="space-y-3 pt-4 text-xs text-gray-700">
                        <div><dt class="font-semibold">System display name</dt><dd class="mt-1">{{ $systemSettings->system_name }}</dd></div>
                        <div><dt class="font-semibold">Activity log time zone</dt><dd class="mt-1">{{ $systemSettings->timezone }}</dd></div>
                        <div><dt class="font-semibold">New-ticket alerts</dt><dd class="mt-1">{{ $systemSettings->ticket_alerts ? 'Enabled' : 'Disabled' }}</dd></div>
                    </dl>
                    <p class="pt-4 text-xs leading-relaxed text-gray-500">Application preferences are managed by the administrator.</p>
                </x-card>
            </div>

            <div class="space-y-6">
            <x-card :fill="false">
                <h2 class="text-sm font-semibold text-gray-900">Quick links</h2>
                <div class="divide-y divide-gray-100">
                    <a href="{{ route('profile') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-user text-base" aria-hidden="true"></i> My profile</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                    <a href="{{ route('tickets.index') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-ticket text-base" aria-hidden="true"></i> My tickets</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                    <a href="{{ route('history') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-history text-base" aria-hidden="true"></i> Ticket history</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                </div>
            </x-card>
            <div class="rounded-xl border border-blue-100 bg-blue-50 p-4 h-fit">
                <div class="flex items-start gap-3">
                    <i class="ti ti-info-circle mt-0.5 text-lg text-blue-700" aria-hidden="true"></i>
                    <div><h2 class="text-xs font-semibold text-blue-900">Need help with your account?</h2><p class="mt-1.5 text-xs leading-relaxed text-blue-800">Contact your administrator to change account details or reset your password.</p></div>
                </div>
            </div>
            </div>
        </div>
    </div>
@endsection
