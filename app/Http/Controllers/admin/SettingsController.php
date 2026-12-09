<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Traits\LogsTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    use LogsTransactions;

    public function update(Request $request)
    {
        if (! Schema::hasTable('system_settings')) {
            $message = 'System settings are unavailable. Please run php artisan migrate to finish database setup.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 503);
            }

            return back()->withErrors(['settings' => $message]);
        }

        try {
            $validated = $request->validate([
                'system_name' => 'required|string|max:100',
                'timezone' => 'required|in:Asia/Manila,UTC',
                'date_format' => 'required|in:mdy,dmy,ymd',
                'ticket_alerts' => 'sometimes|boolean',
                'alert_sound' => 'sometimes|boolean',
            ]);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $exception->errors()], 422);
            }

            throw $exception;
        }

        $validated['ticket_alerts'] = $request->boolean('ticket_alerts');
        $validated['alert_sound'] = $request->boolean('alert_sound');
        DB::transaction(function () use ($validated) {
            $settings = SystemSetting::firstOrCreate(['setting_id' => 1]);
            $settings = SystemSetting::lockForUpdate()->findOrFail($settings->setting_id);
            $old = $settings->only(array_keys($validated));
            $settings->update($validated);
            $this->logTransaction('System Preferences Updated', 'System Settings', 1, 'Updated system display and ticket alert preferences.', $old, $validated);
        });

        $message = 'Preferences saved successfully.';
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->route('admin.settings')->with('success', $message);
    }
}
