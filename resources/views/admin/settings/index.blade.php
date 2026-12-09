@extends('layouts.app')

@section('title', 'Administration Settings')

@section('content')

    <div class="mt-2.5 space-y-6">
        <x-form_feedback />

        <div class="grid items-start gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-user-cog text-xl" aria-hidden="true"></i></span>
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">Administrator account</h2>
                            <p class="mt-1 text-xs text-gray-500">Details for your current session.</p>
                        </div>
                    </div>
                    <dl class="grid gap-x-6 gap-y-5 pt-5 sm:grid-cols-2">
                        <div><dt class="text-xs font-medium text-gray-500">Name</dt><dd class="mt-1.5 break-words text-sm font-semibold text-gray-900">{{ session('user_name') ?: 'Not available' }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Role</dt><dd class="mt-1.5 text-sm font-semibold text-gray-900">{{ ucfirst((string) session('role', 'admin')) }}</dd></div>
                        <div><dt class="text-xs font-medium text-gray-500">Staff reference number</dt><dd class="mt-1.5 break-words text-sm font-semibold text-gray-900">{{ session('staff_ref_num') ?: 'Not available' }}</dd></div>
                    </dl>
                    <a href="{{ route('admin.profile') }}" class="mt-5 inline-flex w-fit items-center gap-1 text-xs font-semibold text-[#071f45] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#071f45]">View profile <i class="ti ti-arrow-right" aria-hidden="true"></i></a>
                </x-card>

                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-shield-lock text-xl" aria-hidden="true"></i></span>
                        <div><h2 class="text-sm font-semibold text-gray-900">Security and access</h2><p class="mt-1 text-xs text-gray-500">Account security and staff access management.</p></div>
                    </div>
                    <div class="divide-y divide-gray-100">
                        <div class="flex flex-col justify-between gap-3 py-4 sm:flex-row sm:items-center">
                            <div><h3 class="text-xs font-semibold text-gray-800">Password</h3><p class="mt-1 text-xs leading-relaxed text-gray-500">Change your password securely from your profile.</p></div>
                            <a href="{{ route('admin.profile') }}" class="inline-flex w-fit shrink-0 items-center gap-1 text-xs font-semibold text-[#071f45] hover:underline">View profile <i class="ti ti-arrow-right" aria-hidden="true"></i></a>
                        </div>
                        <div class="flex flex-col justify-between gap-3 py-4 sm:flex-row sm:items-center">
                            <div><h3 class="text-xs font-semibold text-gray-800">Staff accounts</h3><p class="mt-1 text-xs leading-relaxed text-gray-500">Manage staff records and account access.</p></div>
                            <a href="{{ route('admin.staff') }}" class="inline-flex w-fit shrink-0 items-center gap-1 text-xs font-semibold text-[#071f45] hover:underline">Manage staff <i class="ti ti-arrow-right" aria-hidden="true"></i></a>
                        </div>
                        <div class="pt-4"><h3 class="text-xs font-semibold text-gray-800">Session security</h3><p class="mt-1 text-xs leading-relaxed text-gray-500">Sign out when you finish using a shared device.</p></div>
                    </div>
                </x-card>

                <x-card :fill="false">
                    <div class="flex items-start gap-3 border-b border-gray-100 pb-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-bell text-xl" aria-hidden="true"></i></span>
                        <div><h2 class="text-sm font-semibold text-gray-900">Notifications</h2><p class="mt-1 text-xs text-gray-500">Stay informed about ticket activity.</p></div>
                    </div>
                    <div class="space-y-4 pt-4">
                        <div><h3 class="text-xs font-semibold text-gray-800">Notification panel</h3><p class="mt-1 text-xs leading-relaxed text-gray-500">Use the bell in the header to review and mark notifications as read.</p></div>
                        <div class="border-t border-gray-100 pt-4"><h3 class="text-xs font-semibold text-gray-800">Notification preferences</h3><p class="mt-1 text-xs leading-relaxed text-gray-500">Manage ticket pop-up alerts and sounds under System preferences below. Notifications remain available in the bell panel.</p></div>
                    </div>
                </x-card>

                <x-card :fill="false">
                    <form method="POST" action="{{ route('admin.settings.update') }}">
                    @csrf
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#071f45]"><i class="ti ti-adjustments-horizontal text-xl" aria-hidden="true"></i></span>
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900">System preferences</h2>
                                <p class="mt-1 text-xs text-gray-500">Manage application display and alert options.</p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700"><i class="ti ti-settings" aria-hidden="true"></i> System-wide</span>
                    </div>

                    <div id="preferences-preview-notice" class="mt-4 flex items-start gap-2 rounded-lg border border-blue-100 bg-blue-50 px-3 py-3 text-xs leading-relaxed text-blue-900">
                        <i class="ti ti-info-circle mt-0.5 shrink-0 text-base" aria-hidden="true"></i>
                        <p>Preferences apply after saving. Date options control activity log displays; stored timestamps remain unchanged.</p>
                    </div>

                    <fieldset class="mt-5" aria-describedby="preferences-preview-notice">
                        <legend class="text-xs font-semibold text-gray-900">General display</legend>
                        <p class="mt-1 text-xs text-gray-500">Choose how system information is displayed.</p>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="preview-system-name" class="mb-1.5 block text-xs font-semibold text-gray-700">System display name</label>
                                <input id="preview-system-name" name="system_name" value="{{ old('system_name', $systemSettings->system_name) }}" required type="text" maxlength="100" autocomplete="off" placeholder="Enter a display name" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400 outline-none transition focus:border-[#071f45] focus:ring-2 focus:ring-blue-100">
                            </div>
                            <div>
                                <label for="preview-timezone" class="mb-1.5 block text-xs font-semibold text-gray-700">Time zone</label>
                                <select id="preview-timezone" name="timezone" required class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 outline-none transition focus:border-[#071f45] focus:ring-2 focus:ring-blue-100">
                                    <option value="Asia/Manila" @selected(old('timezone', $systemSettings->timezone) === 'Asia/Manila')>Asia/Manila (UTC+08:00)</option>
                                    <option value="UTC" @selected(old('timezone', $systemSettings->timezone) === 'UTC')>UTC (UTC+00:00)</option>
                                </select>
                            </div>
                            <div>
                                <label for="preview-date-format" class="mb-1.5 block text-xs font-semibold text-gray-700">Date format</label>
                                <select id="preview-date-format" name="date_format" required class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 outline-none transition focus:border-[#071f45] focus:ring-2 focus:ring-blue-100">
                                    <option value="mdy" @selected(old('date_format', $systemSettings->date_format) === 'mdy')>MM/DD/YYYY</option>
                                    <option value="dmy" @selected(old('date_format', $systemSettings->date_format) === 'dmy')>DD/MM/YYYY</option>
                                    <option value="ymd" @selected(old('date_format', $systemSettings->date_format) === 'ymd')>YYYY-MM-DD</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="mt-5 border-t border-gray-100 pt-5" aria-describedby="preferences-preview-notice">
                        <legend class="sr-only">Ticket monitoring preferences</legend>
                        <h3 class="text-xs font-semibold text-gray-900">Ticket monitoring</h3>
                        <p class="mt-1 text-xs text-gray-500">Choose options for dashboard alerts.</p>

                        <div class="mt-4 space-y-4">
                            <label for="preview-ticket-alerts" class="flex cursor-pointer items-start gap-3">
                                <input type="hidden" name="ticket_alerts" value="0">
                                <input id="preview-ticket-alerts" name="ticket_alerts" value="1" type="checkbox" @checked(old('ticket_alerts', $systemSettings->ticket_alerts)) class="mt-0.5 h-4 w-4 shrink-0 rounded border-gray-300 text-[#071f45] focus:ring-blue-300">
                                <span><span class="block text-xs font-semibold text-gray-800">New-ticket alerts</span><span class="mt-1 block text-xs leading-relaxed text-gray-500">Show an alert when a new ticket is submitted.</span></span>
                            </label>
                            <label for="preview-alert-sound" class="flex cursor-pointer items-start gap-3">
                                <input type="hidden" name="alert_sound" value="0">
                                <input id="preview-alert-sound" name="alert_sound" value="1" type="checkbox" @checked(old('alert_sound', $systemSettings->alert_sound)) class="mt-0.5 h-4 w-4 shrink-0 rounded border-gray-300 text-[#071f45] focus:ring-blue-300">
                                <span><span class="block text-xs font-semibold text-gray-800">Alert sound</span><span class="mt-1 block text-xs leading-relaxed text-gray-500">Play a sound for ticket monitoring alerts.</span></span>
                            </label>
                        </div>
                    </fieldset>

                    <div class="mt-5 flex flex-col gap-3 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs leading-relaxed text-gray-500">Changes apply on the next page load. Sounds require browser interaction.</p>
                        <button type="submit" aria-describedby="preferences-preview-notice" class="w-fit rounded-lg bg-[#071f45] px-4 py-2 text-xs font-semibold text-white hover:bg-[#0a2d5e]">Save preferences</button>
                    </div>
                    </form>
                </x-card>
            </div>

            <div class="space-y-6">
                <x-card :fill="false">
                    <h2 class="text-sm font-semibold text-gray-900">Management tools</h2>
                    <p class="mt-1 text-xs text-gray-500">Open an existing administration page.</p>
                    <div class="mt-2 divide-y divide-gray-100">
                        <a href="{{ route('admin.staff') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-users text-base" aria-hidden="true"></i> Staff</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        <a href="{{ route('admin.barangays') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-building-community text-base" aria-hidden="true"></i> Barangays</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        <a href="{{ route('admin.offices') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-building-bank text-base" aria-hidden="true"></i> Offices and divisions</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        <a href="{{ route('admin.services') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-category text-base" aria-hidden="true"></i> Services and issues</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        <a href="{{ route('admin.reports') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-chart-bar text-base" aria-hidden="true"></i> Reports</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                        <a href="{{ route('admin.history') }}" class="flex items-center justify-between gap-3 py-3 text-xs font-medium text-gray-700 hover:text-[#071f45]"><span class="flex items-center gap-2"><i class="ti ti-history text-base" aria-hidden="true"></i> Activity logs</span><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                    </div>
                </x-card>
                <div class="rounded-xl border border-blue-100 bg-blue-50 p-4">
                    <div class="flex items-start gap-3"><i class="ti ti-info-circle mt-0.5 text-lg text-blue-700" aria-hidden="true"></i><div><h2 class="text-xs font-semibold text-blue-900">About this page</h2><p class="mt-1.5 text-xs leading-relaxed text-blue-800">System preferences are saved to the database and apply to signed-in users. Links open the existing management pages.</p></div></div>
                </div>
            </div>
        </div>
    </div>

@endsection
