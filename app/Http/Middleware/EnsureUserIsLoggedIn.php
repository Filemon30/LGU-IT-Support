<?php

namespace App\Http\Middleware;

use App\Models\UserAccount;
use App\Support\BrowserSession;
use Carbon\CarbonInterface;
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
        $lifecycleExpired = false;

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
                $owned = UserAccount::forCurrentSession($request)->useWritePdo()->exists();
                $heartbeatExpired = $owned
                    && BrowserSession::enabled()
                    && BrowserSession::expiration() > 0
                    && $this->withinSessionLifetime($request, $now);

                if ($heartbeatExpired) {
                    // The browser stopped sending heartbeats (closed tab, crash,
                    // or lost connection). Release the account and destroy the
                    // server-side session instead of leaving it reusable.
                    $this->invalidate($request, release: true);
                    $lifecycleExpired = true;
                } else {
                    // A mismatched browser or an expired session must not destroy
                    // the original browser's session.
                    $session->flush();
                    $session->regenerate();
                }
            } elseif (BrowserSession::enabled()) {
                $closedAt = (int) $session->get(BrowserSession::CLOSED_AT, 0);

                // The account-level closure cache is a second copy of the same
                // signal. If the session write was lost but the cache was not,
                // an explicit visit to the sign-in page still ends the session.
                if ($closedAt === 0 && $mode === 'guest') {
                    $closedAt = (int) (BrowserSession::closingStartedAt($session->get('user_acc_id')) ?? 0);
                }

                if ($closedAt > 0) {
                    $graceExpired = $now->timestamp - $closedAt > BrowserSession::closeGrace();

                    if ($graceExpired || $mode === 'guest') {
                        // No request arrived during the closure grace period, or
                        // the browser opened the sign-in page. In both cases the
                        // old session must not be revived: release the account
                        // and show the login form even inside the grace period.
                        $this->invalidate($request, release: true);
                        $isLoggedIn = false;
                        $lifecycleExpired = true;
                    } elseif (! $request->routeIs('session.tab.close')) {
                        // A refresh, navigation, form post, or heartbeat arrived
                        // inside the grace period: the tab is still in use.
                        $session->forget([BrowserSession::CLOSED_AT, BrowserSession::CLOSING_TAB]);
                        BrowserSession::forgetClosing($session->get('user_acc_id'));
                    }
                }
            }
        }

        if ($mode === 'auth' && ! $isLoggedIn) {
            return $this->unauthenticated($request, $lifecycleExpired);
        }

        if ($mode === 'guest' && $isLoggedIn) {
            return redirect()->route($session->get('role') === 'admin' ? 'admin.dashboard' : 'dashboard');
        }

        if ($mode === 'guest' && $request->isMethod('GET') && ! $lifecycleExpired && ! $session->hasAny(['errors', 'from_logout', 'session_expired'])) {
            $referrerHost = parse_url((string) $request->header('referer'), PHP_URL_HOST);

            if ($referrerHost !== $request->getHost()) {
                return redirect()->route('home');
            }
        }

        $response = $next($request);
        $this->disableCaching($response);

        return $response;
    }

    private function withinSessionLifetime(Request $request, CarbonInterface $now): bool
    {
        $lifetimeCutoff = $now->timestamp - (60 * (int) config('session.lifetime'));
        $confirmationCutoff = UserAccount::confirmationCutoff($now);

        return UserAccount::forCurrentSession($request)
            ->whereHas('user', fn ($query) => $query->whereKey($request->session()->get('user_id'))
                ->where('status', 'Active')
                ->whereHas('role', fn ($role) => $role->whereRaw('LOWER(role_name) = ?', [$request->session()->get('role')])))
            ->where(fn ($query) => $query
                ->where(fn ($active) => $active->whereNotNull('active_session_last_activity')
                    ->where('active_session_last_activity', '>', $lifetimeCutoff))
                ->orWhere(fn ($pending) => $pending->whereNull('active_session_last_activity')
                    ->whereNotNull('last_login_at')
                    ->where('last_login_at', '>', $confirmationCutoff)))
            ->useWritePdo()
            ->exists();
    }

    private function invalidate(Request $request, bool $release): void
    {
        $session = $request->session();

        if ($release) {
            UserAccount::forCurrentSession($request)->toBase()->update([
                'active_session_hash' => null,
                'active_session_last_activity' => null,
            ]);
        }

        BrowserSession::forgetClosing($session->get('user_acc_id'));

        $session->flush();
        $session->migrate($release);
        $session->regenerateToken();
    }

    private function unauthenticated(Request $request, bool $lifecycleExpired): Response
    {
        if ($lifecycleExpired) {
            if ($this->expectsJson($request)) {
                // Livewire's persistent middleware ignores returned responses
                // unless they are redirects, so abort to stop the update.
                abort(response()->json(['message' => 'Your session has ended. Please sign in again.'], 401));
            }

            return redirect()
                ->route('login')
                ->with('session_expired', true);
        }

        $response = response()->view('error.401', [], 401);
        $this->disableCaching($response);

        abort($response);
    }

    private function expectsJson(Request $request): bool
    {
        return $request->expectsJson()
            || $request->ajax()
            || $request->routeIs('session.heartbeat', 'session.tab.close');
    }

    private function disableCaching(Response $response): void
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');
    }
}
