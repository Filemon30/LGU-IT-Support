<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserAccount;
use App\Traits\LogsTransactions;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

class AuthController extends Controller
{
    use LogsTransactions;

    /**
     * Show the login form.
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Handle a login request.
     */
    public function login(Request $request)
    {
        $request->validate([

            'email' => [
                'required',
                'email',
                'regex:/^[^\s@]+@biringancity\.gov\.ph$/i',
            ],

            'password' => [
                'required',
                'string',
            ],

        ], [

            'email.required' => 'Must not be Empty',

            'email.regex' => 'Invalid email',

            'password.required' => 'Must not be Empty',

        ]);

        $email = strtolower($request->input('email'));

        $account = UserAccount::where('email', $email)->useWritePdo()->first();
        $user = (new Timebox)->call(function (Timebox $timebox) use ($account, $request) {
            if (! $account) {
                // Perform comparable password work when the email is unknown.
                Hash::make('invalid-login');

                return null;
            }

            if (! Hash::check($request->input('password'), $account->password_hash)) {
                return null;
            }

            $user = User::where('user_acc_id', $account->user_acc_id)
                ->where('status', 'Active')
                ->with('role', 'information')
                ->useWritePdo()
                ->first();

            if ($user) {
                $timebox->returnEarly();
            }

            return $user;
        }, 300_000);

        if (! $user) {
            return $this->invalidCredentials();
        }

        $token = Str::random(64);
        $now = now();
        $cutoff = UserAccount::sessionCutoff($now->timestamp);
        $eligibleAccount = UserAccount::whereKey($account->getKey())
            ->where('password_hash', $account->password_hash)
            ->whereHas('user', fn ($query) => $query->whereKey($user->getKey())->where('status', 'Active'));

        $claimed = DB::transaction(function () use ($eligibleAccount, $user, $request, $token, $now, $cutoff) {
            // The single conditional write arbitrates concurrent sign-ins across devices.
            $claimed = (clone $eligibleAccount)
                ->where(fn ($query) => $query->whereNull('active_session_hash')
                    ->orWhere('active_session_last_activity', '<=', $cutoff))
                ->update([
                    'active_session_hash' => UserAccount::sessionHash($token, $request),
                    'active_session_last_activity' => $now->timestamp,
                    'last_login_at' => $now,
                ]);

            if ($claimed) {
                $this->logTransaction('User Login', 'User', $user->user_id, 'Signed in.', handledBy: $user->user_id);
            }

            return $claimed;
        });

        if (! $claimed) {
            if (! $eligibleAccount->useWritePdo()->exists()) {
                return $this->invalidCredentials();
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your account is currently signed in on another browser or device. Please sign out from your existing session before signing in again.',
            ])->with('login_error_title', 'Account Already Signed In')->onlyInput('email');
        }

        $role = strtolower($user->role->role_name);
        $request->session()->regenerate(true);
        $request->session()->put([
            'logged_in' => true,
            'user_id' => $user->user_id,
            'user_acc_id' => $account->getKey(),
            'active_session_token' => $token,
            'role' => $role,
            'user_name' => $user->information->first_name.' '.$user->information->last_name,
            'staff_ref_num' => $user->staff_ref_num,
        ]);

        $dashboardRoute =
            $role === 'admin'
                ? 'admin.dashboard'
                : 'dashboard';

        return redirect()
            ->route($dashboardRoute);
    }

    /**
     * Log the user out.
     */
    public function logout(Request $request)
    {
        $session = $request->session();
        $userId = $session->get('logged_in') === true ? $session->get('user_id') : null;

        $released = $userId !== null && UserAccount::forCurrentSession($request)->toBase()->update([
            'active_session_hash' => null,
            'active_session_last_activity' => null,
        ]);

        // Only the account's current browser can destroy its stored session.
        $session->flush();
        $session->migrate($released);
        $session->regenerateToken();

        if ($released) {
            try {
                if (User::whereKey($userId)->exists()) {
                    $this->logTransaction('User Logout', 'User', $userId, 'Signed out.', handledBy: $userId);
                }
            } catch (QueryException $exception) {
                // Let sign-out finish even when the audit write fails.
                report($exception);
            }
        }

        return redirect()
            ->route('login')
            ->with(
                'from_logout',
                true
            );
    }

    private function invalidCredentials(): RedirectResponse
    {
        return redirect()->route('login')
            ->withErrors(['email' => 'Invalid email or password.'])
            ->onlyInput('email');
    }
}
