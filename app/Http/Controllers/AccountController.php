<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserAccount;
use App\Traits\LogsTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    use LogsTransactions;

    public function updatePassword(Request $request)
    {
        try {
            $validated = $request->validate([
                'current_password' => 'required|string|max:255',
                'password' => 'required|string|min:8|max:255|confirmed|different:current_password',
            ]);

            DB::transaction(function () use ($request, $validated) {
                $user = User::where('status', 'Active')->findOrFail($request->session()->get('user_id'));
                $account = UserAccount::lockForUpdate()->findOrFail($user->user_acc_id);
                if (! Hash::check($validated['current_password'], $account->password_hash)) {
                    throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
                }

                $account->update(['password_hash' => Hash::make($validated['password'])]);
                $this->logTransaction('Staff Password Updated', 'User', $user->user_id, 'Changed own account password.');
            });
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $exception->errors()], 422);
            }

            // Never flash any password field, including this custom current-password field.
            return back()->withErrors($exception->errors());
        }

        $request->session()->regenerate();
        $message = 'Password changed successfully.';
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->route($request->session()->get('role') === 'admin' ? 'admin.profile' : 'profile')->with('success', $message);
    }
}
