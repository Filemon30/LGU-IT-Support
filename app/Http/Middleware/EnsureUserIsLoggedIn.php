<?php

namespace App\Http\Middleware;

use App\Models\UserAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsLoggedIn
{
    public function handle(
        Request $request,
        Closure $next,
        string $mode = 'auth'
    ): Response {

        $session = $request->session();
        $isLoggedIn = false;

        if ($session->get('logged_in') === true) {
            $now = now();
            $currentSession = UserAccount::forCurrentSession($request)
                ->withActiveSession($now)
                ->whereHas('user', fn ($query) => $query->whereKey($session->get('user_id'))
                    ->where('status', 'Active')
                    ->whereHas('role', fn ($role) => $role->whereRaw('LOWER(role_name) = ?', [$session->get('role')])));

            $updated = (clone $currentSession)->where(fn ($query) => $query
                ->whereNull('active_session_last_activity')->orWhere('active_session_last_activity', '<', $now->timestamp))
                ->toBase()->update(['active_session_last_activity' => $now->timestamp]);

            // Another request from the same browser may have already recorded this second.
            $isLoggedIn = $updated || $currentSession->useWritePdo()->exists();

            if (! $isLoggedIn) {
                // A mismatched browser must not destroy the original browser's session.
                $session->flush();
                $session->regenerate();
            }
        }

        if ($mode === 'auth' && ! $isLoggedIn) {
            // Livewire's persistent middleware also needs to stop processing here.
            abort(response()->view('error.401', [], 401));
        }

        if ($mode === 'guest' && $isLoggedIn) {
            return redirect()->route($session->get('role') === 'admin' ? 'admin.dashboard' : 'dashboard');
        }

        if ($mode === 'guest' && $request->isMethod('GET') && ! $session->hasAny(['errors', 'from_logout'])) {
            $referrerHost = parse_url((string) $request->header('referer'), PHP_URL_HOST);

            if ($referrerHost !== $request->getHost()) {
                return redirect()->route('home');
            }
        }

        return $next($request);
    }
}
