<?php
/**
 * AuthController — log in, register, log out.
 */
class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) $this->redirect(Auth::homeRoute());
        // Staff reach the login from /staff or with ?staff=1; residents do
        // not, and only they may register.
        $staffLogin = ($_GET['staff'] ?? '') === '1'
                   || str_starts_with(trim($_GET['url'] ?? '', '/'), 'staff');

        $this->view('auth/login', [
            'title'      => 'Log In — BARCOM',
            'staffLogin' => $staffLogin,
        ], 'auth');
    }

    public function login(): void
    {
        $this->requirePost();

        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            Session::flash('error', 'Punan po ang email at password.');
            Session::flashInput($_POST);
            $this->redirect('login');
        }

        // An account that has not proved it owns its email must not get a
        // session, or the verification step would be decorative. Checked
        // before Auth::attempt so no session is ever created for one.
        // Skipped entirely while REQUIRE_EMAIL_VERIFICATION is off.
        if (Auth::verificationRequired()) {
            $pending = (new User())->findByEmail($email);
            if ($pending
                && $pending['email_verified_at'] === null
                && password_verify($password, $pending['password_hash'])) {

                Session::set('pending_verification_id', (int) $pending['id']);
                // Send a code now unless one is still valid, so the screen
                // they land on has something to enter — an account made while
                // codes were switched off has never received one.
                $ev = new EmailVerification();
                $live = $ev->pending((int) $pending['id']);
                if (!$live || strtotime((string) $live['expires_at']) < time()) {
                    $sent = $ev->issue((int) $pending['id'], $pending['email'], (string) $pending['first_name']);
                    if ($sent['ok']) {
                        $this->flashCodeNotice($sent, $pending['email']);
                        $this->redirect('verify');
                    }
                }
                Session::flash('error', 'Kailangan pang ma-verify ang inyong email.');
                $this->redirect('verify');
            }
        }

        if (!Auth::attempt($email, $password)) {
            Session::flash('error', 'Mali ang email o password.');
            Session::flashInput($_POST);
            $this->redirect('login');
        }

        Session::clearOld();
        // Residents are asked once, on the landing page, whether they came to
        // file a complaint. Yes takes them to the form; No leaves them here.
        Session::set('ask_to_file', 1);   // the landing page asks once, by role
        $this->redirect('landing');
        // Signing in lands on the landing page, not the dashboard: you asked
        // for that, and it also means the announcements are the first thing a
        // resident sees. The profile menu carries them onward in one click.
    }

    public function showRegister(): void
    {
        if (Auth::check()) $this->redirect(Auth::homeRoute());
        $this->view('auth/register', [
            'title'     => 'Sign Up — BARCOM',
            'barangays' => (new Barangay())->active(),
        ], 'auth');
    }

    public function register(): void
    {
        $this->requirePost();

        $users  = $this->model('User');
        $errors = [];

        $email     = trim($_POST['email'] ?? '');
        $password  = $_POST['password'] ?? '';
        $confirm   = $_POST['confirm_password'] ?? '';
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $contact   = preg_replace('/\D/', '', $_POST['contact_no'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Hindi wasto ang email address.';
        if ($users->emailExists($email))                $errors[] = 'Nakarehistro na ang email na ito.';
        // The same rule every other path uses, rather than a second copy
        // that can drift: a password refused when changing it must also be
        // refused when registering.
        if ($problem = Auth::passwordProblem($password)) $errors[] = $problem;
        if ($password !== $confirm)                     $errors[] = 'Hindi magkatugma ang dalawang password.';
        if ($firstName === '' || $lastName === '')      $errors[] = 'Punan po ang inyong pangalan.';

        // PH mobile: exactly 11 digits, starting 09. Checked on the server as
        // well as in the field, since the browser rule is only a convenience.
        if ($contact === '') {
            $errors[] = 'Kailangan ang inyong contact number.';
        } elseif (!preg_match('/^09\d{9}$/', $contact)) {
            $errors[] = 'Ang contact number ay dapat 11 digit at nagsisimula sa 09.';
        }

        if ($errors) {
            Session::flash('error', implode(' ', $errors));
            Session::flashInput($_POST);
            $this->redirect('register');
        }

        $id = $users->register([
            'email'       => $email,
            'password'    => $password,
            'first_name'  => $firstName,
            'middle_name' => trim($_POST['middle_name'] ?? '') ?: null,
            'last_name'   => $lastName,
            'birthdate'   => $_POST['birthdate'] ?? null,
            'sex'         => $_POST['sex'] ?? null,
            'address'     => trim($_POST['address'] ?? '') ?: null,
            'barangay_id' => !empty($_POST['barangay_id']) ? (int) $_POST['barangay_id'] : null,
        ]);

        $users->addContact($id, $contact, 'Mobile');

        Session::clearOld();

        // With verification off, the account is usable immediately: mark the
        // email verified so the row is consistent with what login expects,
        // then sign the resident in. Doing it this way means switching the
        // flag back on later does not leave a pool of accounts stuck in a
        // half-registered state.
        if (!Auth::verificationRequired()) {
            Database::run("UPDATE users SET email_verified_at = NOW() WHERE id = ?", [$id]);
            AuditLogger::log('register', 'users', $id, 'Registered (email verification disabled)');

            Auth::attempt($email, $password);
            Session::flash('success', 'Maligayang pagdating sa BARCOM!');
            $this->redirect('client/home');
        }

        // The account exists but is unverified, so no session is started here.
        // Only the pending id is remembered, which is what the verify screen
        // works from — an unverified account can never reach the app.
        Session::set('pending_verification_id', $id);

        $result = (new EmailVerification())->issue($id, $email, $firstName);
        $this->flashCodeNotice($result, $email);

        $this->redirect('verify');
    }

    // ── Email verification ─────────────────────────────────────────────────

    /**
     * The account being verified.
     *
     * Normally the one remembered right after sign-up. When that is gone —
     * the tab was closed, the code was opened on another phone, the session
     * ran out — the email typed on the screen is used instead, so a resident
     * holding a code always has somewhere to enter it.
     */
    private function verifyTarget(?string $email = null): ?array
    {
        $users = new User();
        $id = (int) Session::get('pending_verification_id');
        if ($id && ($u = $users->find($id))) {
            return $u;
        }
        $email = strtolower(trim((string) $email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $u = $users->findByEmail($email);
        if (!$u || ($u['role'] ?? '') !== 'client' || $u['email_verified_at'] !== null) {
            return null;
        }
        Session::set('pending_verification_id', (int) $u['id']);
        return $u;
    }

    public function showVerify(): void
    {
        // Nothing to verify while the feature is off — a stale link or an
        // old bookmark should not strand someone on a screen whose code can
        // never arrive.
        if (!Auth::verificationRequired()) {
            Session::forget('pending_verification_id');
            $this->redirect(Auth::check() ? Auth::homeRoute() : 'login');
        }

        $user = $this->verifyTarget($_GET['email'] ?? null);

        if ($user && $user['email_verified_at'] !== null) {
            Session::forget('pending_verification_id');
            Session::flash('success', 'Na-verify na ang inyong email. Mag-log in na po kayo.');
            $this->redirect('login');
        }

        // No account in hand: the same screen, asking for the email as well.
        $this->view('auth/verify', [
            'title'      => 'Verify Email — BARCOM',
            'email'      => $user['email'] ?? trim((string) ($_GET['email'] ?? '')),
            'known'      => $user !== null,
            'ttlMinutes' => EmailVerification::TTL_MINUTES,
        ], 'auth');
    }

    public function verify(): void
    {
        $this->requirePost();

        if (!Auth::verificationRequired()) {
            $this->redirect(Auth::check() ? Auth::homeRoute() : 'login');
        }

        $user = $this->verifyTarget($_POST['email'] ?? null);
        if (!$user) {
            Session::flash('error', 'Ilagay ang email na ginamit sa pag-sign up, kasama ang code.');
            $this->redirect('verify');
        }
        if ($user['email_verified_at'] !== null) {
            Session::forget('pending_verification_id');
            Session::flash('success', 'Na-verify na ang inyong email. Mag-log in na po kayo.');
            $this->redirect('login');
        }

        $userId = (int) $user['id'];
        $result = (new EmailVerification())->verify($userId, $_POST['code'] ?? '');

        if (!$result['ok']) {
            Session::flash('error', $result['message']);
            $this->redirect('verify');
        }

        Session::forget('pending_verification_id');
        AuditLogger::log('verify_email', 'users', $userId, 'Email verified at sign-up');

        Session::flash('success', 'Na-verify na ang inyong email. Mag-log in na po kayo.');
        $this->redirect('login');
    }

    public function resendCode(): void
    {
        $this->requirePost();

        if (!Auth::verificationRequired()) {
            $this->redirect(Auth::check() ? Auth::homeRoute() : 'login');
        }

        $user = $this->verifyTarget($_POST['email'] ?? null);
        if (!$user) {
            Session::flash('error', 'Ilagay ang email na ginamit sa pag-sign up, saka pindutin ang Resend.');
            $this->redirect('verify');
        }

        $result = (new EmailVerification())->issue((int) $user['id'], $user['email'], (string) $user['first_name']);

        if (!$result['ok']) {
            Session::flash('error', $result['message']);
        } else {
            $this->flashCodeNotice($result, $user['email']);
        }

        $this->redirect('verify');
    }

    /**
     * Tell the resident what happened.
     *
     * The code itself is shown on screen only on a developer's own computer
     * (DEBUG and localhost) where there may be no mail server. On a real
     * server it never is — showing it would let anyone verify an address
     * they do not own.
     */
    private function flashCodeNotice(array $result, string $email): void
    {
        $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
              && preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($result['code'] !== null && $local) {
            Session::flash('error',
                'Hindi maipadala ang email (walang mail server sa computer na ito). '
                . 'Development code: ' . $result['code']);
            return;
        }
        if ($result['message'] !== null) {
            Session::flash('error',
                'Hindi maipadala ang email. Pindutin ang Resend, o makipag-ugnayan po sa barangay.');
            return;
        }
        Session::flash('success', 'Nagpadala kami ng 6-digit code sa ' . $email . '.');
    }


    // ── Forgotten passwords ────────────────────────────────────────────────

    /** Ask for a code. */
    public function forgot(): void
    {
        $this->view('auth/forgot', [
            'title' => 'Nakalimutang password — BARCOM',
            'email' => trim($_GET['email'] ?? ''),
        ], 'auth');
    }

    /**
     * Send the code — and say the same thing whether or not the address is
     * one of ours, so the form cannot be used to discover who has an account.
     */
    public function sendResetCode(): void
    {
        $this->requirePost();

        $email = strtolower(trim($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Hindi wasto ang email address.');
            $this->redirect('forgot');
        }

        $sent = (new PasswordReset())->request($email);
        if (!$sent['sent'] && $sent['reason'] === 'no such account') {
            Session::flash('error', 'Hindi nakarehistro sa BARCOM ang email na ' . $email . '.');
            $this->redirect('forgot?email=' . rawurlencode($email));
        }

        Session::flash('success',
            'Kung may account sa ilalim ng ' . $email . ', may naipadalang code doon. '
            . 'Tingnan din po ang spam folder.');
        $this->redirect('reset?email=' . rawurlencode($email));
    }

    /** Enter the code and the new password. */
    public function reset(): void
    {
        $this->view('auth/reset', [
            'title' => 'Palitan ang password — BARCOM',
            'email' => trim($_GET['email'] ?? ''),
        ], 'auth');
    }

    public function completeReset(): void
    {
        $this->requirePost();

        $email = strtolower(trim($_POST['email'] ?? ''));
        $back  = 'reset?email=' . rawurlencode($email);

        if (($_POST['password'] ?? '') !== ($_POST['confirm_password'] ?? '')) {
            Session::flash('error', 'Hindi magkatugma ang dalawang password.');
            $this->redirect($back);
        }

        $result = (new PasswordReset())->complete(
            $email, $_POST['code'] ?? '', $_POST['password'] ?? ''
        );

        if (!$result['ok']) {
            Session::flash('error', $result['error']);
            $this->redirect($back);
        }

        Session::flash('success', 'Napalitan na ang inyong password. Maaari na kayong mag-log in.');
        $this->redirect('login');
    }

    // ── Forgot-password modal (JSON) ───────────────────────────────────────
    //
    // Three steps, each its own request: send the code, check the code, set
    // the password. A checked code is remembered in the session — tied to
    // that one code row — so step 3 needs no code and cannot be reached by
    // skipping step 2.

    /** How long a checked code may wait for its new password. */
    private const RESET_WINDOW = 900;

    public function ajaxSendReset(): void
    {
        $this->requirePost();
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->json(['ok' => false, 'error' => 'Hindi wasto ang email address.'], 422);
        }

        $sent = (new PasswordReset())->request($email);
        Session::forget('pw_reset');

        // Each reason gets its own notice, so the person knows what to do.
        // (This tells a visitor whether an email is registered — accepted
        // on purpose so residents are not left waiting for a code that
        // will never come.)
        if (!$sent['sent']) {
            [$code, $msg] = match ($sent['reason']) {
                'no such account'  => ['not_registered',
                    'Hindi nakarehistro sa BARCOM ang email na ' . $email . '. '
                    . 'Suriin ang spelling, o mag-Sign Up muna kung wala pa kayong account.'],
                'archived account' => ['disabled',
                    'Naka-disable ang account na ito. Makipag-ugnayan po sa barangay.'],
                'rate limited'     => ['rate_limited',
                    'Masyadong maraming code na ang hiningi sa loob ng isang oras. '
                    . 'Gamitin ang huling code na natanggap, o subukan muli mamaya.'],
                default            => ['failed', 'Hindi naipadala ang code. Subukan po muli.'],
            };
            $this->json(['ok' => false, 'code' => $code, 'error' => $msg], 422);
        }

        $this->json(['ok' => true,
            'message' => 'Nagpadala kami ng 6-digit code sa ' . $email . '. '
                       . 'Tingnan din po ang spam folder.']);
    }

    public function ajaxVerifyReset(): void
    {
        $this->requirePost();
        $email = strtolower(trim($_POST['email'] ?? ''));
        $v = (new PasswordReset())->verify($email, (string) ($_POST['code'] ?? ''));

        if (!$v['ok']) {
            Session::forget('pw_reset');
            $this->json(['ok' => false, 'error' => $v['error']], 422);
        }

        Session::set('pw_reset', [
            'user_id' => $v['user_id'],
            'row_id'  => $v['row_id'],
            'email'   => $email,
            'at'      => time(),
        ]);
        $this->json(['ok' => true, 'message' => 'Tama ang code.']);
    }

    public function ajaxSetPassword(): void
    {
        $this->requirePost();
        $state = Session::get('pw_reset');

        if (!is_array($state) || (time() - (int) ($state['at'] ?? 0)) > self::RESET_WINDOW) {
            Session::forget('pw_reset');
            $this->json(['ok' => false, 'restart' => true,
                         'error' => 'Nag-expire na ang inyong code. Magsimula po muli.'], 422);
        }

        $password = (string) ($_POST['password'] ?? '');
        if ($password !== (string) ($_POST['confirm_password'] ?? '')) {
            $this->json(['ok' => false, 'error' => 'Hindi magkatugma ang dalawang password.'], 422);
        }

        $r = (new PasswordReset())->setPassword((int) $state['user_id'], (int) $state['row_id'], $password);
        if (!$r['ok']) {
            $this->json(['ok' => false, 'error' => $r['error']], 422);
        }

        Session::forget('pw_reset');
        $this->json(['ok' => true, 'email' => $state['email'],
                     'message' => 'Napalitan na ang inyong password. Maaari na kayong mag-log in.']);
    }

    public function logout(): void
    {
        $this->requirePost();          // also checks the CSRF token
        Auth::logout();
        Session::flash('success', 'Matagumpay kayong nakalabas.');
        $this->redirect('landing');
    }
}
