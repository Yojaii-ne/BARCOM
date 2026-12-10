<?php
/**
 * AdminController — the Barangay Secretary.
 *
 * The Admin sits between the Employee and the Superadmin: scoped to one
 * barangay like an employee, but holding the approval powers the workflow
 * reserves for 'admin' — escalate, return, close, terminate, and unlocking
 * cases staff have raised.
 *
 * Where behaviour is identical to the employee's, this controller reuses the
 * same models and views rather than copying them, so the two cannot drift.
 */
class AdminController extends Controller
{
    // Preferences and contact numbers work the same for every role.
    use ManagesSettings;

    protected function settingsRoute(): string
    {
        return 'admin/settings';
    }

    public function __construct()
    {
        $this->requireRole('admin');
    }

    // ── Home ───────────────────────────────────────────────────────────────

    public function home(): void
    {
        $complaints = $this->model('Complaint');
        $brgy       = Auth::barangayId();
        $counts     = $complaints->statusCounts($brgy);

        // Hearings within two days, which is what the section shows.
        $upcoming = (new Appointment())->upcoming(Auth::barangayId());

        $this->view('admin/home', [
            'upcoming'   => $upcoming,
            'title'       => 'Admin Home — BARCOM',
            'todayLabel'  => todayLabel(),
            'firstName'   => Auth::firstName(),
            'counts'      => $counts,
            'activeTotal' => array_sum(array_intersect_key($counts, array_flip(Complaint::ACTIVE))),
                        // The queues live on Alerts now; the count is what points there.
            'unread'      => (new Notification())->unreadCount(Auth::id()),
        ]);
    }

    // ── Cases ──────────────────────────────────────────────────────────────

    /**
     * The Cases Board: two tabs, the three boards on top, then the queues
     * that need a decision and the recent entries below them.
     */
    public function cases(): void
    {
        $complaints = $this->model('Complaint');
        $categories = $this->model('Category');
        $brgy       = Auth::barangayId();

        $tab  = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type = $tab === 'incidents' ? Workflow::INCIDENT : Workflow::COMPLAINT;

        $scopes = Phase::scopes($type);
        $rawCategory = $_GET['category'] ?? '';
        $filters = [
            'search'    => trim($_GET['q'] ?? ''),
            'scope'     => in_array($_GET['scope'] ?? '', $scopes, true) ? $_GET['scope'] : 'All cases',
            'category'  => $rawCategory === 'none' ? 'none' : (int) $rawCategory,
            'case_type' => $type,
            // The board's entry list is the part people read first, so how it
            // is ordered is their choice rather than a fixed one.
            'sort'      => ($_GET['sort'] ?? '') === 'Oldest' ? 'Oldest' : 'Newest',
        ];

        // Searching opens a dialog rather than a list far below the boards, so
        // the results are gathered here and rendered into it.
        $results = $filters['search'] !== ''
            ? $complaints->forBarangay($brgy, $filters)
            : [];

        $this->view('admin/cases', [
            'title'      => 'Cases — BARCOM',
            'tab'        => $tab,
            'caseType'   => $type,
            'counts'     => $complaints->phaseCounts($brgy, $filters),
            'boards'     => Phase::boards($type),
            // The two queues that need the Admin, newest first.
            // Driven by the stage, not the legacy status. 'Raised' and
            // 'Forwarded' were the old words for these two queues, and the
            // stage model no longer writes 'Forwarded' at all — so both lists
            // had quietly stopped filling.
            'decisions'   => $complaints->byPhase($brgy, $filters + ['phase' => 'Intervention', 'sort' => 'Newest']),
            'escalations' => $complaints->byPhase($brgy, $filters + ['phase' => 'Approving',     'sort' => 'Newest']),
            'recent'      => $complaints->forBarangay($brgy, $filters),
            'categories'  => $categories->visibleTo(Auth::id()),
            'scopes'      => $scopes,
            'filters'     => $filters,
            'results'     => $results,
        ]);
    }

    /** The list behind a board tile. */
    public function entriesByStatus($status = null): void
    {
        $status = urldecode((string) $status);
        $tab    = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type   = $tab === 'incidents' ? Workflow::INCIDENT : Workflow::COMPLAINT;

        if (!in_array($status, Workflow::statuses($type), true)) {
            $this->redirect('admin/cases?tab=' . $tab);
        }

        $scopes = Phase::scopes($type);
        $rawCategory = $_GET['category'] ?? '';
        $filters = [
            'status'    => $status,
            'search'    => trim($_GET['q'] ?? ''),
            'sort'      => ($_GET['sort'] ?? 'Newest') === 'Oldest' ? 'Oldest' : 'Newest',
            'scope'     => in_array($_GET['scope'] ?? '', $scopes, true) ? $_GET['scope'] : 'All cases',
            'category'  => $rawCategory === 'none' ? 'none' : (int) $rawCategory,
            'case_type' => $type,
        ];

        $this->view('admin/entries_by_status', [
            'title'      => $status . ' — BARCOM',
            'status'     => $status,
            'tab'        => $tab,
            'caseType'   => $type,
            'complaints' => $this->model('Complaint')->forBarangay(Auth::barangayId(), $filters),
            'filters'    => $filters,
            'search'     => $filters['search'],
            'sort'       => $filters['sort'],
            'categories' => $this->model('Category')->visibleTo(Auth::id()),
            'scopes'     => $scopes,
        ]);
    }

    /**
     * Bring another department onto a case.
     *
     * Checked against the case the person can actually see, so a case outside
     * their barangay — or one the confidentiality rules hide — cannot be
     * shared onward by posting its id.
     */
    public function addCollaborator(): void
    {
        // requirePost() verifies the CSRF token as well.
        $this->requirePost();

        $complaints = new Complaint();
        $id         = (int) ($_POST['complaint_id'] ?? 0);
        $complaint  = $complaints->detail($id);

        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang kaso.');
            $this->redirect('admin/cases');
        }

        // Somebody seeing the case only because their own desk was invited,
        // without the confidential category, must not widen it further.
        if ($complaints->isRestrictedFor($complaint)) {
            Session::flash('error', 'Wala kayong access na magdagdag ng departamento sa kasong ito.');
            $this->redirect('admin/case/' . $id);
        }

        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $note       = trim($_POST['note'] ?? '');

        if (!$complaints->addCollaborator($id, $categoryId, $note)) {
            Session::flash('error', 'Kasama na ang departamentong iyon sa kasong ito.');
            $this->redirect('admin/case/' . $id);
        }

        $name = (string) Database::scalar("SELECT name FROM categories WHERE id = ?", [$categoryId]);

        // Recorded on the timeline: who else can see a case is part of its
        // history, not a setting that changes quietly.
        $complaints->changePhase(
            $id, $complaint['phase'], $complaint['sub_status'], $note ?: null, null,
            'collaboration', null, null,
            'Brought in ' . $name . ($note !== '' ? ': ' . $note : '')
        );

        // Tell the desk that was brought in.
        (new Notification())->pushToCaseStaff(
            $id, 'assignment', 'Case shared with your department',
            $complaint['tracking_no'] . ' — isinama ang ' . $name . ' sa kasong ito.'
        );

        Session::flash('success', 'Naidagdag na ang departamento.');
        $this->redirect('admin/case/' . $id);
    }

    /** Take a department off a case. Its own categories are untouched. */
    public function removeCollaborator(): void
    {
        // requirePost() verifies the CSRF token as well.
        $this->requirePost();

        $complaints = new Complaint();
        $id         = (int) ($_POST['complaint_id'] ?? 0);
        $complaint  = $complaints->detail($id);

        if (!$complaint || $complaints->isRestrictedFor($complaint)) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('admin/cases');
        }

        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $name = (string) Database::scalar("SELECT name FROM categories WHERE id = ?", [$categoryId]);
        $complaints->removeCollaborator($id, $categoryId);

        $complaints->changePhase(
            $id, $complaint['phase'], $complaint['sub_status'], null, null,
            'collaboration', null, null,
            'Removed ' . $name . ' from this case'
        );

        Session::flash('success', 'Naalis na ang departamento.');
        $this->redirect('admin/case/' . $id);
    }

    public function caseDetail($id = null): void
    {
        $id = (int) $id;
        $complaints = $this->model('Complaint');

        $complaint = $complaints->detail($id);
        if (!$complaint || (int) $complaint['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('admin/cases');
        }

        if ($complaint['is_confidential']) {
            AuditLogger::viewedConfidential($id, $complaint['tracking_no']);
        }

        $type    = ($complaint['case_type'] ?? 'complaint') === 'incident'
                   ? Workflow::INCIDENT : Workflow::COMPLAINT;
        $forms   = $this->model('FormRecord');

        $this->view('admin/case_detail', [
            // The Schedule dialog offers these as presiding officials.
            'officials'  => (new User())->officials(Auth::barangayId()),
            'title'        => $complaint['tracking_no'] . ' — BARCOM',
            'complaint'    => $complaint,
            'caseType'     => $type,
            // The phase decides the panel; the view never names one itself.
            'actions'      => Phase::actions($complaint['phase'], 'admin', $type,
                                            $complaint['sub_status'] ?? null),
            'timeline'     => $complaints->timeline($id, true),
            // Notes and files are grouped by the timeline entry they arrived
            // with, so an internal observation shows beside the photograph it
            // refers to rather than in a separate pile.
            'extraNotes'   => $complaints->notesByUpdate($id, true),
            'entryFiles'   => $complaints->evidenceByUpdate($id, true),
            'evidence'     => $complaints->evidence($id),
            // Everything attached to the case, from anyone, newest
            // first. Gathered once here rather than per timeline entry:
            // \"show me the photos\" is a question about the case.
            'gallery'      => $complaints->gallery($id, true),
            // Who is on this case, for Privacy Options: the assignee
            // and everyone who has acted on it.
            'staffOnCase'  => $complaints->staffOnCase($id),
            // Only staff the case would actually be visible to. Empty
            // for a confidential case nobody holds the desk for, and the
            // view then leaves the control out rather than showing it
            // empty.
            // Departments brought in to help, and the ones still available.
            // Every active department, for labelling an attachment.
            'departments'   => (new Category())->active(),
            'collaborators' => $complaints->collaborators($id),
            'collabOptions' => (new Category())->available($id),
            // A desk invited onto a confidential case it does not hold may act
            // but not read; the view hides the details.
            'restricted'    => $complaints->isRestrictedFor($complaint),
            'assignableStaff' => (new User())->assignableFor($id, (int) $complaint['barangay_id']),
            // The Monitoring or Proceeding Sheet behind each timeline
            // entry, so View details can show it in place.
            'sheetsByUpdate' => $complaints->sheetsByUpdate($id),
            // Shown once. Cleared as it is read, so a refresh does not
            // re-announce an update the person has already acknowledged.
            'updateResult' => (function () {
                $r = $_SESSION['update_result'] ?? null;
                unset($_SESSION['update_result']);
                return $r;
            })(),
            'appointments' => (new Appointment())->forComplaint($id),
            'idl'          => $forms->idlFor($id),
            'iirs'         => $forms->iirFor($id),
            'categories'   => (new Category())->active(),
            // The Assign Staff dropdown asks the same question as the
            // Privacy panel, so it gets the same answer: only staff
            // this case would actually be visible to.
            'staff'        => (new User())->assignableFor($id, (int) $complaint['barangay_id']),
            'processChoices' => Workflow::processChoices(),
            'agencies'     => Workflow::agencies(),
        ]);
    }

    /**
     * Every case action the Admin can take routes through here, so the
     * workflow decides what is legal rather than this controller.
     */
    public function act(): void
    {
        $this->requirePost();

        $id     = (int) ($_POST['complaint_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        $complaints = $this->model('Complaint');
        $complaint  = $complaints->detail($id);

        if (!$complaint || (int) $complaint['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('admin/cases');
        }

        // The Admin's panel is the employee's, plus the two actions that are
        // theirs alone at Disposition and Archive. Which of those apply is
        // Phase's decision, so this method does not name any of them.
        $result = CaseAction::run($complaint, 'admin', $action, $_POST, $_FILES);

        if (!$result['ok']) {
            Session::flash('error', $result['error']);
            $this->redirect('admin/case/' . $id);
        }

        $complaints->claim($id);
        $this->notifyComplainant($complaint, trim($_POST['note'] ?? ''));

        // What the success dialog needs: where the case was, so "Go back"
        // returns to the list the person came from, and where it now is, so
        // "View Update" opens it in its new stage. Only the handler knows
        // both, and after the redirect neither is recoverable from the URL.
        $_SESSION['update_result'] = [
            'message'  => $result['message'],
            // Same tab as the case. "Go back" that lands on the other
            // tab shows an empty list, which reads as the case having
            // vanished rather than as the wrong tab being open.
            'back_url' => url('admin/cases/phase/' . Phase::slug($result['from'] ?? $complaint['phase']))
                        . '?tab=' . (($complaint['case_type'] ?? 'complaint') === 'incident'
                                     ? 'incidents' : 'complaints'),
            'view_url' => url('admin/case/' . $id),
        ];

        Session::flash('success', $result['message']);
        $this->redirect('admin/case/' . $id);
    }

    /** Privacy Options, same as the employee's but barangay-scoped. */
    /**
     * Assign, or unassign, a case.
     *
     * The person chosen must be one the case would actually be visible to.
     * Checked here as well as in the dropdown, because a posted form can name
     * anybody: assigning a VAWC case to a staff member without that desk
     * would create a case they hold but cannot open.
     */
    public function assignCase(): void
    {
        $this->requireRole('admin');

        $complaints = new Complaint();
        $id         = (int) ($_POST['complaint_id'] ?? 0);
        $complaint  = $complaints->findVisible($id);

        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang kaso.');
            $this->redirect('admin/cases');
        }

        $to = (int) ($_POST['assign_to'] ?? 0);

        if ($to > 0) {
            $allowed = array_column(
                (new User())->assignableFor($id, (int) $complaint['barangay_id']), 'id');

            if (!in_array($to, array_map('intval', $allowed), true)) {
                Session::flash('error',
                    'Walang access ang staff na iyon sa kategorya ng kasong ito.');
                $this->redirect('admin/case/' . $id);
            }
        }

        $complaints->update($id, ['assigned_to' => $to ?: null]);

        $who = $to ? (new User())->find($to) : null;
        $complaints->changePhase(
            $id, $complaint['phase'], $complaint['sub_status'], null, null,
            'assigned', null, null,
            $who
                ? 'Assigned to ' . trim($who['first_name'] . ' ' . $who['last_name'])
                  . ' by ' . trim((Auth::user()['first_name'] ?? '') . ' ' . (Auth::user()['last_name'] ?? ''))
                : 'Assignment cleared by ' . trim((Auth::user()['first_name'] ?? '') . ' ' . (Auth::user()['last_name'] ?? ''))
        );

        // Tell the person it was handed to. Being assigned work you are
        // never told about is the same as not being assigned it.
        if ($to && $to !== (int) Auth::id()) {
            (new Notification())->push(
                $to,
                'assignment',
                'Case assigned to you',
                $complaint['tracking_no'] . ' — itinalaga sa inyo ang kasong ito.',
                $id
            );
        }

        Session::flash('success', $to ? 'Naitalaga na ang kaso.' : 'Inalis ang pagtatalaga.');
        $this->redirect('admin/case/' . $id);
    }

    public function setPrivacy(): void
    {
        $this->requirePost();

        $id = (int) ($_POST['complaint_id'] ?? 0);
        $complaints = $this->model('Complaint');
        $complaint  = $complaints->detail($id);

        if (!$complaint || (int) $complaint['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('admin/cases');
        }

        $assignTo = (int) ($_POST['assign_to'] ?? 0) ?: null;
        if ($assignTo) {
            $ok = Database::scalar(
                "SELECT COUNT(*) FROM users WHERE id = ? AND barangay_id = ?
                 AND role IN ('employee','admin') AND is_archived = 0",
                [$assignTo, Auth::barangayId()]
            );
            if (!$ok) {
                Session::flash('error', 'Hindi kabilang sa barangay na ito ang napiling kawani.');
                $this->redirect('admin/case/' . $id);
            }
        }

        $complaints->setPrivacy($id, !empty($_POST['is_private']), $assignTo,
                                trim($_POST['privacy_note'] ?? '') ?: null);

        Session::flash('success', 'Na-update na ang privacy options.');
        $this->redirect('admin/case/' . $id);
    }

    /**
     * Files attached from an action dialog become case evidence. Identical to
     * the employee's, and deliberately the same code path: two copies would
     * drift the moment one is changed.
     */
    private function storeActionFile(int $complaintId): void
    {
        (new AttachmentStore())->save($complaintId, $_FILES['attachments'] ?? null,
                                      $_POST['attachment_names'] ?? '[]');
    }

    private function notifyComplainant(array $complaint, ?string $note): void
    {
        if (empty($complaint['complainant_id'])) return;
        (new Notification())->push(
            (int) $complaint['complainant_id'],
            'status',
            'May update sa ' . $complaint['tracking_no'],
            $note ?: 'May bagong aksyon sa inyong reklamo.',
            (int) $complaint['id']
        );
    }

    // ── People ─────────────────────────────────────────────────────────────


    /**
     * Citizens — three tabs: registered Clients, Complainants and
     * Respondents. The last two are built from names recorded on complaints,
     * IDLs and IIRs, so they include people with no account.
     */
    public function citizens(): void
    {
        $tab = in_array($_GET['tab'] ?? '', ['clients','complainants','respondents'], true)
             ? $_GET['tab'] : 'clients';

        $filters = [
            'search'   => trim($_GET['q'] ?? ''),
            'sort'     => in_array($_GET['sort'] ?? '', ['A-Z','Z-A','Newest','Oldest'], true)
                          ? $_GET['sort'] : 'A-Z',
            'barangay' => (int) ($_GET['barangay'] ?? 0),
            'archived' => !empty($_GET['archived']),
        ];
        // Each sub-tab is one real id_status; 'all' remains the default so
        // opening Citizens shows every client rather than a filtered slice.
        $clientState = in_array($_GET['state'] ?? '', ['all','none','pending','verified'], true)
                     ? $_GET['state'] : 'all';

        $scopeId    = Auth::barangayId();
        $scopeLabel = 'Mga residente ng Dasmariñas';

        if ($tab === 'clients') {
            $people = (new User())->citizens($scopeId, $filters + ['id_status' => $clientState]);
        } else {
            $role   = $tab === 'complainants' ? 'complainant' : 'respondent';
            $people = (new CasePerson())->directory($role, $filters, $scopeId);
        }

        // The three ID states as counts, so the Admin sees the size of the
        // verification queue before opening it.
        $clientCounts = ['none' => 0, 'pending' => 0, 'verified' => 0];
        foreach (Database::all(
            "SELECT id_status, COUNT(*) AS n FROM users
             WHERE role = 'client' GROUP BY id_status") as $r) {
            $key = $r['id_status'] === 'rejected' ? 'pending' : $r['id_status'];
            if (isset($clientCounts[$key])) $clientCounts[$key] += (int) $r['n'];
        }

        $this->view('admin/citizens', [
            'title'       => 'Citizens — BARCOM',
            'clientCounts'=> $clientCounts,
            'canOpenClients' => true,
            'tab'         => $tab,
            'clientState' => $clientState,
            'people'      => $people,
            'filters'     => $filters,
            'scopeLabel'  => $scopeLabel,
            'barangays'   => (new Barangay())->active(),
            'pendingIds'  => Database::all(
                "SELECT ui.*, CONCAT(u.first_name,' ',u.last_name) AS resident_name
                 FROM user_ids ui JOIN users u ON u.id = ui.user_id
                 WHERE ui.status = 'pending' AND u.barangay_id = ?
                 ORDER BY ui.created_at",
                [Auth::barangayId()]
            ),
        ]);
    }

    /**
     * One resident's record — the details they entered in their own account.
     *
     * Read-only: they are the resident's own to change. The ID decision is
     * separate and belongs to the Admin and Superadmin.
     */
    public function clientDetail($id = null): void
    {
        $users  = $this->model('User');
        $person = Database::one(
            "SELECT u.*, b.name AS barangay_name
             FROM users u LEFT JOIN barangays b ON b.id = u.barangay_id
             WHERE u.id = ? AND u.role = 'client'",
            [(int) $id]
        );

        if (!$person) {
            Session::flash('error', 'Hindi mahanap ang residenteng ito.');
            $this->redirect('admin/citizens?tab=clients');
        }

        $complaints = Database::all(
            "SELECT c.id, c.tracking_no, c.status, c.created_at, cat.name AS category_name
             FROM complaints c LEFT JOIN categories cat ON cat.id = c.category_id
             WHERE c.complainant_id = ? ORDER BY c.created_at DESC LIMIT 50",
            [(int) $id]
        );

        $this->view('admin/client_detail', [
            'title'          => trim($person['first_name'] . ' ' . $person['last_name']) . ' — BARCOM',
            'person'         => $person,
            'contacts'       => $users->contacts((int) $id),
            'idRecord'       => Database::one(
                "SELECT * FROM user_ids WHERE user_id = ? ORDER BY created_at DESC LIMIT 1", [(int) $id]),
            'complaints'     => $complaints,
            'complaintCount' => count($complaints),
            'canVerify'      => true,
            'backState'      => in_array($_GET['state'] ?? '', ['all','none','pending','verified'], true)
                                ? $_GET['state'] : 'all',
        ]);
    }

    public function verifyId(): void
    {
        $this->requirePost();

        $idRecordId = (int) ($_POST['id_record_id'] ?? 0);
        $decision   = ($_POST['decision'] ?? '') === 'verified' ? 'verified' : 'rejected';
        $note       = trim($_POST['note'] ?? '') ?: null;

        $record = Database::one("SELECT * FROM user_ids WHERE id = ?", [$idRecordId]);
        if (!$record) $this->redirect('admin/citizens');

        Database::run(
            "UPDATE user_ids SET status = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW() WHERE id = ?",
            [$decision, Auth::id(), $note, $idRecordId]
        );
        (new User())->update((int) $record['user_id'], ['id_status' => $decision]);

        (new Notification())->push(
            (int) $record['user_id'], 'approval',
            $decision === 'verified' ? 'Na-verify na ang inyong ID' : 'Hindi natanggap ang inyong ID',
            $note ?: ''
        );

        AuditLogger::log('verify_id', 'user_ids', $idRecordId, "ID {$decision}");
        Session::flash('success', 'Naitala ang desisyon.');

        if (($_POST['return'] ?? '') === 'client') {
            $this->redirect('admin/client/' . (int) $record['user_id']);
        }
        $this->redirect('admin/citizens?tab=clients');
    }

    /** The barangay's staff. Employees read; only the Admin manages. */
    public function employees(): void
    {
        $users = $this->model('User');
        $this->view('admin/employees', [
            'title'        => 'Employees — BARCOM',
            'staff'        => $users->staffWithDesks(Auth::barangayId(), !empty($_GET['archived'])),
            'categories'   => (new Category())->active(),
            'showArchived' => !empty($_GET['archived']),
            'barangayName' => (string) Database::scalar("SELECT name FROM barangays WHERE id = ?", [(int) Auth::barangayId()]),
            'canManage'    => true,
        ]);
    }

    /** One staff member's full profile. */
    /**
     * Give a staff member a desk.
     *
     * A desk decides which confidential cases somebody may open, so this is
     * recorded in the audit log like any other grant of access — a quiet
     * change to who can read a VAWC case is exactly the kind of thing that
     * should leave a trace.
     */
    public function addEmployeeDesk(): void
    {
        $this->requirePost();
        $this->requireRole('admin');

        $users  = $this->model('User');
        $userId = (int) ($_POST['user_id'] ?? 0);
        $catId  = (int) ($_POST['category_id'] ?? 0);
        $person = $users->find($userId);

        if (!$person || ($person['role'] ?? '') !== 'employee') {
            Session::flash('error', 'Hindi mahanap ang kawani.');
            $this->redirect('admin/employees');
        }

        // An Admin manages their own barangay's staff only; the
        // Superadmin is city-wide by definition.
        if (Auth::role() !== 'superadmin'
            && (int) ($person['barangay_id'] ?? 0) !== (int) Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kawaning ito.');
            $this->redirect('admin/employees');
        }

        if (!$users->addCategory($userId, $catId)) {
            Session::flash('error', 'Pumili po ng departamento.');
            $this->redirect('admin/employee/' . $userId);
        }

        $name = (string) Database::scalar("SELECT name FROM categories WHERE id = ?", [$catId]);
        AuditLogger::log('assigned', 'users', $userId, 'Desk granted: ' . $name);

        Session::flash('success', 'Naidagdag ang departamento.');
        $this->redirect('admin/employee/' . $userId);
    }

    /** Take a desk away. Cases already assigned to them by name are kept. */
    public function removeEmployeeDesk(): void
    {
        $this->requirePost();
        $this->requireRole('admin');

        $users  = $this->model('User');
        $userId = (int) ($_POST['user_id'] ?? 0);
        $catId  = (int) ($_POST['category_id'] ?? 0);
        $person = $users->find($userId);

        if (!$person || ($person['role'] ?? '') !== 'employee') {
            Session::flash('error', 'Hindi mahanap ang kawani.');
            $this->redirect('admin/employees');
        }

        // An Admin manages their own barangay's staff only; the
        // Superadmin is city-wide by definition.
        if (Auth::role() !== 'superadmin'
            && (int) ($person['barangay_id'] ?? 0) !== (int) Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kawaning ito.');
            $this->redirect('admin/employees');
        }

        $name = (string) Database::scalar("SELECT name FROM categories WHERE id = ?", [$catId]);
        $users->removeCategory($userId, $catId);
        AuditLogger::log('assigned', 'users', $userId, 'Desk removed: ' . $name);

        Session::flash('success', 'Naalis ang departamento.');
        $this->redirect('admin/employee/' . $userId);
    }

    public function employeeDetail($id = null): void
    {
        $users  = $this->model('User');
        $person = $users->staffProfile((int) $id);

        // Scoped to the barangay: staff look up colleagues, not the city.
        if (!$person || (int) $person['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Hindi mahanap ang kawaning ito.');
            $this->redirect('admin/employees');
        }

        $this->view('admin/employee_detail', [
            'title'     => trim($person['first_name'] . ' ' . $person['last_name']) . ' — BARCOM',
            'person'    => $person,
            'contacts'  => $users->contacts((int) $id),
            'desks'     => $users->desks((int) $id),
            // Desks this person does not hold yet, for the add control.
            'availableDesks' => $users->availableCategories($id),
            'canManage' => true,
        ]);
    }

    /**
     * Create a staff account.
     *
     * The password is generated rather than typed: nobody who fills this form
     * should ever know it. It is stored hashed and the plain text is handed
     * once to the mailer, which is the only place it exists.
     */
    public function saveEmployee(): void
    {
        $this->requirePost();

        $users = $this->model('User');
        $id    = (int) ($_POST['id'] ?? 0);

        // Editing an existing record takes the short path.
        if ($id) {
            $users->update($id, [
                'first_name'  => trim($_POST['first_name'] ?? ''),
                'last_name'   => trim($_POST['last_name'] ?? ''),
                'position'    => trim($_POST['position'] ?? '') ?: null,
                'is_archived' => !empty($_POST['is_archived']) ? 1 : 0,
            ]);
            AuditLogger::log('update', 'users', $id, 'Updated a staff record');
            Session::flash('success', 'Naitala na ang pagbabago.');
            $this->redirect('admin/employees');
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $users->emailExists($email)) {
            Session::flash('error', 'Hindi wasto o nagamit na ang email.');
            Session::flashInput($_POST);
            Session::flash('reopen_staff', '1');
            $this->redirect('admin/employees');
        }
        if (trim($_POST['first_name'] ?? '') === '' || trim($_POST['last_name'] ?? '') === '') {
            Session::flash('error', 'Kailangan ang pangalan ng kawani.');
            Session::flashInput($_POST);
            Session::flash('reopen_staff', '1');
            $this->redirect('admin/employees');
        }

        // Every number checked before anything is created. It used to be the
        // other way round: the account was made, then an invalid number was
        // quietly skipped — so the Admin was told the staff member had been
        // added, and the number they typed simply was not there.
        $numbers = [];
        foreach ((array) ($_POST['contacts'] ?? []) as $raw) {
            if (trim((string) $raw) === '') continue;
            $n = phMobile((string) $raw);
            if ($n === null) {
                Session::flash('error', phMobileError((string) $raw));
                Session::flashInput($_POST);
            Session::flash('reopen_staff', '1');
                $this->redirect('admin/employees');
            }
            $numbers[$n] = true;
        }

        $idPath = $this->storeEmployeeId();

        $newId = $users->create([
            'role'              => 'employee',
            'barangay_id'       => Auth::barangayId(),
            'email'             => $email,
            'password_hash'     => '',                 // set with the temporary password below
            'first_name'        => trim($_POST['first_name']),
            'middle_name'       => trim($_POST['middle_name'] ?? '') ?: null,
            'last_name'         => trim($_POST['last_name']),
            'sex'               => in_array($_POST['sex'] ?? '', ['Male','Female','Prefer not to say'], true)
                                   ? $_POST['sex'] : null,
            'birthdate'         => ($_POST['birthdate'] ?? '') ?: null,
            'civil_status'      => in_array($_POST['civil_status'] ?? '', ['Single','Married','Widowed','Separated'], true)
                                   ? $_POST['civil_status'] : null,
            'address'           => trim($_POST['address'] ?? '') ?: null,
            'employee_no'       => trim($_POST['employee_no'] ?? '') ?: null,
            'id_file_path'      => $idPath,
            'employment_date'   => ($_POST['employment_date'] ?? '') ?: null,
            'position'          => trim($_POST['position'] ?? '') ?: null,
            // Created by a person who saw the ID, so no email round-trip.
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);

        // Already validated above, and de-duplicated by being array keys. The
        // first one is the primary.
        $first = true;
        foreach (array_keys($numbers) as $n) {
            Database::run(
                "INSERT INTO user_contacts (user_id, contact_no, label, is_primary) VALUES (?, ?, ?, ?)",
                [$newId, $n, 'Mobile', $first ? 1 : 0]
            );
            $first = false;
        }

        foreach ((array) ($_POST['category_ids'] ?? []) as $catId) {
            Database::run(
                "INSERT IGNORE INTO employee_categories (user_id, category_id, granted_by) VALUES (?, ?, ?)",
                [$newId, (int) $catId, Auth::id()]
            );
        }

        Session::clearOld();
        AuditLogger::log('create', 'users', $newId, "Added the staff account {$email}");

        $temp = (new StaffInvite())->issue($newId, $email,
            trim($_POST['first_name']) . ' ' . trim($_POST['last_name']));

        Session::flash('success',
            'Naidagdag na si ' . trim($_POST['first_name']) . '. Ipinadala ang pansamantalang password sa '
            . $email . ', at may bisa ito hanggang '
            . date('M j, Y · g:i A', strtotime($temp['expires_at'])) . '.');
        $this->redirect('admin/employees');
    }

    /** The ID the Admin saw, kept with the staff record. */
    private function storeEmployeeId(): ?string
    {
        if (empty($_FILES['id_file']['name']) || $_FILES['id_file']['error'] !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmp  = $_FILES['id_file']['tmp_name'];
        $mime = mime_content_type($tmp);
        if (!in_array($mime, ['image/jpeg','image/png','image/webp','application/pdf'], true)) return null;
        if ($_FILES['id_file']['size'] > 8 * 1024 * 1024) return null;

        $dir = UPLOAD_PATH . '/staff-ids';
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $ext    = pathinfo($_FILES['id_file']['name'], PATHINFO_EXTENSION);
        $stored = bin2hex(random_bytes(8)) . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);

        return move_uploaded_file($tmp, $dir . '/' . $stored) ? 'staff-ids/' . $stored : null;
    }

    /** Which desks a staff member may open, including confidential ones. */
    public function saveDesks(): void
    {
        $this->requirePost();

        $userId = (int) ($_POST['user_id'] ?? 0);
        $staff  = (new User())->find($userId);
        if (!$staff || (int) $staff['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kawaning ito.');
            $this->redirect('admin/employees');
        }

        Database::run("DELETE FROM employee_categories WHERE user_id = ?", [$userId]);
        foreach ((array) ($_POST['category_ids'] ?? []) as $catId) {
            Database::run(
                "INSERT IGNORE INTO employee_categories (user_id, category_id, granted_by) VALUES (?, ?, ?)",
                [$userId, (int) $catId, Auth::id()]
            );
        }

        AuditLogger::log('update', 'employee_categories', $userId, 'Changed desk assignments');
        Session::flash('success', 'Na-update na ang mga desk.');
        $this->redirect('admin/employees');
    }

    // ── Dictionary, forms, comms ───────────────────────────────────────────

    /**
     * Categories — the dictionary, and the three kinds of request that change
     * it. One action for four tabs, because they are four views of one thing.
     */
    /**
     * The colour a category is drawn in on the heat map.
     *
     * Checked against a strict hex pattern rather than trusted: this value is
     * written straight into a style attribute and into the map's JavaScript,
     * and anything else there is an injection waiting to happen.
     */
    public function setCategoryColor(): void
    {
        $this->requirePost();
        $this->requireRole('admin');

        $id    = (int) ($_POST['category_id'] ?? 0);
        $color = trim((string) ($_POST['color'] ?? ''));

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            Session::flash('error', 'Hindi tamang kulay.');
            $this->redirect('admin/categories');
        }

        Database::run("UPDATE categories SET color = ? WHERE id = ?", [strtolower($color), $id]);

        Session::flash('success', 'Na-update ang kulay ng kategorya.');
        $this->redirect('admin/categories');
    }

    public function categories(): void
    {
        $categories = $this->model('Category');

        $tab = in_array($_GET['tab'] ?? '', ['dictionary','category','keyword','confidentiality'], true)
             ? $_GET['tab'] : 'dictionary';

        $valid = $tab === 'dictionary'
               ? ['active','archived']
               : ['pending','approved','rejected','archived'];
        $state = in_array($_GET['state'] ?? '', $valid, true)
               ? $_GET['state'] : $valid[0];

        $this->view('admin/categories', [
            'title'         => 'Categories — BARCOM',
            'tab'           => $tab,
            'state'         => $state,
            'dictionary'    => $tab === 'dictionary' ? $categories->dictionary($state) : [],
            // Words retired while their category is still live would otherwise
            // appear nowhere at all.
            'orphanKeywords'=> $tab === 'dictionary' && $state === 'archived'
                             ? $categories->archivedKeywordsOfLiveCategories() : [],
            'requests'      => $tab === 'dictionary' ? [] : $categories->requests($tab, $state),
            'allCategories' => $categories->active(),
            'canDecide'     => false,
            'canRequest'    => true,
        ]);
    }

    /** One category, with every word that routes to it. */
    /**
     * Ask for a category's confidentiality to change. City-wide, so it is a
     * request rather than a setting this Admin can apply.
     */
    public function requestConfidentiality(): void
    {
        $this->requirePost();

        $id = (new ConfidentialityRequest())->request(
            (int) ($_POST['category_id'] ?? 0),
            $_POST['reason'] ?? ''
        );

        if ($id === null) {
            Session::flash('error',
                'Kailangan ng dahilan, at isang bukas na hiling lamang kada kategorya.');
        } else {
            Session::flash('success', 'Naipasa na ang hiling sa Superadmin.');
        }
        $this->redirect('admin/categories');
    }

    public function commentConfidentiality(): void
    {
        $this->requirePost();

        $body = trim($_POST['body'] ?? '');
        if ($body === '') {
            Session::flash('error', 'Walang laman ang komento.');
            $this->redirect('admin/categories');
        }

        (new ConfidentialityRequest())->addComment((int) ($_POST['request_id'] ?? 0), $body);
        Session::flash('success', 'Naitala na ang inyong komento.');
        $this->redirect('admin/categories');
    }

    public function categoryDetail($id = null): void
    {
        $categories = $this->model('Category');
        $category   = $categories->find((int) $id);

        if (!$category || !$category['is_active']) {
            Session::flash('error', 'Hindi mahanap ang kategoryang ito.');
            $this->redirect('admin/categories');
        }

        $keywords = $categories->keywordsByTier((int) $id);

        $this->view('admin/category_detail', [
            'title'    => $category['name'] . ' — BARCOM',
            'category' => $category,
            'keywords' => $keywords,
            'total'    => array_sum(array_map('count', $keywords)),
        ]);
    }

    /** Admins propose; only the superadmin writes to the live dictionary. */
    public function suggestKeyword(): void
    {
        $this->requirePost();

        $keyword = mb_strtolower(trim($_POST['keyword'] ?? ''));
        $catId   = (int) ($_POST['category_id'] ?? 0);
        $tier    = $_POST['tier'] ?? 'MEDIUM';

        if ($keyword === '' || !$catId || !in_array($tier, ['LOW','MEDIUM','HIGH'], true)) {
            Session::flash('error', 'Punan po ang kategorya, tier at keyword.');
            $this->redirect('admin/categories');
        }

        Database::run(
            "INSERT INTO keyword_suggestions
                (category_id, tier, keyword, language, rationale, suggested_by, barangay_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$catId, $tier, $keyword, $_POST['language'] ?? 'tl',
             trim($_POST['rationale'] ?? '') ?: null, Auth::id(), Auth::barangayId()]
        );

        Session::flash('success', 'Naipasa na ang mungkahi sa Superadmin.');
        $this->redirect('admin/categories');
    }

    // ── Statutory forms ────────────────────────────────────────────────────
    // The spec gives the Admin the same case tools as an employee, so the IDL
    // and IIR handlers are reused rather than reimplemented.

    /** Live categorization for the incident log. */
    public function categorizePreview(): void
    {
        $this->requirePost();

        $narration = $_POST['narration'] ?? '';
        $r = Categorizer::categorize($narration);

        // The model's second opinion, only once there is enough text to be
        // worth paying for — this fires on every keystroke pause, and asking
        // after four characters would spend the quota on nothing.
        $ai = mb_strlen(trim($narration)) >= 40
            ? AiCategorizer::suggest($narration, $r)
            : ['status' => 'disabled', 'category_id' => null, 'category' => null,
               'confidence' => null, 'rationale' => null, 'agreed' => null];

        $this->json([
            'suggestion' => [
                'category'    => $r['category']    ?? null,
                'category_id' => $r['category_id'] ?? null,
                'dept'        => $r['dept']        ?? null,
                'severity'    => $r['severity']    ?? null,
                'case_type'   => CaseAssessment::guessClass((int) ($r['category_id'] ?? 0), (string) $narration),
            ],
            // Withheld when it agrees with the engine: a second panel saying
            // the same thing is something staff learn to click past.
            'ai' => ($ai['status'] === 'suggested' && $ai['agreed'] !== true) ? [
                'category'    => $ai['category'],
                'category_id' => $ai['category_id'],
                'confidence'  => $ai['confidence'],
                'reason'      => $ai['rationale'],
            ] : null,
        ]);
    }

    public function idlForm(): void
    {
        $this->view('admin/idl_form', [
            'title'      => 'Incident Log Form — BARCOM',
            'categories' => (new Category())->visibleTo(Auth::id()),
        ]);
    }

    public function storeIdl(): void
    {
        $this->requirePost();

        $narrative = trim($_POST['narrative'] ?? '');
        if ($narrative === '') {
            Session::flash('error', 'Kailangan ang salaysay ng insidente.');
            Session::flashInput($_POST);
            $this->redirect('admin/idl');
        }

        // Kept, not thrown away: the instance is what knows which case it
        // created, and the success dialog needs to link to it.
        // The reporting person's number is optional, but a number that is
        // given must be a real one. Checked before anything is written, so a
        // refusal does not leave a half-made incident behind.
        $rawContact = trim($_POST['contact_no'] ?? '');
        $contact    = null;
        if ($rawContact !== '') {
            $contact = phMobile($rawContact);
            if ($contact === null) {
                Session::flash('error', phMobileError($rawContact));
                Session::flashInput($_POST);
                $this->redirect('admin/idl');
            }
        }

        $forms = new FormRecord();
        $forms->storeIdl([
            'barangay_id'       => Auth::barangayId(),
            'channel'           => $_POST['channel'] ?? 'Walk-in',
            // Confirm keeps what the engine read; Re-categorize takes the
            // desk officer's choice. Either way it is an explicit decision.
            'category_id'       => ($_POST['category_choice'] ?? 'confirm') === 'recategorize'
                                   ? ((int) ($_POST['category_id'] ?? 0) ?: null)
                                   : ((int) ($_POST['auto_category_id'] ?? 0) ?: null),
            'incident_date'     => $_POST['incident_date'] ?? date('Y-m-d'),
            'incident_time'     => $_POST['incident_time'] ?? date('H:i'),
            'reporting_person'  => trim($_POST['reporting_person'] ?? '') ?: null,
            'contact_no'        => $contact,
            'incident_location' => trim($_POST['incident_location'] ?? '') ?: null,
            'involved_person'   => trim($_POST['involved_person'] ?? '') ?: null,
            'narrative'         => $narrative,
            'immediate_action'  => trim($_POST['immediate_action'] ?? '') ?: null,
            'responders'        => trim($_POST['responders'] ?? '') ?: null,
            // Validated against the allowed list inside FormRecord; anything
            // unrecognised falls back to the earliest stage rather than
            // being written through.
            'starting_status'   => trim($_POST['starting_status'] ?? ''),
        ]);

        Session::clearOld();

        // The same result dialog every other action ends with, so the officer
        // can open the incident they just logged instead of hunting for it on
        // the board. It lands on whichever entry list the chosen starting
        // stage put it in.
        $newId = $forms->lastComplaintId();
        if ($newId) {
            $_SESSION['update_result'] = [
                'message'  => 'Naitala na ang incident.',
                'headline' => 'You had successfully submitted the incident.',
                'back_url' => url('admin/cases') . '?tab=incidents',
                'view_url' => url('admin/case/' . $newId),
            ];
            $this->redirect('admin/case/' . $newId);
        }

        Session::flash('success', 'Naitala na ang incident.');
        $this->redirect('admin/cases?tab=incidents');
    }

    public function iirForm($complaintId = null): void
    {
        $complaint = $complaintId ? $this->model('Complaint')->detail((int) $complaintId) : null;

        $this->view('admin/iir_form', [
            'title'     => 'Investigation & Inquiry Report — BARCOM',
            'complaint' => $complaint,
            // Cases still being worked on. The old filter asked for
            // status 'Ongoing', which no case has held since the move to
            // stages, so this list had been silently empty.
            'openCases' => $this->model('Complaint')->forBarangay(
                Auth::barangayId(),
                ['search' => '', 'scope' => 'All cases', 'category' => 0, 'sort' => 'Newest']
            ),
            // The "Leave a note?" prompt is only meaningful when someone is
            // waiting to hear back — an incident logged by staff has no
            // complainant to notify.
            'isComplaint' => $complaint !== null
                             && ($complaint['case_type'] ?? 'complaint') === 'complaint'
                             && !empty($complaint['complainant_id']),
        ]);
    }

    public function storeIir(): void
    {
        $this->requirePost();

        $complaintId = (int) ($_POST['complaint_id'] ?? 0);
        if (!$complaintId || !$this->model('Complaint')->detail($complaintId)) {
            Session::flash('error', 'Piliin po ang kasong nauukol.');
            $this->redirect('admin/iir');
        }

        (new FormRecord())->storeIir([
            'complaint_id'     => $complaintId,
            'proceeding_type'  => $_POST['proceeding_type'] ?? 'Investigation',
            'date_conducted'   => $_POST['date_conducted'] ?? date('Y-m-d'),
            'place_conducted'  => trim($_POST['place_conducted'] ?? '') ?: null,
            // Arrays now, one input per person; the model flattens them.
            'complainant_side' => $_POST['complainant_side'] ?? null,
            'respondent_side'  => $_POST['respondent_side'] ?? null,
            'witnesses'        => $_POST['witnesses'] ?? null,
            'statements'       => trim($_POST['statements'] ?? '') ?: null,
            'findings'         => trim($_POST['findings'] ?? '') ?: null,
            'recommendation'   => trim($_POST['recommendation'] ?? '') ?: null,
            'prepared_by'      => trim($_POST['prepared_by'] ?? '') ?: Auth::fullName(),
            // Empty when the staff member answered No to "Leave a note?".
            'client_note'      => trim($_POST['client_note'] ?? ''),
            'attested_by'      => trim($_POST['attested_by'] ?? '') ?: null,
        ]);

        Session::flash('success', 'Naisumite na ang IIR.');
        $this->redirect('admin/case/' . $complaintId);
    }


    // ── Category requests ──────────────────────────────────────────────────
    // An Admin proposes a whole new category. Other barangays' Admins comment,
    // and only the Superadmin approves — the specification's rollout flow.

    public function proposeCategory(): void
    {
        $this->requirePost();

        $name = trim($_POST['name'] ?? '');
        $dept = trim($_POST['department'] ?? '');
        $why  = trim($_POST['reason'] ?? '');

        if ($name === '' || $dept === '' || $why === '') {
            Session::flash('error', 'Punan po ang pangalan, departamento at dahilan.');
            Session::flashInput($_POST);
            $this->redirect('admin/categories');
        }

        (new CategoryRequest())->propose(
            ['name' => $name, 'department' => $dept, 'reason' => $why],
            [
                'HIGH'   => $_POST['kw_high']   ?? '',
                'MEDIUM' => $_POST['kw_medium'] ?? '',
                'LOW'    => $_POST['kw_low']    ?? '',
            ]
        );

        Session::clearOld();
        Session::flash('success', 'Naipasa na ang mungkahing kategorya para sa pagsusuri.');
        $this->redirect('admin/categories');
    }

    public function commentOnCategory(): void
    {
        $this->requirePost();

        $id   = (int) ($_POST['request_id'] ?? 0);
        $body = trim($_POST['body'] ?? '');

        if (!$id || $body === '') {
            Session::flash('error', 'Walang nailagay na komento.');
            $this->redirect('admin/categories');
        }

        (new CategoryRequest())->addComment($id, $body);
        Session::flash('success', 'Naidagdag na ang inyong komento.');
        $this->redirect('admin/categories');
    }

    /**
     * Comment on a form under review. Admins only: their barangay is the one
     * that has to live with whatever gets approved.
     */
    public function commentForm(): void
    {
        $this->requirePost();

        $body = trim($_POST['body'] ?? '');
        $type = in_array($_GET['type'] ?? '', FormProposal::TYPES, true) ? $_GET['type'] : 'Intake';

        if ($body === '') {
            Session::flash('error', 'Walang laman ang komento.');
            $this->redirect('admin/forms');
        }

        (new FormProposal())->addComment((int) ($_POST['proposal_id'] ?? 0), $body);
        Session::flash('success', 'Naitala na ang inyong komento.');
        $this->redirect('admin/forms?type=' . rawurlencode($type));
    }

    /** Forms — the gallery of what is in use, and the requests that change it. */
    public function forms(): void
    {
        $proposals = new FormProposal();

        $tab  = ($_GET['tab'] ?? 'gallery') === 'requests' ? 'requests' : 'gallery';
        $type = in_array($_GET['type'] ?? '', FormProposal::TYPES, true) ? $_GET['type'] : 'Intake';
        $sort = ($_GET['sort'] ?? 'Newest') === 'Oldest' ? 'Oldest' : 'Newest';

        $valid = $tab === 'gallery'
               ? ['active','archived']
               : ['pending','approved','rejected','archived'];
        $state = in_array($_GET['state'] ?? '', $valid, true) ? $_GET['state'] : $valid[0];

        $rows = [];
        if ($tab === 'requests') {
            $rows = $proposals->feed($type, $sort, $state);
            foreach ($rows as &$r) {
                $r['comments'] = $proposals->comments((int) $r['id']);
            }
            unset($r);
        }

        $this->view('admin/forms', [
            'title'      => 'Forms — BARCOM',
            'tab'        => $tab,
            'formType'   => $type,
            'state'      => $state,
            'sort'       => $sort,
            // The subtab counts follow whichever tab is open, so a number never
            // describes a list the reader is not looking at.
            'typeCounts' => $tab === 'gallery'
                          ? $proposals->libraryCountsByType($state)
                          : $proposals->countsByType(),
            'proposals'  => $rows,
            'approved'   => $tab === 'gallery' ? $proposals->approved($type, $sort, $state) : [],
            'canPropose' => true,
            'canComment' => true,
            'canDecide'  => false,
        ]);
    }

    /**
     * Send an approved form as a download.
     *
     * Served through here rather than linked directly so the file keeps its
     * readable title: a form saved as a random hex string is one nobody can
     * find again on their own machine.
     */
    public function downloadForm($id = null): void
    {
        $form = (new FormProposal())->library((int) $id);

        // A withdrawn form is readable in the gallery but not handed out:
        // downloading one would put a superseded form back into use.
        if (!$form || empty($form['file_path']) || !empty($form['is_archived'])) {
            Session::flash('error', 'Hindi mahanap ang file na ito.');
            $this->redirect('admin/forms');
        }

        $path = UPLOAD_PATH . '/' . $form['file_path'];
        if (!is_file($path)) {
            Session::flash('error', 'Nawawala ang file sa server.');
            $this->redirect('admin/forms');
        }

        $name = preg_replace('/[^\w \.\-]/u', '', $form['title']) ?: 'form.pdf';
        if (!preg_match('/\.pdf$/i', $name)) $name .= '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($path);
        exit;
    }

    /** Put a revised form forward for the Superadmin to approve. */
    public function proposeForm(): void
    {
        $this->requirePost();

        $title = trim($_POST['title'] ?? '');
        $type  = in_array($_POST['form_type'] ?? '', FormProposal::TYPES, true)
               ? $_POST['form_type'] : 'Intake';

        // The note is what the other barangays read before commenting, so a
        // proposal without one gives them nothing to respond to.
        if (trim($_POST['description'] ?? '') === '') {
            Session::flash('error', 'Isulat po kung ano ang binago at bakit.');
            Session::flashInput($_POST);
            $this->redirect('admin/forms?type=' . rawurlencode($type));
        }

        // The draft is optional: a proposal can be a description of a change
        // before anyone has drawn it up.
        $path = null;
        if (!empty($_FILES['draft']['name']) && $_FILES['draft']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['draft']['tmp_name'];
            if (mime_content_type($tmp) === 'application/pdf'
                && $_FILES['draft']['size'] <= 8 * 1024 * 1024) {
                $dir = UPLOAD_PATH . '/forms';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $stored = bin2hex(random_bytes(8)) . '.pdf';
                if (move_uploaded_file($tmp, $dir . '/' . $stored)) {
                    $path = 'forms/' . $stored;
                }
            }
        }

        // Falling back to the file name: it is what people recognise the
        // form by, and retyping it invites a mismatch.
        if ($title === '' && !empty($_FILES['draft']['name'])) {
            $title = basename($_FILES['draft']['name']);
        }
        if ($title === '') {
            Session::flash('error', 'Kailangan ng pamagat o ng file.');
            Session::flashInput($_POST);
            $this->redirect('admin/forms?type=' . rawurlencode($type));
        }

        (new FormProposal())->propose([
            'title'       => $title,
            'form_type'   => $type,
            'description' => $_POST['description'] ?? '',
            'file_path'   => $path,
        ]);

        Session::flash('success', 'Naipasa na ang panukala sa Superadmin.');
        $this->redirect('admin/forms?type=' . rawurlencode($type));
    }

    /**
     * Alerts — notifications, plus the two queues waiting on the Admin.
     * Both are things needing attention, which is what an alert is.
     */
    public function alerts(): void
    {
        $complaints = $this->model('Complaint');
        $brgy       = Auth::barangayId();

        // Newest first in every list: the most recent thing to happen is the
        // one the Admin has not seen yet.
        // Stage, not legacy status: 'Raised' no longer identifies the
        // cases waiting on an administrator.
        $decisions = $complaints->byPhase($brgy, ['phase' => 'Intervention', 'sort' => 'Newest']);
        usort($decisions, fn($a, $b) =>
            strtotime($b['raised_at'] ?: $b['updated_at']) <=> strtotime($a['raised_at'] ?: $a['updated_at']));

        $this->view('admin/alerts', [
            'title'         => 'Alerts — BARCOM',
            'notifications' => (new Notification())->forUser(Auth::id()),
            'decisions'     => $decisions,
            'escalations'   => $complaints->byPhase($brgy, ['phase' => 'Approving', 'sort' => 'Newest']),
            'unread'        => (new Notification())->unreadCount(Auth::id()),
        ]);
    }

    public function markAllRead(): void
    {
        $this->requirePost();
        (new Notification())->markAllRead(Auth::id());
        $this->redirect('admin/alerts');
    }

    public function bulletin(): void
    {
        $this->view('admin/bulletin', [
            'title'        => 'Bulletin — BARCOM',
            'posts'        => (new Bulletin())->feed(Auth::barangayId(), !empty($_GET['archived'])),
            'showArchived' => !empty($_GET['archived']),
        ]);
    }

    public function publishPost(): void
    {
        $this->requirePost();

        $title = trim($_POST['title'] ?? '');
        $body  = trim($_POST['body'] ?? '');
        if ($title === '' || $body === '') {
            Session::flash('error', 'Kailangan ang pamagat at nilalaman.');
            $this->redirect('admin/bulletin');
        }

        (new Bulletin())->publish([
            'barangay_id' => Auth::barangayId(),
            'post_type'   => $_POST['post_type'] ?? 'Announcement',
            'title'       => $title,
            'body'        => $body,
            'is_pinned'   => !empty($_POST['is_pinned']),
        ]);

        Session::flash('success', 'Nailathala na ang post.');
        $this->redirect('admin/bulletin');
    }

    // ── Audit ──────────────────────────────────────────────────────────────

    public function auditLogs(): void
    {
        // Scoped to this barangay: an Admin audits their own staff, not the city.
        $this->view('admin/audit_logs', [
            'title'   => 'Audit Logs — BARCOM',
            'logs'    => (new AuditLog())->search([
                'barangay_id' => Auth::barangayId(),
                'action'      => $_GET['action'] ?? null,
                'date_from'   => $_GET['from'] ?? null,
                'date_to'     => $_GET['to'] ?? null,
                'search'      => trim($_GET['q'] ?? ''),
            ]),
            'filters' => $_GET,
        ]);
    }






    /**
     * One Investigation & Inquiry Report, opened from the timeline.
     *
     * Access is decided by the case, not the report: if this member of staff
     * may open the complaint — confidentiality and privacy included — they
     * may read its reports.
     */
    public function viewIir($id = null): void
    {
        $iir = (new FormRecord())->findIir((int) $id);
        if (!$iir) {
            Session::flash('error', 'Hindi mahanap ang ulat na ito.');
            $this->redirect('admin/cases');
        }

        $case = $this->model('Complaint')->detail((int) $iir['complaint_id']);
        if (!$case || (int) $case['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa ulat na ito.');
            $this->redirect('admin/cases');
        }

        if ($case['is_confidential']) {
            AuditLogger::viewedConfidential((int) $case['id'], $case['tracking_no']);
        }

        $this->view('admin/iir_detail', [
            'title'   => 'IIR — ' . $iir['tracking_no'],
            'iir'     => $iir,
            'backUrl' => url('admin/case/' . $iir['complaint_id']),
        ]);
    }


    // ── Complainant and respondent profiles ────────────────────────────────

    /**
     * One person named on cases. These people hold no account, so this page
     * is the only record the barangay has of them.
     */
    public function personDetail($id = null): void
    {
        $people = new CasePerson();
        $person = $people->profile((int) $id);

        if (!$person) {
            Session::flash('error', 'Hindi mahanap ang talaang ito.');
            $this->redirect('admin/citizens');
        }

        $tab = in_array($_GET['tab'] ?? '', ['complainants','respondents'], true)
             ? $_GET['tab'] : 'complainants';

        $this->view('admin/person_detail', [
            'title'     => $person['full_name'] . ' — BARCOM',
            'person'    => $person,
            'roles'     => $people->rolesOf((int) $id),
            // Scoped, so staff see only the cases they could open anyway.
            'cases'     => $people->cases((int) $id, Auth::barangayId()),
            'barangays' => (new Barangay())->active(),
            'backTab'   => $tab,
        ]);
    }

    public function savePerson(): void
    {
        $this->requirePost();

        $id  = (int) ($_POST['person_id'] ?? 0);
        $tab = in_array($_POST['tab'] ?? '', ['complainants','respondents'], true)
             ? $_POST['tab'] : 'complainants';

        $people = new CasePerson();
        if (!$people->saveProfile($id, $_POST)) {
            // The model says which field was wrong. The old fixed message
            // blamed the name for every refusal, including a bad number.
            Session::flash('error', $people->lastError() ?? 'Hindi na-save ang talaan.');
            $this->redirect('admin/citizens/person/' . $id . '?tab=' . $tab);
        }

        Session::flash('success', 'Na-update na ang talaan.');
        $this->redirect('admin/citizens/person/' . $id . '?tab=' . $tab);
    }

    public function archivePerson(): void
    {
        $this->requirePost();

        $id       = (int) ($_POST['person_id'] ?? 0);
        $archived = !empty($_POST['archived']);
        $tab      = in_array($_POST['tab'] ?? '', ['complainants','respondents'], true)
                  ? $_POST['tab'] : 'complainants';

        if (!(new CasePerson())->setArchived($id, $archived)) {
            Session::flash('error', 'Hindi mahanap ang talaang ito.');
            $this->redirect('admin/citizens');
        }

        Session::flash('success', $archived ? 'Na-archive na ang talaan.' : 'Naibalik na ang talaan.');
        $this->redirect('admin/citizens/person/' . $id . '?tab=' . $tab);
    }


    // ── Reports ────────────────────────────────────────────────────────────

        public function reports(): void
    {
        $reports = new Report();

        // One report in sections, not four reports behind a "kind" dropdown.
        // The constant it used to read no longer exists, because the sections
        // are now parts of a single document rather than alternatives to
        // each other.
        $period = in_array($_GET['period'] ?? '', Report::PERIODS, true)
                ? $_GET['period'] : 'Monthly';

        $opts = [
            'period'      => $period,
            'start'       => trim($_GET['start'] ?? ''),
            'end'         => trim($_GET['end'] ?? ''),
            'agency'      => trim($_GET['agency'] ?? ''),
            'category'    => (int) ($_GET['category'] ?? 0) ?: '',
            'phase'       => trim($_GET['phase'] ?? ''),
            'outcome'     => trim($_GET['outcome'] ?? ''),
            'record_type' => in_array($_GET['record_type'] ?? '', ['complaint','incident'], true)
                           ? $_GET['record_type'] : 'both',
        ];

        // The Admin reports on their own barangay; the Superadmin may ask
        // for one barangay or for the whole city.
        $scopeId    = Auth::barangayId();
        $scopeLabel = Auth::barangayName();

        $report = $reports->build($period, $scopeId, $opts);

        // Recorded so the report can be found and reproduced later. The
        // filters are stored, never the figures — see Report::record().
        $reports->record($report['range'], $scopeId, $opts, 'screen');

        $this->view('admin/reports', [
            'title'      => 'Reports — BARCOM',
            'period'     => $period,
            'opts'       => $opts,
            'report'     => $report,
            'sections'   => Report::SECTIONS,
            'periods'    => Report::PERIODS,
            'history'    => $reports->history($scopeId),
            'agencies'   => $reports->agencies($scopeId),
            'categories' => (new Category())->active(),
            'scopeId'    => $scopeId,
            'scopeLabel' => $scopeLabel,
        ]);
    }


    /**
     * One scheduled hearing. Access follows the case: if this reader may open
     * the complaint, they may read its appointments.
     */
    public function appointmentDetail($id = null): void
    {
        $appt = (new Appointment())->detail((int) $id);

        if (!$appt) {
            Session::flash('error', 'Hindi mahanap ang appointment na ito.');
            $this->redirect('admin/cases');
        }

        if (!$this->model('Complaint')->detail((int) $appt['complaint_id'])) {
            Session::flash('error', 'Wala kayong access sa appointment na ito.');
            $this->redirect('admin/cases');
        }

        $this->view('admin/appointment_detail', [
            'title'   => 'Appointment — ' . $appt['tracking_no'],
            'appt'    => $appt,
            'backUrl' => url('admin/case/' . $appt['complaint_id']),
        ]);
    }


    /** File a request against the dictionary. */
    public function requestCategoryChange(): void
    {
        $this->requirePost();

        $kind = $_POST['kind'] ?? '';
        $back = 'admin/categories?tab=' . rawurlencode($kind ?: 'category');

        if (!CategoryRequests::isKind($kind)) {
            Session::flash('error', 'Hindi kilalang uri ng hiling.');
            $this->redirect('admin/categories');
        }

        if ((new CategoryRequests())->file($kind, $_POST) === null) {
            Session::flash('error', 'Kulang o hindi wasto ang hiling — tiyaking may dahilan '
                                  . 'at hindi pa umiiral ang hinihiling.');
            Session::flashInput($_POST);
        } else {
            Session::flash('success', 'Naipasa na ang hiling sa Superadmin.');
        }
        $this->redirect($back);
    }

    /** Comment on a fellow Admin's request. */
    public function commentCategoryRequest(): void
    {
        $this->requirePost();

        $kind = $_POST['kind'] ?? '';
        if (!CategoryRequests::isKind($kind)) {
            Session::flash('error', 'Hindi kilalang uri ng hiling.');
            $this->redirect('admin/categories');
        }

        if (!(new CategoryRequests())->comment($kind, (int) ($_POST['request_id'] ?? 0),
                                               $_POST['body'] ?? '')) {
            Session::flash('error', 'Hindi naitala ang komento.');
        } else {
            Session::flash('success', 'Naitala na ang inyong komento.');
        }
        $this->redirect('admin/categories?tab=' . rawurlencode($kind));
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
        $this->requireRole('admin');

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

        $scopeId = Auth::barangayId();

        // Built once: this runs every analytics query, and it was being
        // called a second time just to feed the map.
        $analyticsData = Analytics::build($period, $scopeId, $opts);

        $this->view('admin/analytics', [
            'title'      => 'Analytics — BARCOM',
            'tier'       => 'admin',
            'period'     => $period,
            'opts'       => $opts,
            'scopeId'    => $scopeId,
            'barangays'  => (new Barangay())->active(),
            'categories' => (new Category())->active(),
            'analytics'  => $analyticsData,
            // Barangay figures with coordinates, for the map.
            'mapPoints'  => Analytics::mapPoints($analyticsData['geographic'] ?? [],
                Analytics::range($period, $opts['start'] ?? null, $opts['end'] ?? null)),
        ]);
    }


    /**
     * The cases on one board card — "Entries by Phase".
     *
     * Which extra filters appear depends on the phase, because the questions
     * differ: Under Review is filtered by what it is waiting for, Proceedings
     * by appointment state and kind of proceeding, Archive by why it ended.
     */
    public function entriesByPhase($phase = null): void
    {
        $tab  = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type = $tab === 'incidents' ? 'incident' : 'complaint';

        // The stage arrives as a slug, because the router strips spaces out
        // of the path and "Under Review" would otherwise never survive it.
        $phase = Phase::fromSlug(urldecode((string) $phase), $type);

        // fromSlug() has already checked the name against the stages this
        // tab actually has, so a null here means the URL named nothing real.
        if ($phase === null) {
            $this->redirect('admin/cases?tab=' . $tab);
        }

        $rawCategory = $_GET['category'] ?? '';
        $filters = [
            'phase'      => $phase,
            'sub_status' => trim($_GET['status'] ?? ''),
            'search'     => trim($_GET['q'] ?? ''),
            'sort'       => ($_GET['sort'] ?? 'Newest') === 'Oldest' ? 'Oldest' : 'Newest',
            'category'   => $rawCategory === 'none' ? 'none' : (int) $rawCategory,
            'proceeding' => trim($_GET['proceeding'] ?? ''),
            // The stage-specific filters. Read straight from the query
            // string; the model ignores any that do not apply to the stage,
            // and the view only ever offers the ones that do.
            'verdict'    => trim($_GET['verdict'] ?? ''),
            'origin'     => trim($_GET['origin'] ?? ''),
            'response'   => trim($_GET['response'] ?? ''),
            'case_type'  => $type,
        ];
        $scopes = Phase::scopes($type);
        $filters['scope'] = in_array($_GET['scope'] ?? '', $scopes, true)
                          ? $_GET['scope'] : 'All cases';

        $this->view('admin/entries_by_phase', [
            'title'       => $phase . ' — BARCOM',
            'phase'       => $phase,
            'tab'         => $tab,
            'caseType'    => $type,
            'complaints'  => $this->model('Complaint')->byPhase(Auth::barangayId(), $filters),
            'filters'     => $filters,
            'search'      => $filters['search'],
            'sort'        => $filters['sort'],
            'categories'  => $this->model('Category')->active(),
            // Which extra dropdowns this stage gets, and their options.
            // Declared in config/phases.php so the view stays generic.
            'stageFilters' => Phase::stageFilters($phase),
            'scopes'      => $scopes,
        ]);
    }

    // ── Settings ───────────────────────────────────────────────────────────

    public function settings(): void
    {
        $this->view('admin/settings', [
            'contacts'     => $this->model('User')->contacts(Auth::id()),
            'smsAvailable' => $this->smsAvailable(),
            'title' => 'Settings — BARCOM',
            'user'  => Auth::user(),
            // The screen lists the categories this account may open; without
            // them the shared view read an undefined variable.
            'desks' => (new User())->desks(Auth::id()),
        ]);
    }

    public function saveProfile(): void
    {
        $this->requirePost();
        (new User())->update(Auth::id(), [
            'first_name' => trim($_POST['first_name'] ?? ''),
            'last_name'  => trim($_POST['last_name'] ?? ''),
            'position'   => trim($_POST['position'] ?? '') ?: null,
            'dark_mode'  => !empty($_POST['dark_mode']) ? 1 : 0,
        ]);
        Session::flash('success', 'Na-update na ang profile.');
        $this->redirect('admin/settings');
    }

    public function changePassword(): void
    {
        $this->requirePost();

        $users = $this->model('User');
        if (!$users->verifyPassword(Auth::id(), $_POST['old_password'] ?? '')) {
            Session::flash('error', 'Mali ang kasalukuyang password.');
            $this->redirect('admin/settings');
        }
        $new = $_POST['new_password'] ?? '';
        // Separated: telling someone their password is too short when they
        // actually mistyped the confirmation sends them fixing the wrong thing.
        if (($problem = Auth::passwordProblem($new)) !== null) {
            Session::flash('error', $problem);
            $this->redirect('admin/settings');
        }
        if ($new !== ($_POST['confirm_password'] ?? '')) {
            Session::flash('error', 'Hindi magkatugma ang dalawang password.');
            $this->redirect('admin/settings');
        }

        $users->updatePassword(Auth::id(), $new);
        AuditLogger::log('change_password', 'users', Auth::id(), 'Changed own password');
        Session::flash('success', 'Napalitan na ang password.');
        $this->redirect('admin/settings');
    }
}
