<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserAccount;
use App\Traits\LogsTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    use LogsTransactions;

    public function updatePassword(Request $request)
    {
        $token = Str::random(64);

        try {
            $validated = $request->validate([
                'current_password' => 'required|string|max:255',
                'password' => 'required|string|min:8|max:255|confirmed|different:current_password',
            ]);

            DB::transaction(function () use ($request, $validated, $token) {
                $user = User::where('status', 'Active')->findOrFail($request->session()->get('user_id'));
                $account = UserAccount::forCurrentSession($request)->lockForUpdate()->find($user->user_acc_id);
                abort_unless($account, 401);
                if (! Hash::check($validated['current_password'], $account->password_hash)) {
                    throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
                }

                $account->forceFill([
                    'password_hash' => Hash::make($validated['password']),
                    'active_session_hash' => UserAccount::sessionHash($token, $request),
                    'active_session_last_activity' => now()->timestamp,
                ])->save();
                $this->logTransaction('Staff Password Updated', 'User', $user->user_id, 'Changed own account password.');
            });
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $exception->errors()], 422);
            }

            // Never flash any password field, including this custom current-password field.
            return back()->withErrors($exception->errors());
        }

        $request->session()->regenerate(true);
        $request->session()->put('active_session_token', $token);
        $message = 'Password changed successfully.';
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->route($request->session()->get('role') === 'admin' ? 'admin.profile' : 'profile')->with('success', $message);
    }
}
