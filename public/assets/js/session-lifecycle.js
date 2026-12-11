/*
 * Browser tab lifecycle for the authenticated application layout.
 *
 * The server remains the source of truth. This script only tells the server
 * when a tab is alive and when the last tab is going away. A configurable
 * grace period on the server cancels a reported closure when a refresh,
 * navigation, form post, or heartbeat arrives instead.
 */
(function () {
    'use strict';

    function meta(name) {
        var element = document.querySelector('meta[name="' + name + '"]');

        return element ? (element.getAttribute('content') || '') : '';
    }

    var heartbeatUrl = meta('session-heartbeat-url');
    var closeUrl = meta('session-close-url');
    var loginUrl = meta('session-login-url') || '/login';
    var logoutUrl = meta('session-logout-url') || '/logout';
    var interval = Math.max(5, parseInt(meta('session-heartbeat-interval'), 10) || 30) * 1000;
    var grace = Math.max(0, parseInt(meta('session-close-grace'), 10) || 15) * 1000;
    var settleDelay = grace > 0 ? Math.min(5000, Math.max(1000, Math.floor(grace / 2))) : 1000;
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');

    if (!heartbeatUrl || !closeUrl || !csrfMeta || typeof window.fetch !== 'function') {
        return;
    }

    var csrfToken = csrfMeta.getAttribute('content') || '';

    if (!csrfToken) {
        return;
    }

    var TAB_STORAGE_KEY = 'lgu-it-support.browser-tab-id';
    var TAB_REGISTRY_PREFIX = 'lgu-it-support.browser-tab.';
    var LOGOUT_SIGNAL_KEY = 'lgu-it-support.session-logout';
    var CHANNEL_NAME = 'lgu-it-support.session';
    var tabStaleMs = Math.max(interval * 3, 90000);
    var tabId = createTabId();
    var channel = null;
    var lastHeartbeatAt = 0;
    var heartbeatInFlight = false;
    var logoutRequested = false;
    var closingSent = false;
    var redirecting = false;

    rememberTabId(tabId);

    try {
        if ('BroadcastChannel' in window) {
            channel = new BroadcastChannel(CHANNEL_NAME);
        }
    } catch (error) {
        channel = null;
    }

    function createTabId() {
        try {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }

            if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
                var bytes = new Uint8Array(16);
                window.crypto.getRandomValues(bytes);

                return Array.prototype.map.call(bytes, function (byte) {
                    return ('0' + byte.toString(16)).slice(-2);
                }).join('');
            }
        } catch (error) {
            // Fall through to the non-cryptographic identifier.
        }

        return 'tab-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function rememberTabId(id) {
        try {
            // sessionStorage is tab-scoped. The value is informational; the
            // in-memory id above is what is sent to the server.
            window.sessionStorage.setItem(TAB_STORAGE_KEY, id);
        } catch (error) {
            // Storage can be unavailable under restrictive browser policies.
        }
    }

    function touchRegistry() {
        try {
            window.localStorage.setItem(TAB_REGISTRY_PREFIX + tabId, String(Date.now()));
        } catch (error) {
            // Server heartbeats remain the fallback when localStorage is blocked.
        }
    }

    function removeRegistry() {
        try {
            window.localStorage.removeItem(TAB_REGISTRY_PREFIX + tabId);
        } catch (error) {
            // Ignore.
        }
    }

    function hasOtherLiveTabs() {
        var now = Date.now();
        var keys = [];
        var live = false;

        try {
            for (var index = 0; index < window.localStorage.length; index++) {
                var key = window.localStorage.key(index);

                if (key && key.indexOf(TAB_REGISTRY_PREFIX) === 0) {
                    keys.push(key);
                }
            }

            for (var position = 0; position < keys.length; position++) {
                var entry = keys[position];
                var id = entry.slice(TAB_REGISTRY_PREFIX.length);
                var seen = parseInt(window.localStorage.getItem(entry), 10) || 0;

                if (now - seen > tabStaleMs) {
                    window.localStorage.removeItem(entry);
                    continue;
                }

                if (id !== tabId) {
                    live = true;
                }
            }
        } catch (error) {
            // If storage is blocked, let the server registry decide.
        }

        return live;
    }

    function heartbeat(force) {
        if (redirecting || logoutRequested || heartbeatInFlight) {
            return;
        }

        var now = Date.now();

        if (!force && now - lastHeartbeatAt < interval - 1000) {
            return;
        }

        lastHeartbeatAt = now;
        heartbeatInFlight = true;
        touchRegistry();

        var controller = null;
        var timeoutId = null;

        try {
            if (typeof AbortController === 'function') {
                controller = new AbortController();
                timeoutId = window.setTimeout(function () {
                    controller.abort();
                }, 15000);
            }
        } catch (error) {
            controller = null;
        }

        var request;

        try {
            request = fetch(heartbeatUrl, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ tab_id: tabId }),
                signal: controller ? controller.signal : undefined
            });
        } catch (error) {
            heartbeatInFlight = false;

            if (timeoutId !== null) {
                window.clearTimeout(timeoutId);
            }

            return;
        }

        request.then(function (response) {
            if (response.status === 401 || response.status === 403 || response.status === 419) {
                handleServerLogout();

                return null;
            }

            if (!response.ok) {
                return null;
            }

            return response.json().then(function (data) {
                if (data && data.authenticated === false) {
                    handleServerLogout();
                }
            });
        }).catch(function () {
            // Offline or temporarily unreachable: keep the page usable and
            // retry on the next interval or on the online event.
        }).then(function () {
            heartbeatInFlight = false;

            if (timeoutId !== null) {
                window.clearTimeout(timeoutId);
            }
        });
    }

    function sendCloseBeacon() {
        if (closingSent) {
            return;
        }

        closingSent = true;

        var lastTab = hasOtherLiveTabs() ? '0' : '1';
        var payload = new FormData();
        payload.append('_token', csrfToken);
        payload.append('tab_id', tabId);
        payload.append('last_tab', lastTab);

        removeRegistry();

        if (channel) {
            try {
                channel.postMessage({ type: 'tab-closing', tabId: tabId });
            } catch (error) {
                // Ignore.
            }
        }

        var sent = false;

        try {
            if (navigator.sendBeacon) {
                sent = navigator.sendBeacon(closeUrl, payload);
            }
        } catch (error) {
            sent = false;
        }

        if (!sent) {
            try {
                fetch(closeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    body: payload,
                    keepalive: true
                }).catch(function () {
                    // Server-side heartbeat expiration is the fallback.
                });
            } catch (error) {
                // Server-side heartbeat expiration is the fallback.
            }
        }
    }

    function broadcastLogout() {
        try {
            window.localStorage.setItem(LOGOUT_SIGNAL_KEY, String(Date.now()));
        } catch (error) {
            // Ignore.
        }

        if (channel) {
            try {
                channel.postMessage({ type: 'logout', at: Date.now() });
            } catch (error) {
                // Ignore.
            }
        }
    }

    function handleServerLogout() {
        broadcastLogout();
        redirectToLogin();
    }

    function redirectToLogin() {
        if (redirecting) {
            return;
        }

        redirecting = true;
        removeRegistry();
        window.location.replace(loginUrl);
    }

    function isLogoutForm(form) {
        var action = form.getAttribute('action') || '';

        try {
            return new URL(action, window.location.href).pathname === new URL(logoutUrl, window.location.href).pathname;
        } catch (error) {
            return false;
        }
    }

    window.addEventListener('pagehide', function (event) {
        if (event.persisted) {
            return;
        }

        if (logoutRequested) {
            removeRegistry();

            return;
        }

        sendCloseBeacon();
    });

    window.addEventListener('pageshow', function (event) {
        if (redirecting) {
            return;
        }

        if (event.persisted) {
            closingSent = false;
        }

        touchRegistry();
        heartbeat(true);
    });

    window.addEventListener('online', function () {
        heartbeat(true);
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            heartbeat(false);
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!form || form.tagName !== 'FORM' || !isLogoutForm(form)) {
            return;
        }

        logoutRequested = true;
        broadcastLogout();
    }, true);

    window.addEventListener('storage', function (event) {
        if (event.key === LOGOUT_SIGNAL_KEY) {
            redirectToLogin();
        }
    });

    if (channel) {
        channel.addEventListener('message', function (event) {
            var data = event.data || {};

            if (data.type === 'logout') {
                redirectToLogin();
            } else if (data.type === 'tab-opening' || data.type === 'tab-alive') {
                touchRegistry();
            }
        });
    }

    touchRegistry();
    heartbeat(true);

    // A late closure beacon can arrive just after a refresh. This second
    // heartbeat, still inside the server grace period, keeps the reloaded page
    // signed in without making the closure detection slower.
    window.setTimeout(function () {
        heartbeat(true);
    }, settleDelay);

    window.setInterval(function () {
        heartbeat(true);
    }, interval);

    if (channel) {
        try {
            channel.postMessage({ type: 'tab-opening', tabId: tabId });
        } catch (error) {
            // Ignore.
        }
    }
})();
