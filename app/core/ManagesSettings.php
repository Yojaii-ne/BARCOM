<?php
/**
 * ManagesSettings — preferences and contact numbers, identical for everyone.
 *
 * A trait rather than four copies: a resident, a staff member, an Admin and
 * the Superadmin all manage the same three switches and the same list of
 * numbers, and four implementations would drift the first time one changed.
 *
 * The role only decides where the redirect lands, which each controller
 * supplies through settingsRoute().
 */
trait ManagesSettings
{
    /** Where this role's settings screen lives, e.g. 'employee/settings'. */
    abstract protected function settingsRoute(): string;

    /**
     * Dark mode and the two notification switches.
     *
     * An unchecked box sends nothing at all, so each is read as present-or-
     * absent rather than defaulted — otherwise turning one off would look
     * like leaving it alone and the setting could never be cleared.
     */
    public function savePreferences(): void
    {
        $this->requirePost();

        $sms = (new Configuration())->get('sms', 'api_key', '');

        $this->model('User')->update(Auth::id(), [
            'dark_mode'    => !empty($_POST['dark_mode']) ? 1 : 0,
            'notify_email' => !empty($_POST['notify_email']) ? 1 : 0,
            // Refuse to record an SMS preference that cannot be honoured:
            // the switch is not offered when no provider is configured, so a
            // value arriving here did not come from the screen.
            'notify_sms'   => (trim((string) $sms) !== '' && !empty($_POST['notify_sms'])) ? 1 : 0,
        ]);

        Session::flash('success', 'Naitala na ang inyong preferences.');
        $this->redirect($this->settingsRoute());
    }

    /**
     * Add a contact number.
     *
     * Philippine mobile format only, and the first one added becomes primary
     * automatically — an account with numbers but no primary would leave SMS
     * with nowhere to go.
     */
    public function saveContact(): void
    {
        $this->requirePost();

        $number = preg_replace('/\D/', '', (string) ($_POST['contact_no'] ?? ''));

        if (!preg_match('/^09\d{9}$/', $number)) {
            Session::flash('error', 'Labing-isang digit ang numero, nagsisimula sa 09.');
            $this->redirect($this->settingsRoute());
        }

        if (Database::scalar(
            "SELECT COUNT(*) FROM user_contacts WHERE user_id = ? AND contact_no = ?",
            [Auth::id(), $number]
        )) {
            Session::flash('error', 'Naitala na ang numerong ito.');
            $this->redirect($this->settingsRoute());
        }

        $isFirst = !Database::scalar(
            "SELECT COUNT(*) FROM user_contacts WHERE user_id = ?", [Auth::id()]
        );

        Database::run(
            "INSERT INTO user_contacts (user_id, contact_no, label, is_primary)
             VALUES (?, ?, 'Mobile', ?)",
            [Auth::id(), $number, $isFirst ? 1 : 0]
        );

        Session::flash('success', 'Naidagdag na ang numero.');
        $this->redirect($this->settingsRoute());
    }

    /** Move the primary flag. Exactly one number carries it. */
    public function makeContactPrimary(): void
    {
        $this->requirePost();

        $id = (int) ($_POST['contact_id'] ?? 0);

        // Scoped to the signed-in account, so an id from elsewhere does nothing.
        if (!Database::scalar(
            "SELECT COUNT(*) FROM user_contacts WHERE id = ? AND user_id = ?",
            [$id, Auth::id()]
        )) {
            Session::flash('error', 'Hindi mahanap ang numerong ito.');
            $this->redirect($this->settingsRoute());
        }

        Database::run("UPDATE user_contacts SET is_primary = 0 WHERE user_id = ?", [Auth::id()]);
        Database::run("UPDATE user_contacts SET is_primary = 1 WHERE id = ?", [$id]);

        Session::flash('success', 'Naitakda na ang primary na numero.');
        $this->redirect($this->settingsRoute());
    }

    /**
     * Delete a number.
     *
     * Deleting the primary promotes the next one rather than leaving the
     * account with numbers and no primary.
     */
    public function deleteContact(): void
    {
        $this->requirePost();

        $id  = (int) ($_POST['contact_id'] ?? 0);
        $row = Database::one(
            "SELECT * FROM user_contacts WHERE id = ? AND user_id = ?", [$id, Auth::id()]
        );

        if (!$row) {
            Session::flash('error', 'Hindi mahanap ang numerong ito.');
            $this->redirect($this->settingsRoute());
        }

        Database::run("DELETE FROM user_contacts WHERE id = ?", [$id]);

        if ($row['is_primary']) {
            $next = Database::one(
                "SELECT id FROM user_contacts WHERE user_id = ? ORDER BY id LIMIT 1", [Auth::id()]
            );
            if ($next) {
                Database::run("UPDATE user_contacts SET is_primary = 1 WHERE id = ?", [$next['id']]);
            }
        }

        Session::flash('success', 'Natanggal na ang numero.');
        $this->redirect($this->settingsRoute());
    }

    /** Is SMS worth offering? Only once a provider key exists. */
    protected function smsAvailable(): bool
    {
        return trim((string) (new Configuration())->get('sms', 'api_key', '')) !== '';
    }
}
