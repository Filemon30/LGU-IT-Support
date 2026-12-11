<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserAccount;
use App\Support\BrowserSession;
use App\Traits\LogsTransactions;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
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

    public function authorizeBroadcast(Request $request): mixed
    {
        $request->validate([
            'channel_name' => 'required|string|max:200|starts_with:private-',
            'socket_id' => ['required', 'string', 'max:80', 'regex:/^\d+\.\d+$/'],
        ]);

        $request->setUserResolver(fn () => new GenericUser([
            'id' => $request->session()->get('user_id'),
            'role' => $request->session()->get('role'),
        ]));

        return Broadcast::auth($request);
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
                ->where('users.status', 'Active')
                ->join('roles', 'roles.role_id', '=', 'users.role_id')
                ->join('user_informations', 'user_informations.user_info_id', '=', 'users.user_info_id')
                ->useWritePdo()
                ->first(['users.user_id', 'users.staff_ref_num', 'roles.role_name',
                    'user_informations.first_name', 'user_informations.last_name']);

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
        $eligibleAccount = UserAccount::whereKey($account->getKey())
            ->where('password_hash', $account->password_hash)
            ->whereHas('user', fn ($query) => $query->whereKey($user->getKey())->where('status', 'Active'));

        // A reported tab closure frees the account even though the old
        // server-side session row has not been touched yet. After the grace
        // period any browser may claim it. Inside the grace period only the
        // session that reported the closure waits, because a refresh or
        // navigation would still send that same session. A restarted browser
        // (even one that already received a fresh guest session from the
        // landing page) may sign in immediately.
        $closedAt = BrowserSession::closingStartedAt($account->getKey());
        $session = $request->session();
        $sameSessionReportedClosure = $session->get('logged_in') === true
            && (string) $session->get('user_acc_id') === (string) $account->getKey();
        $mayReplaceClosingSession = $closedAt !== null
            && (! $sameSessionReportedClosure || $now->timestamp - $closedAt >= BrowserSession::closeGrace());

        $claimed = DB::transaction(function () use ($eligibleAccount, $user, $account, $request, $token, $now, $mayReplaceClosingSession) {
            // The single conditional write arbitrates concurrent sign-ins across devices.
            $eligible = clone $eligibleAccount;

            if (! $mayReplaceClosingSession) {
                $eligible->whereNot(fn ($query) => $query->withActiveSession($now));
            }

            $claimed = $eligible->update([
                'active_session_hash' => UserAccount::sessionHash($token, $request),
                'active_session_last_activity' => null,
                'last_login_at' => $now,
            ]);

            if ($claimed) {
                BrowserSession::forgetClosing($account->getKey());
                $this->logTransaction('User Login', 'User', $user->user_id, 'Signed in.', handledBy: $user->user_id);
            }

            return $claimed;
        });

        if (! $claimed) {
            if (! $eligibleAccount->withActiveSession($now)->useWritePdo()->exists()) {
                return $this->invalidCredentials();
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Your account is currently signed in on another browser or device. Please sign out from your existing session before signing in again.',
            ])->with('login_error_title', 'Account Already Signed In')->onlyInput('email');
        }

        $role = strtolower($user->role_name);
        $request->session()->regenerate(true);
        $request->session()->put([
            'logged_in' => true,
            'user_id' => $user->user_id,
            'user_acc_id' => $account->getKey(),
            'active_session_token' => $token,
            'role' => $role,
            'user_name' => $user->first_name.' '.$user->last_name,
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

        BrowserSession::forgetClosing($session->get('user_acc_id'));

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
