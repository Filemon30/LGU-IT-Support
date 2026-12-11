<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;

/**
 * Shared state for the browser tab lifecycle.
 *
 * A tab identifier is stored in the authenticated session so a tab closure
 * notification can only affect the session that owns it. The short-lived
 * cache entry lets a fresh browser sign-in replace a session whose last tab
 * has already been reported closed, even before the normal session row is
 * removed.
 */
final class BrowserSession
{
    public const TABS = 'browser_session_tabs';

    public const CLOSED_AT = 'browser_session_closed_at';

    public const CLOSING_TAB = 'browser_session_closing_tab';

    public const MAX_TABS = 25;

    public static function enabled(): bool
    {
        return (bool) config('session.browser_lifecycle.enabled', true);
    }

    public static function expiration(): int
    {
        return max(0, (int) config('session.browser_lifecycle.expiration', 300));
    }

    public static function tabStaleAfter(): int
    {
        return max(15, (int) config('session.browser_lifecycle.tab_stale_after', 120));
    }

    public static function closeGrace(): int
    {
        return max(0, (int) config('session.browser_lifecycle.close_grace', 15));
    }

    /**
     * @return array<string, int>
     */
    public static function tabs(Session $session): array
    {
        $tabs = $session->get(self::TABS, []);

        return is_array($tabs) ? $tabs : [];
    }

    /**
     * Drop stale entries and keep the registry small so it cannot grow without
     * bound if a browser never reports a closure.
     *
     * @param  array<string|int, mixed>  $tabs
     * @return array<string, int>
     */
    public static function pruneTabs(array $tabs, int $now): array
    {
        $cutoff = $now - self::tabStaleAfter();
        $live = [];

        foreach ($tabs as $id => $seen) {
            if (! is_string($id) || ! is_numeric($seen) || (int) $seen < $cutoff) {
                continue;
            }

            $live[$id] = (int) $seen;
        }

        arsort($live);

        return array_slice($live, 0, self::MAX_TABS, true);
    }

    public static function rememberTab(Session $session, string $tabId, int $now): void
    {
        $tabs = self::pruneTabs(self::tabs($session), $now);
        $tabs[$tabId] = $now;

        $session->put(self::TABS, $tabs);
    }

    /**
     * @return array<string, int> Remaining recently active tabs.
     */
    public static function forgetTab(Session $session, string $tabId, int $now): array
    {
        $tabs = self::pruneTabs(self::tabs($session), $now);
        unset($tabs[$tabId]);

        $session->put(self::TABS, $tabs);

        return $tabs;
    }

    public static function closingCacheKey(int|string|null $accountId): ?string
    {
        if ($accountId === null || $accountId === '') {
            return null;
        }

        return 'browser-session-closing:'.$accountId;
    }

    public static function rememberClosing(int|string|null $accountId): void
    {
        $key = self::closingCacheKey($accountId);

        if ($key !== null) {
            // The entry is only meaningful during the closure grace period, but
            // keeping it for an hour lets a fresh browser sign-in skip the
            // single-session block without another database column.
            Cache::put($key, now()->timestamp, now()->addHour());
        }
    }

    public static function forgetClosing(int|string|null $accountId): void
    {
        $key = self::closingCacheKey($accountId);

        if ($key !== null) {
            Cache::forget($key);
        }
    }

    public static function closingStartedAt(int|string|null $accountId): ?int
    {
        $key = self::closingCacheKey($accountId);
        $value = $key === null ? null : Cache::get($key);

        return is_numeric($value) ? (int) $value : null;
    }
}
