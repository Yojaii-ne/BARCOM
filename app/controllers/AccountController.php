<?php
/**
 * Things every signed-in account has, whatever its role: changing the
 * account email, and the Help Center (FAQs, troubleshooting, how-to).
 */
class AccountController extends Controller
{
    /** Step 1 of Change email (JSON): send a code to the new address. */
    public function emailSend(): void
    {
        $this->requirePost();
        if (!Auth::check()) {
            $this->json(['ok' => false, 'error' => 'Mag-log in muna po kayo.'], 401);
        }
        $r = EmailChange::request(Auth::user(), (string) ($_POST['current_email'] ?? ''),
                                  (string) ($_POST['new_email'] ?? ''), (string) ($_POST['confirm_email'] ?? ''));
        $this->json($r, $r['ok'] ? 200 : 422);
    }

    /** Step 2 (JSON): the code from the new address changes the email. */
    public function emailVerify(): void
    {
        $this->requirePost();
        if (!Auth::check()) {
            $this->json(['ok' => false, 'error' => 'Mag-log in muna po kayo.'], 401);
        }
        $r = EmailChange::confirm(Auth::user(), (string) ($_POST['code'] ?? ''));
        $this->json($r, $r['ok'] ? 200 : 422);
    }

    /**
     * /help — the Help Center for the reader's role: residents (and visitors
     * who are not signed in) get the resident articles; Employees and Admins
     * get the staff articles.
     */
    public function help(): void
    {
        $role = Auth::check() ? Auth::role() : null;
        $this->view('account/help', [
            'title'    => 'Help Center — BARCOM',
            'help'     => HelpContent::forRole($role),
            'audience' => ($role === null || $role === 'client') ? 'resident' : 'staff',
            'rp'       => $role ?? 'client',
            'routePrefix' => $role ?? 'client',
        ], Auth::check() ? 'app' : 'public');
    }

    // ── Phone notifications (Web Push) ─────────────────────────────────

    private function pushJson(): array
    {
        $this->requirePost();
        if (!Auth::check()) {
            $this->json(['ok' => false, 'error' => 'Mag-log in muna po kayo.'], 401);
        }
        return json_decode((string) ($_POST['subscription'] ?? ''), true) ?: [];
    }

    /** Save this phone's subscription (after the person tapped Allow). */
    public function pushSubscribe(): void
    {
        $sub = $this->pushJson();
        if (!WebPush::subscribe((int) Auth::id(), $sub, $_SERVER['HTTP_USER_AGENT'] ?? null)) {
            $this->json(['ok' => false, 'error' => 'Hindi ma-on ang notifications sa device na ito.'], 422);
        }
        AuditLogger::log('push_subscribed', 'users', (int) Auth::id(), 'Turned on phone notifications on a device');
        $this->json(['ok' => true, 'devices' => WebPush::countFor((int) Auth::id())]);
    }

    public function pushUnsubscribe(): void
    {
        $sub = $this->pushJson();
        WebPush::unsubscribe((int) Auth::id(), (string) ($sub['endpoint'] ?? ''));
        $this->json(['ok' => true, 'devices' => WebPush::countFor((int) Auth::id())]);
    }

    /** "Send test notification" — to every phone of this account. */
    public function pushTest(): void
    {
        $this->requirePost();
        if (!Auth::check()) {
            $this->json(['ok' => false, 'error' => 'Mag-log in muna po kayo.'], 401);
        }
        $en   = Lang::code() === 'en';
        $sent = WebPush::sendToUser((int) Auth::id(), [
            'title' => 'BARCOM',
            'body'  => $en ? 'Phone notifications are working. You will be notified of updates on your cases.'
                           : 'Gumagana na ang phone notifications. Aabisuhan kayo sa mga update ng inyong kaso.',
            'url'   => WebPush::absolute(url(Auth::role() . '/settings')),
            'tag'   => 'barcom-test',
        ]);
        $this->json($sent > 0
            ? ['ok' => true, 'sent' => $sent]
            : ['ok' => false, 'error' => 'Walang device na nakatanggap. I-on muna ang phone notifications sa device na ito.'], $sent > 0 ? 200 : 422);
    }
}
