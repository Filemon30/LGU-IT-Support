@extends('layouts.app')

@section('title', 'Profile')

@section('content')
    @php
        $profileName = trim($user->information?->first_name.' '.$user->information?->last_name) ?: 'Administrator';
        $profileRole = $user->role?->role_name ?? 'Admin';
        $reference = $user->staff_ref_num ?: 'Not available';
        $initials = collect(preg_split('/\s+/', $profileName))->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('');
    @endphp

    <div class="mt-2.5 space-y-6">
        <x-form_feedback />
        <x-card :fill="false">
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex min-w-0 items-center gap-4">
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-[#e0ebfd] text-xl font-bold uppercase text-[#071f45]" aria-hidden="true">{{ $initials }}</div>
                    <div class="min-w-0"><h1 class="break-words text-lg font-bold text-gray-900">{{ $profileName }}</h1><p class="mt-1 text-sm text-gray-500">{{ $profileRole }} &middot; IT Support</p><p class="mt-1 text-xs text-gray-400">{{ $reference }}</p></div>
                </div>
                <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-green-200 bg-green-50 px-3 py-1.5 text-xs font-semibold text-green-700"><i class="ti ti-shield-check" aria-hidden="true"></i> Signed in</span>
            </div>
        </x-card>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-user text-xl" aria-hidden="true"></i></span><div><h2 class="text-sm font-semibold text-gray-900">Personal Information</h2><p class="mt-1 text-xs text-gray-500">Your administrator profile details.</p></div></div>
                    <dl class="grid gap-x-6 gap-y-5 pt-5 sm:grid-cols-2">
                        <div><dt class="text-xs font-medium text-gray-500">Full name</dt><dd class="mt-1.5 break-words text-sm font-semibold text-gray-900">{{ $profileName }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Staff reference number</dt><dd class="mt-1.5 break-words text-sm font-semibold text-gray-900">{{ $reference }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Email address</dt><dd class="mt-1.5 break-words text-sm text-gray-700">{{ $user->account?->email ?: 'Not available' }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Contact number</dt><dd class="mt-1.5 text-sm text-gray-700">{{ $user->information?->contact_number ?: 'Not available' }}</dd></div>
                    </dl>
                </x-card>

                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-lock-password text-xl" aria-hidden="true"></i></span><div><h2 class="text-sm font-semibold text-gray-900">Change Password</h2><p class="mt-1 text-xs text-gray-500">Update your account password.</p></div></div>
                    <form method="POST" action="{{ route('admin.profile.password') }}">
                        @csrf
                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2"><label for="admin-current-password" class="mb-1.5 block text-xs font-semibold text-gray-700">Current password</label><input id="admin-current-password" name="current_password" type="password" autocomplete="current-password" required maxlength="255" placeholder="Enter current password" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-500"></div>
                            <div><label for="admin-new-password" class="mb-1.5 block text-xs font-semibold text-gray-700">New password</label><input id="admin-new-password" name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="255" placeholder="Enter new password" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-500"></div>
                            <div><label for="admin-confirm-password" class="mb-1.5 block text-xs font-semibold text-gray-700">Confirm new password</label><input id="admin-confirm-password" name="password_confirmation" type="password" autocomplete="new-password" required minlength="8" maxlength="255" placeholder="Confirm new password" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-500"></div>
                        </div>
                        <div class="mt-4 flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center"><p class="text-xs leading-relaxed text-gray-500">Use at least 8 characters and choose a password you have not used before.</p><button type="submit" class="shrink-0 rounded-lg bg-[#071f45] px-4 py-2 text-xs font-semibold text-white hover:bg-[#0a2d5e]">Change Password</button></div>
                    </form>
                </x-card>
            </div>

            <div class="space-y-6">
                <x-card :fill="false">
                    <div class="flex items-center gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-shield-lock text-xl" aria-hidden="true"></i></span><div><h2 class="text-sm font-semibold text-gray-900">Account</h2><p class="mt-1 text-xs text-gray-500">Your account details</p></div></div>
                    <dl class="mt-5 space-y-4 border-t border-gray-100 pt-4"><div class="flex items-center justify-between gap-3"><dt class="text-xs text-gray-500">Account type</dt><dd class="text-xs font-semibold text-gray-900">{{ $profileRole }}</dd></div><div class="flex items-center justify-between gap-3"><dt class="text-xs text-gray-500">Session</dt><dd class="text-xs font-semibold text-green-700">Signed in</dd></div></dl>
                </x-card>
                <x-card :fill="false">
                    <h2 class="text-sm font-semibold text-gray-900">Quick links</h2>
                    <div class="divide-y divide-gray-100"><a href="{{ route('admin.dashboard') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-layout-dashboard text-base" aria-hidden="true"></i> Dashboard</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a><a href="{{ route('admin.history') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-history text-base" aria-hidden="true"></i> Activity logs</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a><a href="{{ route('admin.settings') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-settings text-base" aria-hidden="true"></i> Settings</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a></div>
                </x-card>
            </div>
        </div>
    </div>
@endsection
