<?php

namespace App\Http\Controllers;

use App\Support\BrowserSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SessionLifecycleController extends Controller
{
    public function heartbeat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]{8,64}$/'],
        ]);

        $session = $request->session();
        $now = now()->timestamp;

        BrowserSession::rememberTab($session, $validated['tab_id'], $now);
        $session->forget([BrowserSession::CLOSED_AT, BrowserSession::CLOSING_TAB]);
        BrowserSession::forgetClosing($session->get('user_acc_id'));

        return response()->json([
            'authenticated' => true,
            'server_time' => $now,
        ]);
    }

    public function tabClose(Request $request): Response
    {
        $validated = $request->validate([
            'tab_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]{8,64}$/'],
            'last_tab' => ['nullable', 'boolean'],
        ]);

        $session = $request->session();
        $now = now()->timestamp;
        $tabs = BrowserSession::forgetTab($session, $validated['tab_id'], $now);

        // Only start the closure grace period when the browser believes this is
        // the last tab and the server has no other recently active tabs. This
        // prevents closing one of several tabs from signing the user out.
        if ($request->boolean('last_tab') && $tabs === []) {
            $session->put(BrowserSession::CLOSED_AT, $now);
            $session->put(BrowserSession::CLOSING_TAB, $validated['tab_id']);
            BrowserSession::rememberClosing($session->get('user_acc_id'));
        } else {
            $session->forget([BrowserSession::CLOSED_AT, BrowserSession::CLOSING_TAB]);
            BrowserSession::forgetClosing($session->get('user_acc_id'));
        }

        return response()->noContent();
    }
}
