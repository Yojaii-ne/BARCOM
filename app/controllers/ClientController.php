<?php
/**
 * ClientController — the resident's eleven screens.
 *
 * Nothing here ever hands severity, priority or matched keywords to the view.
 * The resident sees the category and the department it routes to; the rest
 * drives internal queueing only.
 */
class ClientController extends Controller
{
    // Preferences and contact numbers work the same for every role.
    use ManagesSettings;

    protected function settingsRoute(): string
    {
        return 'client/settings';
    }

    public function __construct()
    {
        $this->requireRole('client');
    }

    // ── Home ───────────────────────────────────────────────────────────────

    public function home(): void
    {
        $complaints   = $this->model('Complaint');
        $appointments = $this->model('Appointment');
        $userId       = Auth::id();

        $mine = $complaints->forClient($userId);
        $active = array_filter($mine, fn($c) => in_array($c['status'], Complaint::ACTIVE, true));

        // Hearings within two days, which is what the section shows.
        $upcoming = (new Appointment())->upcoming(null, Auth::id());

        $this->view('client/home', [
            'upcoming'   => $upcoming,
            'title'       => 'Home — BARCOM',
            'todayLabel'  => todayLabel(),
            'firstName'   => Auth::firstName(),
            'actionable'  => $complaints->actionableFor($userId),
            'recent'      => array_slice($mine, 0, 3),
                        'activeCount' => count($active),
            'totalCount'  => count($mine),
        ]);
    }

    // ── File a complaint ───────────────────────────────────────────────────

    public function newComplaint(): void
    {
        $users = $this->model('User');
        $contacts = $users->contacts(Auth::id());

        // The primary number, or the first one recorded — the wizard shows it
        // read-only under "From your profile".
        $primary = '';
        foreach ($contacts as $c) {
            if ($primary === '' || $c['is_primary']) $primary = $c['contact_no'];
            if ($c['is_primary']) break;
        }

        $this->view('client/complaint_form', [
            'title'          => 'File a Complaint — BARCOM',
            'barangays'      => (new Barangay())->active(),
            'primaryContact' => $primary,
            'ownBarangay'    => Auth::barangayName(''),
        ]);
    }

    /**
     * Live category preview as the resident types (AJAX).
     * Returns the client-safe shape only — no severity, no keyword breakdown.
     */
    public function previewCategory(): void
    {
        $this->requirePost();
        $result = Categorizer::categorize($_POST['narration'] ?? '');
        $suggestion = Categorizer::forClient($result);
        // The case type within that department (Theft, Boundary Dispute…).
        // A preview only — staff confirm it in the case assessment.
        $suggestion['case_type'] = $result
            ? CaseAssessment::guessClass((int) ($result['category_id'] ?? 0), (string) ($_POST['narration'] ?? ''))
            : null;
        $this->json(['suggestion' => $suggestion]);
    }

    public function storeComplaint(): void
    {
        $this->requirePost();

        $narration = trim($_POST['narration'] ?? '');
        if (mb_strlen($narration) < 20) {
            Session::flash('error', 'Pakidagdagan po ang detalye ng inyong salaysay.');
            Session::flashInput($_POST);
            $this->redirect('client/complaint/new');
        }

        // The resident picks which barangay the complaint is about, and the
        // specification is explicit that it need not be their own: "A user
        // living in Barangay 1 can file a complaint to Barangay 2 because the
        // respondent lives there." Their own barangay is only the fallback.
        $user       = Auth::user();
        $chosen     = (int) ($_POST['barangay_id'] ?? 0);
        $barangayId = $chosen ?: (int) ($user['barangay_id'] ?? 0);

        // Whatever was chosen must actually be a live barangay, since this
        // arrives from the browser.
        if ($barangayId) {
            $exists = Database::scalar(
                "SELECT COUNT(*) FROM barangays WHERE id = ? AND is_active = 1", [$barangayId]
            );
            if (!$exists) $barangayId = 0;
        }

        if (!$barangayId) {
            Session::flash('error', 'Piliin po ang barangay na kinauukulan ng reklamo.');
            Session::flashInput($_POST);
            $this->redirect('client/complaint/new');
        }

        $complaints = new Complaint();

        // An edit updates the existing case and returns it to Pending, as the
        // specification requires: "If it will be edited and submitted again by
        // the complainant this will be Pending again." A new tracking number
        // would break every reference the resident already has.
        $editId = (int) ($_POST['edit_id'] ?? 0);
        if ($editId) {
            $existing = $complaints->forClientDetail($editId, Auth::id());
            if (!$existing) {
                Session::flash('error', 'Hindi mahanap ang reklamong ito.');
                $this->redirect('client/track');
            }

            // Whether the resident may still edit is the phase's decision,
            // the same as every other thing they can do. Asking the legacy
            // status here let the two disagree: several phases share one old
            // status, so a case past Pending could still look editable.
            $type = ($existing['case_type'] ?? 'complaint') === 'incident'
                    ? 'incident' : 'complaint';
            $mayEdit = false;
            foreach (Phase::actions($existing['phase'], 'client', $type,
                                    $existing['sub_status'] ?? null) as $def) {
                if (!empty($def['edit_form'])) { $mayEdit = true; break; }
            }
            if (!$mayEdit) {
                Session::flash('error', 'Hindi na maaaring baguhin ang hinaing sa yugtong ito.');
                $this->redirect('client/complaint/' . $editId);
            }

            // Re-run the engine: the narration may have changed completely.
            $result = Categorizer::categorize($narration);

            $complaints->update($editId, [
                'narration'         => $narration,
                'barangay_id'       => $barangayId,
                'incident_location' => trim($_POST['incident_location'] ?? '') ?: null,
                'incident_date'     => ($_POST['incident_date'] ?? '') ?: null,
                'incident_time'     => ($_POST['incident_time'] ?? '') ?: null,
                // The first person named, as on a new filing; the full list of
                // people is saved below (they are not columns of this table).
                'respondent_name'   => trim($_POST['respondent_name'] ?? '')
                                       ?: (trim((string) (((array) ($_POST['involved_name'] ?? []))[0] ?? '')) ?: null),
                'is_anonymous'      => !empty($_POST['is_anonymous']) ? 1 : 0,
                'category_id'       => $result['category_id'] ?? null,
                'auto_category_id'  => $result['category_id'] ?? null,
                'is_confidential'   => !empty($result['confidential']) ? 1 : 0,
                'severity'          => $result['severity']   ?? 'LOW',
                'priority'          => $result['priority']   ?? 3,
                'confidence'        => $result['confidence'] ?? 0,
                'matched_keywords'  => json_encode($result['matched'] ?? [], JSON_UNESCAPED_UNICODE),
                'vawc_override'     => !empty($result['override']) ? 1 : 0,
                'is_uncategorized'  => !empty($result['uncategorized']) ? 1 : 0,
                'status'            => 'Pending',
                'previous_status'   => $existing['status'],
            ]);

            $complaints->addUpdate($editId, 'status_change', $existing['status'], 'Pending',
                'Binago at muling isinumite ng nagreklamo.');

            // The category may have changed with the narration: keep the
            // category list (and the case type within it) in step.
            $complaints->syncPrimaryCategory($editId);

            // The people named on the form, saved the same way as on filing.
            $complaints->refreshPeople($editId, [
                'barangay_id'               => $barangayId,
                'complainant_id'            => Auth::id(),
                'respondent_name'           => trim($_POST['respondent_name'] ?? '') ?: null,
                'involved_name'             => (array) ($_POST['involved_name'] ?? []),
                'involved_note'             => (array) ($_POST['involved_note'] ?? []),
                'involved_role_respondent'  => (array) ($_POST['involved_role_respondent'] ?? []),
                'involved_role_complainant' => (array) ($_POST['involved_role_complainant'] ?? []),
                'involved_role_witness'     => (array) ($_POST['involved_role_witness'] ?? []),
            ]);

            // Any newly chosen files are added; the ones already stored stay.
            $this->storeEvidence($editId);

            Session::clearOld();
            Session::flash('success', 'Naisumite muli ang inyong reklamo.');
            $this->redirect('client/complaint/' . $editId);
        }

        $complaintId = $complaints->file([
            'barangay_id'       => $barangayId,
            'complainant_id'    => Auth::id(),
            'narration'         => $narration,
            'incident_location' => trim($_POST['incident_location'] ?? '') ?: null,
            // ?: not ??: an untouched date input posts an empty string, and
            // MySQL stores that as 0000-00-00, which prints as "Nov 30, -0001".
            'incident_date'     => ($_POST['incident_date'] ?? '') ?: null,
            'incident_time'     => ($_POST['incident_time'] ?? '') ?: null,
            'respondent_name'   => trim($_POST['respondent_name'] ?? '') ?: null,
            'involved_name'          => (array) ($_POST['involved_name'] ?? []),
            'involved_note'          => (array) ($_POST['involved_note'] ?? []),
            'involved_role_respondent'  => (array) ($_POST['involved_role_respondent'] ?? []),
            'involved_role_complainant' => (array) ($_POST['involved_role_complainant'] ?? []),
            'involved_role_witness'     => (array) ($_POST['involved_role_witness'] ?? []),
            'is_anonymous'      => !empty($_POST['is_anonymous']),
            'is_confidential'   => !empty($_POST['is_confidential']),
            'source'            => 'online',
        ]);

        $this->storeEvidence($complaintId);

        Session::clearOld();
        Session::flash('success', 'Naisumite na po ang inyong reklamo.');
        $this->redirect('client/complaint/' . $complaintId);
    }

    /** Move uploaded evidence out of the temp dir and record each file. */
    private function storeEvidence(int $complaintId): void
    {
        if (empty($_FILES['evidence']['name'][0])) return;

        $dir = UPLOAD_PATH . '/evidence/' . $complaintId;
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

        foreach ($_FILES['evidence']['tmp_name'] as $i => $tmp) {
            if ($_FILES['evidence']['error'][$i] !== UPLOAD_ERR_OK) continue;

            $mime = mime_content_type($tmp);
            if (!in_array($mime, $allowed, true)) continue;
            if ($_FILES['evidence']['size'][$i] > 8 * 1024 * 1024) continue;   // 8 MB cap

            $original = basename($_FILES['evidence']['name'][$i]);
            $ext      = pathinfo($original, PATHINFO_EXTENSION);
            $stored   = bin2hex(random_bytes(8)) . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);

            if (move_uploaded_file($tmp, $dir . '/' . $stored)) {
                Database::run(
                    "INSERT INTO complaint_evidence
                        (complaint_id, file_path, file_name, mime_type, file_size, capture_type, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$complaintId, "evidence/{$complaintId}/{$stored}", $original, $mime,
                     $_FILES['evidence']['size'][$i], 'upload', Auth::id()]
                );
            }
        }
    }

    // ── Track and detail ───────────────────────────────────────────────────

    public function track(): void
    {
        $complaints = $this->model('Complaint');

        $filters = [
            'status'   => $_GET['status'] ?? '',
            'barangay' => (int) ($_GET['barangay'] ?? 0),
            'sort'     => in_array($_GET['sort'] ?? '', ['New','Recent'], true) ? $_GET['sort'] : 'New',
            'search'   => trim($_GET['q'] ?? ''),
        ];

        $this->view('client/track', [
            'title'      => 'Track Complaints — BARCOM',
            'complaints' => $complaints->forClient(Auth::id(), $filters),
            'filters'    => $filters,
            'search'     => $filters['search'],
            'statuses'   => Workflow::statuses(Workflow::COMPLAINT),
            // Only the barangays this resident has actually filed to.
            'barangaysFiled' => $complaints->barangaysFiledTo(Auth::id()),
        ]);
    }

    public function complaintDetail($id = null): void
    {
        $id = (int) $id;
        $complaints = $this->model('Complaint');

        $complaint = $complaints->forClientDetail($id, Auth::id());
        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang reklamong ito.');
            $this->redirect('client/track');
        }

        $type = ($complaint['case_type'] ?? 'complaint') === 'incident'
                ? Workflow::INCIDENT : Workflow::COMPLAINT;

        // includeInternal = false: staff-only notes never reach this view.
        $timeline = $complaints->timeline($id, false);

        // The most recent note addressed to the resident, so the panel at the
        // top shows what the barangay last asked of them.
        $latestNote = null;
        foreach (array_reverse($timeline) as $t) {
            if (!empty($t['note'])) { $latestNote = $t; break; }
        }

        $appointments = (new Appointment())->forComplaint($id);
        $next = null;
        foreach ($appointments as $a) {
            if (in_array($a['status'], ['Scheduled','Rescheduled'], true)) { $next = $a; break; }
        }

        $contacts = (new User())->contacts(Auth::id());
        $primary = '';
        foreach ($contacts as $c) {
            if ($primary === '' || $c['is_primary']) $primary = $c['contact_no'];
            if ($c['is_primary']) break;
        }

        $this->view('client/complaint_detail', [
            'title'          => $complaint['tracking_no'] . ' — BARCOM',
            'complaint'      => $complaint,
            'caseType'       => $type,
            // The phase decides what the resident may do, the same way it
            // decides the staff panel.
            'actions'        => Phase::actions($complaint['phase'], 'client', $type,
                                               $complaint['sub_status'] ?? null),
            // Withdrawal is offered once the case is past validation and is
            // not already archived — before that, Cancel is the right verb
            // and is already on the panel.
            // Shown once, then cleared, so a refresh does not repeat it.
            // Which departments were brought in. Read-only for a resident,
            // and no staff names — only the department.
            'collaborators' => $complaints->collaborators($id),
            'updateResult' => (function () {
                $r = $_SESSION['update_result'] ?? null;
                unset($_SESSION['update_result']);
                return $r;
            })(),
            'canWithdraw'    => empty($complaint['withdrawal_requested'])
                                && !in_array($complaint['phase'],
                                             ['Pending','Under Review','Archive'], true),
            'timeline'       => $timeline,
            // false throughout: a note or file marked staff-only never
            // reaches this view, which is the whole point of the flag.
            'extraNotes'     => $complaints->notesByUpdate($id, false),
            'entryFiles'     => $complaints->evidenceByUpdate($id, false),
            'evidence'       => $complaints->evidence($id, false),
            'appointments'   => $appointments,
            'nextAppointment'=> $next,
            'latestNote'     => $latestNote,
            // Pending means the keyword engine chose the category and nobody
            // has verified it yet, so say so.
            'showPreliminaryNotice' => $complaint['status'] === 'Pending',
            'primaryContact' => $primary,
        ]);
    }

    /**
     * Every action the resident can take on their own case. The workflow
     * decides what is legal; this only carries it out.
     */
    public function actOnComplaint(): void
    {
        $this->requirePost();

        $id     = (int) ($_POST['complaint_id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $note   = trim($_POST['note'] ?? '');

        $complaints = $this->model('Complaint');
        $complaint  = $complaints->forClientDetail($id, Auth::id());

        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang reklamong ito.');
            $this->redirect('client/track');
        }

        $type = ($complaint['case_type'] ?? 'complaint') === 'incident'
                ? 'incident' : 'complaint';

        // ── Withdrawal ────────────────────────────────────────────────────
        // Not a phase action, and deliberately not a phase either. The case
        // stays exactly where it is; the flag puts it on the Withdrawal board
        // so staff can see that somebody is waiting on a decision. Until they
        // make one, the case is still that phase's work.
        if ($action === 'Withdraw') {
            if ($note === '') {
                Session::flash('error', 'Isulat po ang dahilan ng pag-withdraw.');
                $this->redirect('client/complaint/' . $id);
            }
            if (!$complaints->requestWithdrawal($id, $note)) {
                Session::flash('error', 'Hindi na maaaring i-withdraw ang kasong ito.');
                $this->redirect('client/complaint/' . $id);
            }

            AuditLogger::log('client_action', 'complaints', $id,
                "{$complaint['tracking_no']}: withdrawal requested by the complainant");

            $this->storeClientFiles($id, $complaints->lastUpdateId());

            // Tell the staff who have to act on it. A request nobody is told
            // about waits until somebody happens to open the board.
            (new Notification())->pushToCaseStaff(
                $id,
                'withdrawal',
                'Withdrawal requested',
                $complaint['tracking_no'] . ' — hiniling ng residente na iurong ang kaso.'
                . ($note !== '' ? ' Dahilan: ' . $note : '')
            );

            Session::flash('success',
                'Naipadala na ang inyong hiling. Susuriin ito ng barangay.');
            $this->clientResult($id, 'You had successfully sent your request.');
        }

        // ── Reschedule request ────────────────────────────────────────────
        // The stage does not change: the schedule is still being arranged,
        // and it is the sub-status that tells staff somebody is waiting on
        // them. Moving the case would take it off the list the staff member
        // is working through.
        if ($action === 'Request Reschedule') {
            $appt = (new Appointment())->latestFor($id);

            if (!$appt || !in_array($complaint['phase'], ['Scheduling', 'Proceedings'], true)) {
                Session::flash('error', 'Wala pong nakatakdang petsa na maaaring baguhin.');
                $this->redirect('client/complaint/' . $id);
            }
            if ($note === '') {
                Session::flash('error', 'Isulat po ang dahilan ng paghiling.');
                $this->redirect('client/complaint/' . $id);
            }

            (new Appointment())->requestReschedule((int) $appt['id'], $note, (int) Auth::id());

            $complaints->changePhase(
                $id, 'Scheduling', 'Reschedule Requested', $note, null,
                'reschedule_request', null, null,
                'Reschedule requested by the complainant'
            );

            $this->storeClientFiles($id, $complaints->lastUpdateId());

            (new Notification())->pushToCaseStaff(
                $id,
                'reschedule',
                'Reschedule requested',
                $complaint['tracking_no'] . ' — hiniling ng residente na ilipat ang petsa.'
                . ($note !== '' ? ' Dahilan: ' . $note : '')
            );

            AuditLogger::log('client_action', 'complaints', $id,
                "{$complaint['tracking_no']}: reschedule requested by the complainant");

            $this->clientResult($id, 'You had successfully sent your request.');
        }

        $def = Phase::actions($complaint['phase'], 'client', $type,
                              $complaint['sub_status'] ?? null)[$action] ?? null;

        if ($def === null) {
            Session::flash('error',
                'Hindi na maaaring gawin ang aksyong ito sa kasalukuyang yugto ng kaso.');
            $this->redirect('client/complaint/' . $id);
        }

        if (($def['note'] ?? 'none') === 'required' && $note === '') {
            Session::flash('error', 'Kailangan ang dahilan para sa aksyong ito.');
            $this->redirect('client/complaint/' . $id);
        }

        $dest = Phase::destination($complaint['phase'], $action, 'client', $type,
                                   $complaint['sub_status'] ?? null);

        $complaints->changePhase($id, $dest['phase'], $dest['sub'], $note ?: null,
                                 null, 'phase_change');

        $this->storeClientFiles($id, $complaints->lastUpdateId());

        AuditLogger::log('client_action', 'complaints', $id,
            "{$complaint['tracking_no']}: {$action} by the complainant");

        $this->clientResult($id, 'You had successfully updated this case.');
    }

    /**
     * The photos and files a resident attached to an action.
     *
     * Always visible to them afterwards: they sent it, so hiding it back from
     * them would be absurd.
     */
    private function storeClientFiles(int $complaintId, ?int $updateId): void
    {
        (new AttachmentStore())->save(
            $complaintId,
            $_FILES['attachments'] ?? null,
            $_POST['attachment_names'] ?? '[]',
            $updateId,
            true
        );
    }

    /**
     * Finish a resident action with the same result dialog staff get.
     *
     * "Go back" returns to the list they came from; "View Update" opens the
     * case as it now stands. Shown once and cleared as it is read, so a
     * refresh does not re-announce something already acknowledged.
     */
    private function clientResult(int $id, string $headline): void
    {
        $_SESSION['update_result'] = [
            'headline' => $headline,
            'back_url' => url('client/track'),
            'view_url' => url('client/complaint/' . $id),
        ];
        $this->redirect('client/complaint/' . $id);
    }

    /**
     * Reopen the entry form on a complaint the resident may still change.
     * Which statuses allow it is the workflow's decision, not this method's.
     */
    public function editComplaint($id = null): void
    {
        $id = (int) $id;
        $complaints = $this->model('Complaint');

        $complaint = $complaints->forClientDetail($id, Auth::id());
        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang reklamong ito.');
            $this->redirect('client/track');
        }

        $type = ($complaint['case_type'] ?? 'complaint') === 'incident'
                ? 'incident' : 'complaint';

        $editable = false;
        foreach (Phase::actions($complaint['phase'], 'client', $type,
                                $complaint['sub_status'] ?? null) as $def) {
            if (!empty($def['edit_form'])) { $editable = true; break; }
        }
        if (!$editable) {
            Session::flash('error', 'Hindi na maaaring baguhin ang hinaing sa yugtong ito.');
            $this->redirect('client/complaint/' . $id);
        }

        $users    = $this->model('User');
        $contacts = $users->contacts(Auth::id());
        $primary  = '';
        foreach ($contacts as $c) {
            if ($primary === '' || $c['is_primary']) $primary = $c['contact_no'];
            if ($c['is_primary']) break;
        }

        $this->view('client/complaint_form', [
            'title'          => 'Edit complaint — BARCOM',
            'barangays'      => (new Barangay())->active(),
            'primaryContact' => $primary,
            'ownBarangay'    => Auth::barangayName(''),
            // Present means the wizard is editing rather than filing.
            'editing'        => $complaint,
            'existingFiles'  => $complaints->evidence($id),
        ]);
    }

    public function replyToCase(): void
    {
        $this->requirePost();

        $id   = (int) ($_POST['complaint_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');

        $complaints = $this->model('Complaint');
        $complaint  = $complaints->forClientDetail($id, Auth::id());

        if (!$complaint || $note === '') {
            Session::flash('error', 'Walang nailagay na sagot.');
            $this->redirect('client/complaint/' . $id);
        }

        $complaints->addUpdate($id, 'note', null, null, $note);
        $complaints->update($id, ['needs_client_action' => 0, 'client_action_note' => null]);

        Session::flash('success', 'Naipadala na po ang inyong sagot.');
        $this->redirect('client/complaint/' . $id);
    }

    // ── Appointments, notifications, bulletin ──────────────────────────────



    public function appointments(): void
    {
        $this->view('client/appointments', [
            'title'        => 'Appointments — BARCOM',
            'appointments' => (new Appointment())->forClient(Auth::id()),
        ]);
    }

    public function notifications(): void
    {
        $this->view('client/notifications', [
            'title'         => 'Notifications — BARCOM',
            'notifications' => (new Notification())->forUser(Auth::id()),
        ]);
    }

    public function markAllRead(): void
    {
        $this->requirePost();
        (new Notification())->markAllRead(Auth::id());
        $this->redirect('client/notifications');
    }

    /**
     * Bulletin — announcements plus the complaints-by-category heatmap.
     * The heatmap reads real cases, so a quiet week genuinely looks quiet.
     */
    public function bulletin(): void
    {
        // Announcements only. The heatmap moved to Analytics, where it sits
        // with the rest of the city-wide figures rather than under the
        // barangay's notices.
        $filters = ['search' => trim($_GET['q'] ?? '')];

        $this->view('client/bulletin', [
            'title'      => 'Bulletin — BARCOM',
            'posts'      => (new Bulletin())->feed(Auth::barangayId(), false, $filters),
            'filters'    => $filters,
        ]);
    }


    /** A hearing on the resident's own case. */
    /**
     * The resident asks for a different hearing date.
     *
     * This is the one thing that produces the Reschedule Requested
     * sub-status, and it is deliberately a request rather than a change: the
     * hearing keeps its date until staff agree, because the other party was
     * told the original one.
     */
    public function requestReschedule(): void
    {
        $this->requirePost();

        $apptId = (int) ($_POST['appointment_id'] ?? 0);
        $reason = trim($_POST['note'] ?? '');

        $appointments = new Appointment();
        $appt         = $appointments->detail($apptId);

        $complaints = $this->model('Complaint');
        $complaint  = $appt
            ? $complaints->forClientDetail((int) $appt['complaint_id'], Auth::id())
            : null;

        if (!$appt || !$complaint) {
            Session::flash('error', 'Wala kayong access sa appointment na ito.');
            $this->redirect('client/appointments');
        }

        $back = 'client/appointment/' . $apptId;

        if ($reason === '') {
            Session::flash('error', 'Isulat po ang dahilan ng paghiling ng ibang petsa.');
            $this->redirect($back);
        }

        // A complaint, and one that still has a hearing ahead of it.
        //
        // Both Scheduling and Proceedings qualify. Scheduling was missing
        // before, which meant a resident who could see a date being arranged
        // had no way to say they could not make it until it had already been
        // confirmed — the point at which the other party has also been told.
        if (($complaint['case_type'] ?? 'complaint') !== 'complaint'
            || !in_array($complaint['phase'], ['Scheduling', 'Proceedings'], true)) {
            Session::flash('error', 'Hindi na maaaring hilingin ang pagbabago ng petsa.');
            $this->redirect($back);
        }

        if (!$appointments->requestReschedule($apptId, $reason, (int) Auth::id())) {
            Session::flash('error', 'Hindi na maaaring baguhin ang appointment na ito.');
            $this->redirect($back);
        }

        $id = (int) $complaint['id'];

        $u   = Auth::user() ?? [];
        $who = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));

        $complaints->changePhase(
            $id, 'Scheduling', 'Reschedule Requested', $reason, null,
            'reschedule_request', 'appointment', $apptId,
            // Auth::user() can return null if the account vanished mid-session,
            // so the name is read defensively rather than dereferenced twice.
            'Reschedule requested by ' . ($who !== '' ? $who : 'the complainant')
        );

        // Whoever arranged the hearing is who has to answer for it.
        $notify = (int) ($complaint['assigned_to'] ?: $appt['created_by'] ?: 0);
        if ($notify) {
            (new Notification())->push(
                $notify, 'appointment',
                'Hiling na ibang petsa — ' . $complaint['tracking_no'],
                $reason, $id
            );
        }

        AuditLogger::log('client_action', 'complaints', $id,
            "{$complaint['tracking_no']}: reschedule requested by the complainant");

        Session::flash('success',
            'Naipadala na ang inyong hiling. Mananatili ang kasalukuyang petsa hangga\'t '
            . 'wala pang pasya ang barangay.');
        $this->redirect($back);
    }

    public function appointmentDetail($id = null): void
    {
        $appt = (new Appointment())->detail((int) $id);

        if (!$appt || !$this->model('Complaint')
                ->forClientDetail((int) $appt['complaint_id'], Auth::id())) {
            Session::flash('error', 'Wala kayong access sa appointment na ito.');
            $this->redirect('client/appointments');
        }

        $case = $this->model('Complaint')->forClientDetail((int) $appt['complaint_id'], Auth::id());

        $this->view('client/appointment_detail', [
            'title'   => 'Appointment — ' . $appt['tracking_no'],
            'appt'    => $appt,
            // Offered while there is still a hearing ahead and nobody has
            // already asked. Scheduling counts as well as Proceedings: a
            // resident who can see a date being arranged should be able to
            // say they cannot make it before the other party is told, not
            // only afterwards.
            'canRequestReschedule' =>
                  ($case['case_type'] ?? 'complaint') === 'complaint'
               && in_array($case['phase'] ?? '', ['Scheduling', 'Proceedings'], true)
               && in_array($appt['status'], ['Scheduled','Rescheduled'], true),
            'backUrl' => url('client/complaint/' . $appt['complaint_id']),
        ]);
    }


    /**
     * The public analytics board.
     *
     * The tier decides what is added to the city-wide view, and it is fixed
     * here rather than taken from the request — a role cannot ask for a
     * deeper view than it has by editing the URL.
     */
    public function analytics(): void
    {
        // One model behind both pages, so Analytics and Reports can never
        // disagree about a number. The filters are read here and passed
        // straight through; nothing is computed in the controller.
        $period = in_array($_GET['period'] ?? '', Analytics::PERIODS, true)
                ? $_GET['period'] : 'Monthly';

        $opts = [
            'period'      => $period,
            'start'       => trim($_GET['start'] ?? ''),
            'end'         => trim($_GET['end'] ?? ''),
            'category'    => (int) ($_GET['category'] ?? 0) ?: '',
            'record_type' => in_array($_GET['record_type'] ?? '', ['complaint','incident'], true)
                           ? $_GET['record_type'] : 'both',
        ];

        $scopeId = (int) ($_GET['barangay'] ?? 0) ?: null;

        // Built once: this runs every analytics query.
        $analyticsData = Analytics::build($period, $scopeId, $opts);

        $this->view('client/analytics', [
            'title'      => 'Analytics — BARCOM',
            'tier'       => 'client',
            'period'     => $period,
            'opts'       => $opts,
            'scopeId'    => $scopeId,
            'barangays'  => (new Barangay())->active(),
            'categories' => (new Category())->active(),
            'analytics'  => $analyticsData,
            // The same barangay figures, with coordinates, for the map.
            'mapPoints'  => Analytics::mapPoints($analyticsData['geographic'] ?? [],
                Analytics::range($period, $opts['start'] ?? null, $opts['end'] ?? null)),
        ]);
    }

    // ── Settings ───────────────────────────────────────────────────────────

    public function settings(): void
    {
        $users = $this->model('User');
        // Only an internal complaint route is accepted as a return target, so
        // the link cannot be pointed somewhere else by a crafted query string.
        $returnTo = null;
        if (($_GET['from'] ?? '') === 'complaint') {
            $editId   = (int) ($_GET['edit'] ?? 0);
            $returnTo = $editId
                ? url('client/complaint/edit/' . $editId)
                : url('client/complaint/new');
        }

        $this->view('client/settings', [
            // The most recent upload, so the screen can report the decision.
            'idRecord'     => Database::one(
                "SELECT * FROM user_ids WHERE user_id = ? ORDER BY created_at DESC LIMIT 1",
                [Auth::id()]),
            'contacts'     => $this->model('User')->contacts(Auth::id()),
            'smsAvailable' => $this->smsAvailable(),
            'title'     => 'Settings — BARCOM',
            'returnTo'  => $returnTo,
            'user'      => Auth::user(),
            'contacts'  => $users->contacts(Auth::id()),
            'barangays' => (new Barangay())->active(),
            'idRecord'  => Database::one(
                "SELECT * FROM user_ids WHERE user_id = ? ORDER BY id DESC LIMIT 1", [Auth::id()]
            ),
        ]);
    }

    public function saveProfile(): void
    {
        $this->requirePost();

        (new User())->update(Auth::id(), [
            'first_name'   => trim($_POST['first_name'] ?? ''),
            'middle_name'  => trim($_POST['middle_name'] ?? '') ?: null,
            'last_name'    => trim($_POST['last_name'] ?? ''),
            'suffix'       => trim($_POST['suffix'] ?? '') ?: null,
            'birthdate'    => $_POST['birthdate'] ?? null,
            'sex'          => $_POST['sex'] ?? null,
            'civil_status' => $_POST['civil_status'] ?? null,
            'address'      => trim($_POST['address'] ?? '') ?: null,
            'purok'        => trim($_POST['purok'] ?? '') ?: null,
            'barangay_id'  => !empty($_POST['barangay_id']) ? (int) $_POST['barangay_id'] : null,
        ]);

        Session::flash('success', 'Na-update na ang inyong profile.');
        $this->redirect('client/settings');
    }

    public function saveContact(): void
    {
        $this->requirePost();

        $raw    = trim($_POST['contact_no'] ?? '');
        $number = phMobile($raw);
        if ($number === null) {
            Session::flash('error', phMobileError($raw));
            $this->redirect('client/settings');
        }

        (new User())->addContact(Auth::id(), $number, trim($_POST['label'] ?? 'Mobile'));
        Session::flash('success', 'Naidagdag na ang contact number.');
        $this->redirect('client/settings');
    }

    public function uploadId(): void
    {
        $this->requirePost();

        // The shared attachments block posts as attachments[], whether the
        // resident picked a file or took the photo there and then. The older
        // single id_file input is still accepted so nothing breaks mid-upload.
        $tmpName = null;
        $origName = '';

        if (!empty($_FILES['attachments']['name'][0])
            && $_FILES['attachments']['error'][0] === UPLOAD_ERR_OK) {
            $tmpName  = $_FILES['attachments']['tmp_name'][0];
            $origName = $_FILES['attachments']['name'][0];
        } elseif (!empty($_FILES['id_file']) && $_FILES['id_file']['error'] === UPLOAD_ERR_OK) {
            $tmpName  = $_FILES['id_file']['tmp_name'];
            $origName = $_FILES['id_file']['name'];
        }

        if ($tmpName === null) {
            Session::flash('error', 'Walang na-upload na larawan ng ID.');
            $this->redirect('client/settings');
        }

        $idType = trim($_POST['id_type'] ?? '');
        $allowedTypes = ['PhilSys (National ID)', "Driver's License", 'Passport',
                         'UMID', "Voter's ID", 'Postal ID'];
        if (!in_array($idType, $allowedTypes, true)) {
            Session::flash('error', 'Piliin po ang uri ng ID.');
            $this->redirect('client/settings');
        }

        $mime = mime_content_type($tmpName);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            Session::flash('error', 'JPG, PNG o WEBP lang po ang tinatanggap.');
            $this->redirect('client/settings');
        }

        $dir = UPLOAD_PATH . '/ids';
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $ext    = pathinfo($origName, PATHINFO_EXTENSION) ?: 'jpg';
        $stored = 'id_' . Auth::id() . '_' . bin2hex(random_bytes(6)) . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);

        if (move_uploaded_file($tmpName, $dir . '/' . $stored)) {
            Database::run(
                "INSERT INTO user_ids (user_id, id_type, file_path, status) VALUES (?, ?, ?, 'pending')",
                [Auth::id(), $idType, 'ids/' . $stored]
            );
            (new User())->update(Auth::id(), ['id_status' => 'pending']);
            Session::flash('success', 'Naipasa na ang ID. Hintayin po ang verification.');
        } else {
            Session::flash('error', 'Hindi na-save ang file. Subukan muli.');
        }

        $this->redirect('client/settings');
    }

    public function changePassword(): void
    {
        $this->requirePost();

        $users = $this->model('User');
        $old   = $_POST['old_password'] ?? '';
        $new   = $_POST['new_password'] ?? '';

        if (!$users->verifyPassword(Auth::id(), $old)) {
            Session::flash('error', 'Mali ang kasalukuyang password.');
            $this->redirect('client/settings');
        }
        // The rule lives in Auth so this flow and the reset flow agree.
        if (($problem = Auth::passwordProblem($new)) !== null) {
            Session::flash('error', $problem);
            $this->redirect('client/settings');
        }
        if ($new !== ($_POST['confirm_password'] ?? '')) {
            Session::flash('error', 'Hindi magkatugma ang dalawang password.');
            $this->redirect('client/settings');
        }

        $users->updatePassword(Auth::id(), $new);
        AuditLogger::log('change_password', 'users', Auth::id(), 'Changed own password');
        Session::flash('success', 'Napalitan na ang inyong password.');
        $this->redirect('client/settings');
    }

    public function savePrefs(): void
    {
        $this->requirePost();
        (new User())->update(Auth::id(), [
            'dark_mode'    => !empty($_POST['dark_mode'])    ? 1 : 0,
            'notify_email' => !empty($_POST['notify_email']) ? 1 : 0,
            'notify_sms'   => !empty($_POST['notify_sms'])   ? 1 : 0,
        ]);
        $this->redirect('client/settings');
    }
}
