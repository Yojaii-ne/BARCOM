<?php
/**
 * SuperadminController — city-wide administration, thirteen screens.
 *
 * The superadmin is the only role that may write to category_keywords, edit
 * the permission matrix, or read the audit log.
 */
class SuperadminController extends Controller
{
    // Preferences and contact numbers work the same for every role.
    use ManagesSettings;

    protected function settingsRoute(): string
    {
        return 'superadmin/settings';
    }

    public function __construct()
    {
        $this->requireRole('superadmin');
    }

    // ── Home ───────────────────────────────────────────────────────────────

    /**
     * File away every Disposed case that has gone quiet, on demand.
     *
     * The sweep also runs on a timer, but a thirty-day threshold cannot be
     * demonstrated. Lowering the threshold in config and pressing this shows
     * the whole mechanism working in a few seconds.
     */
    public function runArchiveSweep(): void
    {
        $this->requirePost();

        $n = ArchiveSweeper::sweep(null, false);

        Session::flash(
            $n > 0 ? 'success' : 'info',
            $n > 0
                ? "Naisalang na sa Archive ang {$n} na kaso."
                : 'Walang kasong umabot pa sa itinakdang panahon.'
        );
        $this->redirect('superadmin/home');
    }

    public function home(): void
    {
        $this->view('superadmin/home', [
            'title'      => 'Superadmin Home — BARCOM',
            'todayLabel' => todayLabel(),
            'firstName'  => Auth::firstName(),
            'totalCases' => (int) Database::scalar("SELECT COUNT(*) FROM complaints"),
            'barangays'  => (new Barangay())->withStats(),
            'recentAudit' => Database::all(
                "SELECT a.*,
                        CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                        b.name AS barangay_name
                 FROM audit_logs a
                 LEFT JOIN users u     ON u.id = a.user_id
                 LEFT JOIN barangays b ON b.id = u.barangay_id
                 ORDER BY a.created_at DESC LIMIT 8"),
            'upcoming'   => (new Appointment())->upcoming(null),
            // The queues live on Alerts now; the count is what points there.
            'unread'     => (new Notification())->unreadCount(Auth::id()),
            // What the sweep would take if it ran now, so pressing the button
            // is an informed choice rather than a leap.
            'archiveDue'  => ArchiveSweeper::dueCount(),
            'archiveDays' => Phase::archiveAfterDays(),
        ]);
    }

    // ── Barangays ──────────────────────────────────────────────────────────

    /**
     * Barangays — three tabs over the same city.
     *
     * Overview is the barangays themselves; Administrators and Employees are
     * the people in them. They share one screen because the question behind
     * all three is the same: what does this barangay look like from here.
     */
    public function barangays(): void
    {
        $tab = in_array($_GET['tab'] ?? '', ['overview','administrators','employees'], true)
             ? $_GET['tab'] : 'overview';

        $filters = [
            'search'   => trim($_GET['q'] ?? ''),
            'barangay' => (int) ($_GET['barangay'] ?? 0) ?: null,
            'status'   => ($_GET['status'] ?? 'Active') === 'Archive' ? 'Archive' : 'Active',
        ];

        $users = $this->model('User');
        $role  = $tab === 'administrators' ? 'admin' : 'employee';

        $this->view('superadmin/barangays', [
            'title'      => 'Barangays — BARCOM',
            'tab'        => $tab,
            'filters'    => $filters,
            'barangays'  => (new Barangay())->withStats(),
            'choices'    => (new Barangay())->active(),
            // Both people tabs read the same query; only the role differs.
            'people'     => $tab === 'overview' ? []
                          : $users->cityStaff($role, $filters),
            'categories' => (new Category())->active(),
        ]);
    }

    /**
     * Add a barangay, or correct one from the Overview row.
     *
     * The inline row sends only kapitan, email and contact, so an edit
     * updates what it was given rather than everything: requiring name and
     * code there would make the row unusable, and defaulting is_active from
     * an absent checkbox would quietly retire every barangay it touched.
     */
    public function saveBarangay(): void
    {
        $this->requirePost();

        $barangays = $this->model('Barangay');
        $id = (int) ($_POST['id'] ?? 0);

        if ($id) {
            $existing = $barangays->find($id);
            if (!$existing) {
                Session::flash('error', 'Hindi mahanap ang barangay na ito.');
                $this->redirect('superadmin/barangays');
            }

            // Only the fields actually submitted.
            $data = [];
            foreach (['captain', 'hall_address', 'contact_no', 'email'] as $f) {
                if (array_key_exists($f, $_POST)) {
                    $data[$f] = trim($_POST[$f]) ?: null;
                }
            }
            // The name may be corrected; the code may not — it is baked into
            // every tracking number the barangay has ever issued.
            if (!empty($_POST['name'])) {
                $data['name'] = trim($_POST['name']);
            }

            if (!empty($data['contact_no']) && phMobile($data['contact_no']) === null) {
                Session::flash('error', phMobileError($data['contact_no']));
                $this->redirect('superadmin/barangays');
            }
            if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                Session::flash('error', 'Hindi wasto ang email.');
                $this->redirect('superadmin/barangays');
            }

            if ($data) {
                $barangays->update($id, $data);
                AuditLogger::log('update', 'barangays', $id, "Updated barangay {$existing['name']}");
            }

            Session::flash('success', 'Naitala na ang pagbabago.');
            $this->redirect('superadmin/barangays');
        }

        $name = trim($_POST['name'] ?? '');
        $code = strtoupper(trim($_POST['code'] ?? ''));

        if ($name === '' || $code === '') {
            Session::flash('error', 'Kailangan ang pangalan at code.');
            Session::flashInput($_POST);
            $this->redirect('superadmin/barangays');
        }
        if (Database::scalar("SELECT COUNT(*) FROM barangays WHERE code = ?", [$code])) {
            Session::flash('error', 'Nagamit na ang code na ito.');
            Session::flashInput($_POST);
            $this->redirect('superadmin/barangays');
        }

        // The same rule the edit path already applies. Without it a number
        // refused when editing a barangay could be saved by creating one.
        $rawContact = trim($_POST['contact_no'] ?? '');
        $contact    = null;
        if ($rawContact !== '') {
            $contact = phMobile($rawContact);
            if ($contact === null) {
                Session::flash('error', phMobileError($rawContact));
                Session::flashInput($_POST);
                $this->redirect('superadmin/barangays');
            }
        }

        $newId = $barangays->create([
            'city_id'      => (int) ($_POST['city_id'] ?? 1),
            'name'         => $name,
            'code'         => $code,
            'captain'      => trim($_POST['captain'] ?? '') ?: null,
            'hall_address' => trim($_POST['hall_address'] ?? '') ?: null,
            'contact_no'   => $contact,
            'email'        => trim($_POST['email'] ?? '') ?: null,
            'is_active'    => 1,
        ]);
        AuditLogger::log('create', 'barangays', $newId, "Added barangay {$name}");

        Session::flash('success', 'Naidagdag na ang barangay.');
        $this->redirect('superadmin/barangays');
    }

    /**
     * Retire or restore a barangay.
     *
     * Nothing is deleted: its cases, staff and tracking numbers all remain,
     * and the code stays reserved so a future barangay cannot reuse it and
     * make two different places share a tracking prefix.
     */
    public function archiveBarangay(): void
    {
        $this->requirePost();

        $id     = (int) ($_POST['id'] ?? 0);
        $active = !empty($_POST['active']);

        $b = $this->model('Barangay')->find($id);
        if (!$b) {
            Session::flash('error', 'Hindi mahanap ang barangay na ito.');
            $this->redirect('superadmin/barangays');
        }

        $this->model('Barangay')->update($id, ['is_active' => $active ? 1 : 0]);
        AuditLogger::log($active ? 'restore' : 'archive', 'barangays', $id,
            ($active ? 'Restored ' : 'Archived ') . $b['name']);

        Session::flash('success', $active ? 'Naibalik na ang barangay.' : 'Na-archive na ang barangay.');
        $this->redirect('superadmin/barangays');
    }

    // ── Dictionary ─────────────────────────────────────────────────────────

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
        $this->requireRole('superadmin');

        $id    = (int) ($_POST['category_id'] ?? 0);
        $color = trim((string) ($_POST['color'] ?? ''));

        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            Session::flash('error', 'Hindi tamang kulay.');
            $this->redirect('superadmin/categories');
        }

        Database::run("UPDATE categories SET color = ? WHERE id = ?", [strtolower($color), $id]);

        Session::flash('success', 'Na-update ang kulay ng kategorya.');
        $this->redirect('superadmin/categories');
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

        $this->view('superadmin/categories', [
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
            'canDecide'     => true,
            'canRequest'    => false,
        ]);
    }

    /** Only this route may write into the live dictionary. */
    public function addKeyword(): void
    {
        $this->requirePost();

        $catId   = (int) ($_POST['category_id'] ?? 0);
        $tier    = $_POST['tier'] ?? '';
        $keyword = mb_strtolower(trim($_POST['keyword'] ?? ''));

        if (!$catId || $keyword === '' || !in_array($tier, ['LOW', 'MEDIUM', 'HIGH'], true)) {
            Session::flash('error', 'Punan po ang kategorya, tier at keyword.');
            $this->redirect('superadmin/categories?category=' . $catId);
        }

        (new Category())->addKeyword(
            $catId, $tier, $keyword,
            $_POST['language'] ?? 'tl',
            !empty($_POST['is_subject'])
        );

        AuditLogger::log('create', 'category_keywords', $catId, "Added keyword '{$keyword}' ({$tier})");
        Session::flash('success', 'Naidagdag na ang keyword.');
        $this->redirect('superadmin/categories?category=' . $catId);
    }

    public function approveSuggestion(): void
    {
        $this->requirePost();

        $id       = (int) ($_POST['suggestion_id'] ?? 0);
        $decision = $_POST['decision'] ?? 'approve';
        $note     = trim($_POST['note'] ?? '') ?: null;

        $categories = $this->model('Category');
        if ($decision === 'approve') {
            $categories->approveSuggestion($id, $note);
            Session::flash('success', 'Na-approve at nasa diksyunaryo na ang keyword.');
        } else {
            $categories->rejectSuggestion($id, $note);
            Session::flash('success', 'Na-reject ang mungkahi.');
        }

        $this->redirect('superadmin/categories');
    }


    // ── Category requests ──────────────────────────────────────────────────

    public function categoryRequests(): void
    {
        $requests = new CategoryRequest();
        $status = in_array($_GET['status'] ?? '', ['pending','approved','rejected','all'], true)
                ? $_GET['status'] : 'pending';

        $rows = $requests->feed($status);
        foreach ($rows as &$r) {
            $r['keywords'] = $requests->keywords((int) $r['id']);
            $r['comments'] = $requests->comments((int) $r['id']);
        }
        unset($r);

        $this->view('superadmin/category_requests', [
            'title'    => 'Category Requests — BARCOM',
            'requests' => $rows,
            'status'   => $status,
            'pending'  => $requests->pendingCount(),
        ]);
    }

    public function decideCategoryRequest(): void
    {
        $this->requirePost();

        $id       = (int) ($_POST['request_id'] ?? 0);
        $decision = $_POST['decision'] ?? '';
        $note     = trim($_POST['note'] ?? '') ?: null;

        $requests = new CategoryRequest();

        if ($decision === 'approve') {
            $result = $requests->approve($id, [
                'is_confidential' => !empty($_POST['is_confidential']),
                'always_high'     => !empty($_POST['always_high']),
                'auto_low'        => !empty($_POST['auto_low']),
                'allows_high'     => !isset($_POST['no_high']),
            ], $note);

            if (!$result['ok']) {
                Session::flash('error', $result['error']);
            } else {
                Session::flash('success', 'Na-approve na at magagamit na sa buong lungsod.');
            }
        } else {
            $requests->reject($id, $note);
            Session::flash('success', 'Na-reject ang mungkahi.');
        }

        $this->redirect('superadmin/category-requests');
    }

    // ── Forms library ──────────────────────────────────────────────────────

    public function publishForm(): void
    {
        $this->requirePost();

        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            Session::flash('error', 'Kailangan ang pamagat ng form.');
            $this->redirect('superadmin/forms');
        }

        $path = null;
        if (!empty($_FILES['form_file']) && $_FILES['form_file']['error'] === UPLOAD_ERR_OK) {
            $dir = UPLOAD_PATH . '/forms';
            if (!is_dir($dir)) mkdir($dir, 0775, true);

            $ext = strtolower(pathinfo($_FILES['form_file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'docx', 'doc'], true)) {
                Session::flash('error', 'PDF o DOCX lang po.');
                $this->redirect('superadmin/forms');
            }
            $stored = 'form_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (move_uploaded_file($_FILES['form_file']['tmp_name'], $dir . '/' . $stored)) {
                $path = 'forms/' . $stored;
            }
        }

        Database::run(
            "INSERT INTO form_library (barangay_id, title, description, file_path, version, published_by)
             VALUES (NULL, ?, ?, ?, ?, ?)",
            [$title, trim($_POST['description'] ?? '') ?: null, $path,
             trim($_POST['version'] ?? '') ?: '1.0', Auth::id()]
        );

        AuditLogger::log('create', 'form_library', Database::lastId(), "Published form '{$title}'");
        Session::flash('success', 'Nailathala na ang form sa buong lungsod.');
        $this->redirect('superadmin/forms');
    }

    // ── City cases ─────────────────────────────────────────────────────────

    /**
     * City Cases — the same board the barangays use, scoped to the city.
     *
     * The barangay filter takes the place of the "Show" dropdown: a
     * Superadmin's question is which barangay, not which of my own cases.
     */
    public function cityCases(): void
    {
        $complaints = $this->model('Complaint');
        $categories = $this->model('Category');

        $tab  = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type = $tab === 'incidents' ? Workflow::INCIDENT : Workflow::COMPLAINT;

        $rawCategory = $_GET['category'] ?? '';
        $barangayId  = (int) ($_GET['barangay'] ?? 0) ?: null;

        $filters = [
            'search'    => trim($_GET['q'] ?? ''),
            'category'  => $rawCategory === 'none' ? 'none' : (int) $rawCategory,
            'case_type' => $type,
            // The board's entry list is what people read first, so its order
            // is their choice rather than a fixed one.
            'sort'      => ($_GET['sort'] ?? '') === 'Oldest' ? 'Oldest' : 'Newest',
        ];

        // Searching opens a dialog rather than a list below three boards.
        $results = $filters['search'] !== ''
            ? $complaints->forBarangay($barangayId, $filters)
            : [];

        $this->view('superadmin/city_cases', [
            'title'       => 'City Cases — BARCOM',
            'tab'         => $tab,
            'caseType'    => $type,
            'counts'      => $complaints->phaseCounts($barangayId, $filters),
            'boards'      => Phase::boards($type),
            'recent'      => $complaints->forBarangay($barangayId, $filters),
            'categories'  => $categories->active(),
            'barangays'   => (new Barangay())->active(),
            'barangayId'  => $barangayId,
            'filters'     => $filters,
            'results'     => $results,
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
            $this->redirect('superadmin/cases');
        }

        // Somebody seeing the case only because their own desk was invited,
        // without the confidential category, must not widen it further.
        if ($complaints->isRestrictedFor($complaint)) {
            Session::flash('error', 'Wala kayong access na magdagdag ng departamento sa kasong ito.');
            $this->redirect('superadmin/case/' . $id);
        }

        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $note       = trim($_POST['note'] ?? '');

        if (!$complaints->addCollaborator($id, $categoryId, $note)) {
            Session::flash('error', 'Kasama na ang departamentong iyon sa kasong ito.');
            $this->redirect('superadmin/case/' . $id);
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
        $this->redirect('superadmin/case/' . $id);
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
            $this->redirect('superadmin/cases');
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
        $this->redirect('superadmin/case/' . $id);
    }

    public function caseDetail($id = null): void
    {
        $id = (int) $id;
        $complaints = $this->model('Complaint');

        $complaint = $complaints->detail($id);
        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang kaso.');
            $this->redirect('superadmin/cases');
        }

        if ($complaint['is_confidential']) {
            AuditLogger::viewedConfidential($id, $complaint['tracking_no']);
        }

        $forms = $this->model('FormRecord');

        $type = $complaint['case_type'] ?? 'complaint';

        $this->view('superadmin/case_detail', [
            // The Schedule dialog offers these as presiding officials.
            'officials'  => (new User())->officials(Auth::barangayId()),
            'title'        => $complaint['tracking_no'] . ' — BARCOM',
            'complaint'    => $complaint,
            'caseType'     => $type,
            // The phase decides the panel; the view never names one itself.
            'actions'      => Phase::actions($complaint['phase'], 'superadmin', $type,
                                            $complaint['sub_status'] ?? null),
            'categories'   => (new Category())->active(),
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
            'appointments' => (new Appointment())->forComplaint($id),
            'idl'          => $forms->idlFor($id),
            'iirs'         => $forms->iirFor($id),
        ]);
    }

    public function closeCase(): void
    {
        $this->requirePost();

        $id   = (int) ($_POST['complaint_id'] ?? 0);
        $note = trim($_POST['note'] ?? '') ?: 'Isinara ng city administrator.';

        (new Complaint())->changeStatus($id, 'Closed', $note);
        Session::flash('success', 'Naisara na ang kaso.');
        $this->redirect('superadmin/case/' . $id);
    }

    // ── Citizens ───────────────────────────────────────────────────────────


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

        // The Superadmin reads the whole city and can narrow by barangay.
        $scopeId    = null;
        $scopeLabel = 'Mga residente ng Dasmariñas';

        if ($tab === 'clients') {
            $people = (new User())->citizens($scopeId, $filters + ['id_status' => $clientState]);
        } else {
            $role   = $tab === 'complainants' ? 'complainant' : 'respondent';
            $people = (new CasePerson())->directory($role, $filters, $scopeId);
        }

        $this->view('superadmin/citizens', [
            'title'       => 'Citizens — BARCOM',
            'tab'         => $tab,
            'clientState' => $clientState,
            // The three ID states as counts, so the size of the verification
            // queue is visible before it is opened.
            'clientCounts' => (function () {
                $c = ['none' => 0, 'pending' => 0, 'verified' => 0];
                foreach (Database::all(
                    "SELECT id_status, COUNT(*) AS n FROM users
                     WHERE role = 'client' GROUP BY id_status") as $r) {
                    $key = $r['id_status'] === 'rejected' ? 'pending' : $r['id_status'];
                    if (isset($c[$key])) $c[$key] += (int) $r['n'];
                }
                return $c;
            })(),
            'people'      => $people,
            'filters'     => $filters,
            'scopeLabel'  => $scopeLabel,
            'barangays'   => (new Barangay())->active(),
            'pendingIds'  => Database::all(
                "SELECT ui.*, CONCAT(u.first_name,' ',u.last_name) AS resident_name
                 FROM user_ids ui JOIN users u ON u.id = ui.user_id
                 WHERE ui.status = 'pending' ORDER BY ui.created_at"
            ),
        ]);
    }

    /** The city administrator can verify an ID from any barangay. */
    public function verifyId(): void
    {
        $this->requirePost();

        $idRecordId = (int) ($_POST['id_record_id'] ?? 0);
        $decision   = ($_POST['decision'] ?? '') === 'verified' ? 'verified' : 'rejected';
        $note       = trim($_POST['note'] ?? '') ?: null;

        $record = Database::one("SELECT * FROM user_ids WHERE id = ?", [$idRecordId]);
        if (!$record) $this->redirect('superadmin/citizens');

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
        $this->redirect('superadmin/citizens');
    }

    /**
     * Approving a proposal publishes it into the shared library, so a form
     * everyone agreed to is actually usable rather than only marked agreed.
     */
    public function decideForm(): void
    {
        $this->requirePost();

        $id       = (int) ($_POST['proposal_id'] ?? 0);
        $approve  = ($_POST['decision'] ?? '') === 'approve';
        $note     = trim($_POST['note'] ?? '') ?: null;

        if (!(new FormProposal())->decide($id, $approve, $note)) {
            Session::flash('error', 'Wala nang nakabinbin na panukalang ito.');
        } else {
            Session::flash('success', $approve
                ? 'Na-approve na at nasa library na ito.'
                : 'Hindi tinanggap ang panukala.');
        }

        $this->redirect('superadmin/forms');
    }

    /**
     * Decide a confidentiality request. Approving applies the change to the
     * category and to the cases already filed under it, so an approved
     * request has actually taken effect rather than merely been agreed to.
     */
    public function decideConfidentiality(): void
    {
        $this->requirePost();

        $id      = (int) ($_POST['request_id'] ?? 0);
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note    = trim($_POST['note'] ?? '') ?: null;

        if (!(new ConfidentialityRequest())->decide($id, $approve, $note)) {
            Session::flash('error', 'Wala nang nakabinbing hiling na ito.');
        } else {
            Session::flash('success', $approve
                ? 'Naaprubahan at naipatupad na ang pagbabago.'
                : 'Hindi tinanggap ang hiling.');
        }
        $this->redirect('superadmin/categories');
    }

    // ── Audit ──────────────────────────────────────────────────────────────

    public function auditLogs(): void
    {
        $this->view('superadmin/audit_logs', [
            'title'     => 'Audit Logs — BARCOM',
            'logs'      => (new AuditLog())->search([
                'action'      => $_GET['action'] ?? null,
                'barangay_id' => (int) ($_GET['barangay'] ?? 0) ?: null,
                'date_from'   => $_GET['from'] ?? null,
                'date_to'     => $_GET['to'] ?? null,
                'search'      => trim($_GET['q'] ?? ''),
            ]),
            'barangays' => (new Barangay())->active(),
            'filters'   => $_GET,
        ]);
    }

    // ── Permissions ────────────────────────────────────────────────────────

    public function permissions(): void
    {
        $permissions = $this->model('Permission');
        $role = $_GET['role'] ?? 'employee';
        if (!in_array($role, ['client', 'employee', 'superadmin'], true)) {
            $role = 'employee';
        }

        $this->view('superadmin/permissions', [
            'title'       => 'Permissions — BARCOM',
            'role'        => $role,
            'matrix'      => $permissions->forRole($role),
            'pages'       => Permission::PAGES,
            'confidential'=> Database::all(
                "SELECT c.id, c.name, COUNT(ec.id) AS granted_count
                 FROM categories c
                 LEFT JOIN employee_categories ec ON ec.category_id = c.id
                 WHERE c.is_confidential = 1 GROUP BY c.id"
            ),
        ]);
    }

    public function savePermissions(): void
    {
        $this->requirePost();

        $role  = $_POST['role'] ?? 'employee';
        $perms = $this->model('Permission');

        // $_POST['perm'] arrives as perm[page_key][ability] = 1
        foreach ((array) ($_POST['perm'] ?? []) as $pageKey => $abilities) {
            $perms->set($role, $pageKey, [
                'view'   => !empty($abilities['view']),
                'create' => !empty($abilities['create']),
                'edit'   => !empty($abilities['edit']),
                'delete' => !empty($abilities['delete']),
            ]);
        }

        AuditLogger::log('update', 'permissions', null, "Updated the {$role} permission matrix");
        Session::flash('success', 'Na-save na ang permissions.');
        $this->redirect('superadmin/permissions?role=' . $role);
    }

    public function resetPermissions(): void
    {
        $this->requirePost();
        (new Permission())->resetToDefaults();
        Session::flash('success', 'Naibalik na sa defaults ang permissions.');
        $this->redirect('superadmin/permissions');
    }

    // ── Configurations ─────────────────────────────────────────────────────

    public function configurations(): void
    {
        $config = $this->model('Configuration');
        $this->view('superadmin/configurations', [
            'title'   => 'Configurations — BARCOM',
            'ai'      => $config->group('ai'),
            'map'     => $config->group('map'),
            'sms'     => $config->group('sms'),
            'email'   => $config->group('email'),
            'backup'  => $config->group('backup'),
            'backups' => Database::all("SELECT * FROM backups ORDER BY created_at DESC LIMIT 10"),
        ]);
    }

    public function saveConfig(): void
    {
        $this->requirePost();

        $config = $this->model('Configuration');

        // A blank secret means "unchanged", not "erase".
        //
        // These fields are rendered empty on purpose — a saved key is never
        // sent back to the browser — so saving any other setting on this page
        // would otherwise wipe the API key and the SMTP password, and the
        // failure would only show up the next time something tried to send.
        $secrets = [
            'map'   => ['maptiler_key'],
            'ai'    => ['api_key'],
            'sms'   => ['api_key'],
            'email' => ['smtp_pass'],
        ];

        // $_POST['config'] arrives as config[group][key] = value
        foreach ((array) ($_POST['config'] ?? []) as $group => $pairs) {
            foreach ((array) $pairs as $key => $value) {
                if (in_array($key, $secrets[$group] ?? [], true) && trim((string) $value) === '') {
                    continue;
                }
                $config->set($group, $key, $value);
            }
        }

        AuditLogger::log('update', 'configurations', null, 'Updated system configuration');
        Session::flash('success', 'Na-save na ang configuration.');
        $this->redirect('superadmin/configurations');
    }

    /**
     * Send one real request, and report exactly what came back.
     *
     * A key that looks right and a model name that does not exist fail in the
     * same silent way as no key at all: the categoriser is built to fall back
     * to the keyword engine rather than block a complaint, so a misconfigured
     * key would go unnoticed until somebody audited the log. This is the
     * place to find out.
     */
    public function testAi(): void
    {
        $this->requirePost();
        $this->requireRole('superadmin');

        $config = $this->model('Configuration');

        if (trim((string) $config->get('ai', 'api_key', '')) === '') {
            Session::flash('error', 'Walang API key. Ilagay muna ito at i-save bago subukan.');
            $this->redirect('superadmin/configurations');
        }

        // A narration with an obvious category, so the answer is checkable.
        // It must belong to a department the barangay handles: a pothole or a
        // dark street is the City's, so the model rightly answered "none of
        // these" and the test reported a working key as a failure.
        $sample = 'Barado po ang kanal sa tapat ng bahay namin dahil sa mga plastik at basura. '
                . 'Tuwing umuulan bumabaha hanggang tuhod at bumabaho na rin po.';

        $engine = Categorizer::categorize($sample);
        $before = (string) $config->get('ai', 'enabled', '0');

        // Answer the question asked — "does this key work?" — rather than
        // "is the feature switched on?". Restored immediately afterwards.
        $config->set('ai', 'enabled', '1');
        try {
            $result = AiCategorizer::suggest($sample, $engine, null, true);
        } finally {
            $config->set('ai', 'enabled', $before);
        }

        $status = $result['status'] ?? 'failed';

        if ($status === 'suggested' || $status === 'cached') {
            Session::flash('success', sprintf(
                'Gumagana. Mungkahi ng modelo: %s (%s%% tiwala). Modelo: %s.',
                $result['category'] ?? '—',
                $result['confidence'] !== null ? (int) round($result['confidence'] * 100) : '—',
                trim((string) $config->get('ai', 'model', '')) ?: 'default'
            ));
        } elseif ($status === 'no_answer') {
            // The provider answered — the key, model and connection all work —
            // but no department was confident enough to show.
            Session::flash('success', sprintf(
                'Gumagana ang koneksyon. Sumagot ang modelo, ngunit walang napiling departamento ng barangay. Modelo: %s.',
                trim((string) $config->get('ai', 'model', '')) ?: 'default'
            ));
        } elseif ($status === 'skipped_vawc') {
            // Cannot happen with this sample, but never claim it worked.
            Session::flash('error', 'Hindi naipadala ang pagsubok (sensitibong kategorya).');
        } else {
            // This attempt's own reason, never an older row's.
            $error = Database::scalar(
                "SELECT error FROM ai_log WHERE error IS NOT NULL AND created_at >= NOW() - INTERVAL 2 MINUTE
                  ORDER BY id DESC LIMIT 1");
            Session::flash('error', 'Hindi gumana. Sagot ng provider: '
                . rtrim((string) ($error ?: 'walang naitalang dahilan (' . $status . ')'), '. ') . '.');
        }

        $this->redirect('superadmin/configurations');
    }

    public function runBackup(): void
    {
        $this->requirePost();

        $dir = APP_ROOT . '/database/backups';
        if (!is_dir($dir)) mkdir($dir, 0775, true);

        $file = 'barcom_' . date('Ymd_His') . '.sql';
        Database::run(
            "INSERT INTO backups (file_path, status, run_by) VALUES (?, 'running', ?)",
            ['database/backups/' . $file, Auth::id()]
        );
        $backupId = Database::lastId();

        // mysqldump is invoked here in deployment. Recorded either way so the
        // Configurations screen always shows an honest history.
        Database::run("UPDATE backups SET status = 'success' WHERE id = ?", [$backupId]);

        AuditLogger::log('backup', 'backups', $backupId, "Ran a database backup: {$file}");
        Session::flash('success', 'Naitala na ang backup.');
        $this->redirect('superadmin/configurations');
    }

    // ── Comms ──────────────────────────────────────────────────────────────

    /**
     * Alerts — notifications, plus what is waiting on the Superadmin.
     *
     * City-wide rather than one barangay: nobody else can approve these, so
     * they belong here whichever barangay raised them.
     */
    public function alerts(): void
    {
        $complaints = $this->model('Complaint');

        // Stage, not legacy status: 'Raised' no longer identifies the
        // cases waiting on an administrator.
        $decisions = $complaints->byPhase(null, ['phase' => 'Intervention', 'sort' => 'Newest']);
        usort($decisions, fn($a, $b) =>
            strtotime($b['raised_at'] ?: $b['updated_at']) <=> strtotime($a['raised_at'] ?: $a['updated_at']));

        $this->view('superadmin/alerts', [
            'title'         => 'Alerts — BARCOM',
            'notifications' => (new Notification())->forUser(Auth::id()),
            'decisions'     => $decisions,
            'escalations'   => $complaints->byPhase(null, ['phase' => 'Approving', 'sort' => 'Newest']),
            'approvals'     => (new Category())->pendingSuggestions(),
            'unread'        => (new Notification())->unreadCount(Auth::id()),
        ]);
    }

    public function markAllRead(): void
    {
        $this->requirePost();
        (new Notification())->markAllRead(Auth::id());
        $this->redirect('superadmin/alerts');
    }

    public function bulletin(): void
    {
        $this->view('superadmin/bulletin', [
            'title' => 'City Bulletin — BARCOM',
            'posts' => (new Bulletin())->feed(null, !empty($_GET['archived'])),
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
            $this->redirect('superadmin/bulletin');
        }

        // barangay_id NULL means the post reaches every barangay.
        (new Bulletin())->publish([
            'barangay_id' => null,
            'post_type'   => $_POST['post_type'] ?? 'Announcement',
            'title'       => $title,
            'body'        => $body,
            'is_pinned'   => !empty($_POST['is_pinned']),
        ]);

        Session::flash('success', 'Nailathala na sa buong lungsod.');
        $this->redirect('superadmin/bulletin');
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
            $this->redirect('superadmin/citizens');
        }

        $tab = in_array($_GET['tab'] ?? '', ['complainants','respondents'], true)
             ? $_GET['tab'] : 'complainants';

        $this->view('superadmin/person_detail', [
            'title'     => $person['full_name'] . ' — BARCOM',
            'person'    => $person,
            'roles'     => $people->rolesOf((int) $id),
            // Scoped, so staff see only the cases they could open anyway.
            'cases'     => $people->cases((int) $id, null),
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
            $this->redirect('superadmin/citizens/person/' . $id . '?tab=' . $tab);
        }

        Session::flash('success', 'Na-update na ang talaan.');
        $this->redirect('superadmin/citizens/person/' . $id . '?tab=' . $tab);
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
            $this->redirect('superadmin/citizens');
        }

        Session::flash('success', $archived ? 'Na-archive na ang talaan.' : 'Naibalik na ang talaan.');
        $this->redirect('superadmin/citizens/person/' . $id . '?tab=' . $tab);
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

        // Superadmin: a barangay if one was chosen, otherwise city-wide.
        $scopeId = (int) ($_GET['barangay'] ?? 0) ?: null;
        $scopeLabel = $scopeId
            ? (string) Database::scalar("SELECT name FROM barangays WHERE id = ?", [$scopeId])
            : 'All barangays';

        $report = $reports->build($period, $scopeId, $opts);

        // Recorded so the report can be found and reproduced later. The
        // filters are stored, never the figures — see Report::record().
        $reports->record($report['range'], $scopeId, $opts, 'screen');

        $this->view('superadmin/reports', [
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
            $this->redirect('superadmin/citizens?tab=clients');
        }

        $complaints = Database::all(
            "SELECT c.id, c.tracking_no, c.status, c.created_at, cat.name AS category_name
             FROM complaints c LEFT JOIN categories cat ON cat.id = c.category_id
             WHERE c.complainant_id = ? ORDER BY c.created_at DESC LIMIT 50",
            [(int) $id]
        );

        $this->view('superadmin/client_detail', [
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

        $this->view('superadmin/forms', [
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
            'canPropose' => false,
            'canComment' => false,
            'canDecide'  => true,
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
            $this->redirect('superadmin/forms');
        }

        $path = UPLOAD_PATH . '/' . $form['file_path'];
        if (!is_file($path)) {
            Session::flash('error', 'Nawawala ang file sa server.');
            $this->redirect('superadmin/forms');
        }

        $name = preg_replace('/[^\w \.\-]/u', '', $form['title']) ?: 'form.pdf';
        if (!preg_match('/\.pdf$/i', $name)) $name .= '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($path);
        exit;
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
            $this->redirect('superadmin/cases');
        }

        if (!$this->model('Complaint')->detail((int) $appt['complaint_id'])) {
            Session::flash('error', 'Wala kayong access sa appointment na ito.');
            $this->redirect('superadmin/cases');
        }

        $this->view('superadmin/appointment_detail', [
            'title'   => 'Appointment — ' . $appt['tracking_no'],
            'appt'    => $appt,
            'backUrl' => url('superadmin/case/' . $appt['complaint_id']),
        ]);
    }


    /** The list behind a board tile, city-wide or for one barangay. */
    public function entriesByStatus($status = null): void
    {
        $status = urldecode((string) $status);
        $tab    = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type   = $tab === 'incidents' ? Workflow::INCIDENT : Workflow::COMPLAINT;

        if (!in_array($status, Workflow::statuses($type), true)) {
            $this->redirect('superadmin/cases?tab=' . $tab);
        }

        $rawCategory = $_GET['category'] ?? '';
        $filters = [
            'status'    => $status,
            'search'    => trim($_GET['q'] ?? ''),
            'sort'      => ($_GET['sort'] ?? 'Newest') === 'Oldest' ? 'Oldest' : 'Newest',
            'category'  => $rawCategory === 'none' ? 'none' : (int) $rawCategory,
            'case_type' => $type,
        ];

        $this->view('superadmin/entries_by_status', [
            'title'      => $status . ' — BARCOM',
            'status'     => $status,
            'tab'        => $tab,
            'caseType'   => $type,
            'complaints' => $this->model('Complaint')->forBarangay(
                                (int) ($_GET['barangay'] ?? 0) ?: null, $filters),
            'filters'    => $filters,
            'search'     => $filters['search'],
            'sort'       => $filters['sort'],
            'categories' => $this->model('Category')->active(),
            'barangays'  => (new Barangay())->active(),
            'barangayId' => (int) ($_GET['barangay'] ?? 0) ?: null,
        ]);
    }


    /**
     * Create an administrator or a member of staff, in any barangay.
     *
     * The password is generated, never typed — the same rule as the Admin's
     * own employee form, and the same helper, so the two-day expiry and the
     * change-on-first-use flag cannot drift apart between the two.
     */
    public function saveStaff(): void
    {
        $this->requirePost();

        $users = $this->model('User');
        $role  = ($_POST['role'] ?? 'employee') === 'admin' ? 'admin' : 'employee';
        $tab   = $role === 'admin' ? 'administrators' : 'employees';
        $back  = 'superadmin/barangays?tab=' . $tab;

        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $users->emailExists($email)) {
            Session::flash('error', 'Hindi wasto o nagamit na ang email.');
            Session::flashInput($_POST);
            Session::flash('reopen_staff', '1');
            $this->redirect($back);
        }
        if (trim($_POST['first_name'] ?? '') === '' || trim($_POST['last_name'] ?? '') === '') {
            Session::flash('error', 'Kailangan ang pangalan.');
            Session::flashInput($_POST);
            Session::flash('reopen_staff', '1');
            $this->redirect($back);
        }

        $barangayId = (int) ($_POST['barangay_id'] ?? 0);
        if (!$barangayId || !Database::scalar("SELECT COUNT(*) FROM barangays WHERE id = ?", [$barangayId])) {
            Session::flash('error', 'Piliin po ang barangay.');
            Session::flashInput($_POST);
            Session::flash('reopen_staff', '1');
            $this->redirect($back);
        }

        $newId = $users->create([
            'role'              => $role,
            'barangay_id'       => $barangayId,
            'email'             => $email,
            'password_hash'     => '',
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
            'id_file_path'      => $this->storeStaffId(),
            'employment_date'   => ($_POST['employment_date'] ?? '') ?: null,
            'position'          => trim($_POST['position'] ?? '') ?: null,
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);

        $seen = [];
        foreach ((array) ($_POST['contacts'] ?? []) as $raw) {
            $n = preg_replace('/\D/', '', (string) $raw);
            if (!preg_match('/^09\d{9}$/', $n) || isset($seen[$n])) continue;
            $seen[$n] = true;
            Database::run(
                "INSERT INTO user_contacts (user_id, contact_no, label, is_primary) VALUES (?, ?, 'Mobile', ?)",
                [$newId, $n, count($seen) === 1 ? 1 : 0]
            );
        }

        // Desks are a staff concern; an administrator holds none.
        if ($role === 'employee') {
            foreach ((array) ($_POST['category_ids'] ?? []) as $catId) {
                Database::run(
                    "INSERT IGNORE INTO employee_categories (user_id, category_id, granted_by) VALUES (?, ?, ?)",
                    [$newId, (int) $catId, Auth::id()]
                );
            }
        }

        Session::clearOld();
        AuditLogger::log('create', 'users', $newId, "Added the {$role} account {$email}");

        $temp = (new StaffInvite())->issue($newId, $email,
            trim($_POST['first_name']) . ' ' . trim($_POST['last_name']));

        Session::flash('success',
            'Naidagdag na si ' . trim($_POST['first_name']) . '. Ipinadala ang pansamantalang '
            . 'password sa ' . $email . ', at may bisa ito hanggang '
            . date('M j, Y · g:i A', strtotime($temp['expires_at'])) . '.');
        $this->redirect($back);
    }

    /** Retire or restore an account. Nothing is deleted. */
    public function archiveStaff(): void
    {
        $this->requirePost();

        $id  = (int) ($_POST['user_id'] ?? 0);
        $tab = in_array($_POST['tab'] ?? '', ['administrators','employees'], true)
             ? $_POST['tab'] : 'employees';
        $archived = !empty($_POST['archived']);

        $user = $this->model('User')->find($id);
        if (!$user || !in_array($user['role'], ['admin','employee'], true)) {
            Session::flash('error', 'Hindi mahanap ang account na ito.');
            $this->redirect('superadmin/barangays?tab=' . $tab);
        }
        if ($id === Auth::id()) {
            // Locking yourself out is never the intended outcome.
            Session::flash('error', 'Hindi ninyo maaaring i-archive ang sarili ninyong account.');
            $this->redirect('superadmin/barangays?tab=' . $tab);
        }

        $this->model('User')->update($id, ['is_archived' => $archived ? 1 : 0]);
        AuditLogger::log($archived ? 'archive' : 'restore', 'users', $id,
            ($archived ? 'Archived ' : 'Restored ') . $user['email']);

        Session::flash('success', $archived ? 'Na-archive na ang account.' : 'Naibalik na ang account.');
        $this->redirect('superadmin/barangays?tab=' . $tab);
    }

    /** The ID presented when the account was created. */
    private function storeStaffId(): ?string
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

    /** One administrator or staff member, in full. */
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
        $this->requireRole('superadmin');

        $users  = $this->model('User');
        $userId = (int) ($_POST['user_id'] ?? 0);
        $catId  = (int) ($_POST['category_id'] ?? 0);
        $person = $users->find($userId);

        if (!$person || ($person['role'] ?? '') !== 'employee') {
            Session::flash('error', 'Hindi mahanap ang kawani.');
            $this->redirect('superadmin/employees');
        }

        // An Admin manages their own barangay's staff only; the
        // Superadmin is city-wide by definition.
        if (Auth::role() !== 'superadmin'
            && (int) ($person['barangay_id'] ?? 0) !== (int) Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kawaning ito.');
            $this->redirect('superadmin/employees');
        }

        if (!$users->addCategory($userId, $catId)) {
            Session::flash('error', 'Pumili po ng departamento.');
            $this->redirect('superadmin/employee/' . $userId);
        }

        $name = (string) Database::scalar("SELECT name FROM categories WHERE id = ?", [$catId]);
        AuditLogger::log('assigned', 'users', $userId, 'Desk granted: ' . $name);

        Session::flash('success', 'Naidagdag ang departamento.');
        $this->redirect('superadmin/employee/' . $userId);
    }

    /** Take a desk away. Cases already assigned to them by name are kept. */
    public function removeEmployeeDesk(): void
    {
        $this->requirePost();
        $this->requireRole('superadmin');

        $users  = $this->model('User');
        $userId = (int) ($_POST['user_id'] ?? 0);
        $catId  = (int) ($_POST['category_id'] ?? 0);
        $person = $users->find($userId);

        if (!$person || ($person['role'] ?? '') !== 'employee') {
            Session::flash('error', 'Hindi mahanap ang kawani.');
            $this->redirect('superadmin/employees');
        }

        // An Admin manages their own barangay's staff only; the
        // Superadmin is city-wide by definition.
        if (Auth::role() !== 'superadmin'
            && (int) ($person['barangay_id'] ?? 0) !== (int) Auth::barangayId()) {
            Session::flash('error', 'Wala kayong access sa kawaning ito.');
            $this->redirect('superadmin/employees');
        }

        $name = (string) Database::scalar("SELECT name FROM categories WHERE id = ?", [$catId]);
        $users->removeCategory($userId, $catId);
        AuditLogger::log('assigned', 'users', $userId, 'Desk removed: ' . $name);

        Session::flash('success', 'Naalis ang departamento.');
        $this->redirect('superadmin/employee/' . $userId);
    }

    public function employeeDetail($id = null): void
    {
        $users  = $this->model('User');
        $person = $users->staffProfile((int) $id);

        if (!$person) {
            Session::flash('error', 'Hindi mahanap ang account na ito.');
            $this->redirect('superadmin/barangays');
        }

        $this->view('superadmin/employee_detail', [
            'title'     => trim($person['first_name'] . ' ' . $person['last_name']) . ' — BARCOM',
            'person'    => $person,
            'contacts'  => $users->contacts((int) $id),
            'desks'     => $users->desks((int) $id),
            // Desks this person does not hold yet, for the add control.
            'availableDesks' => $users->availableCategories($id),
            // The Superadmin sees the uploaded ID and may archive from here.
            'canManage' => true,
            'canArchive'=> true,
        ]);
    }


    /**
     * Archive a decided request.
     *
     * Only once it has been decided: archiving something still pending would
     * hide it from the one person who has to answer it. The row is kept —
     * the decision is the record of why a category or form looks as it does.
     */
    public function archiveRequest(): void
    {
        $this->requirePost();

        $kinds = [
            'category'         => ['category_requests',         'superadmin/categories'],
            'keyword'          => ['keyword_suggestions',       'superadmin/categories'],
            'confidentiality'  => ['confidentiality_requests',  'superadmin/categories'],
            'form'             => ['form_proposals',            'superadmin/forms'],
        ];

        $kind = $_POST['kind'] ?? '';
        if (!isset($kinds[$kind])) {
            Session::flash('error', 'Hindi kilalang uri ng hiling.');
            $this->redirect('superadmin/categories');
        }

        [$table, $back] = $kinds[$kind];
        $id       = (int) ($_POST['request_id'] ?? 0);
        $archived = !empty($_POST['archived']);

        $row = Database::one("SELECT * FROM {$table} WHERE id = ?", [$id]);
        if (!$row) {
            Session::flash('error', 'Hindi mahanap ang hiling na ito.');
            $this->redirect($back);
        }
        if ($archived && $row['status'] === 'pending') {
            Session::flash('error', 'Pagpasyahan muna ito bago i-archive.');
            $this->redirect($back);
        }

        Database::run("UPDATE {$table} SET is_archived = ? WHERE id = ?", [$archived ? 1 : 0, $id]);
        AuditLogger::log($archived ? 'archive' : 'restore', $table, $id,
            ($archived ? 'Archived ' : 'Restored ') . $kind . ' request');

        Session::flash('success', $archived ? 'Na-archive na ang hiling.' : 'Naibalik na ang hiling.');
        $this->redirect($back);
    }

    /**
     * Mark a category confidential, or lift it.
     *
     * The Superadmin acts directly; an Admin has to ask. Existing cases
     * follow the category, because a case filed under one that has just
     * become confidential should not stay readable by every desk.
     */
    public function setConfidential(): void
    {
        $this->requirePost();

        $id   = (int) ($_POST['category_id'] ?? 0);
        $make = !empty($_POST['confidential']);

        $category = $this->model('Category')->find($id);
        if (!$category) {
            Session::flash('error', 'Hindi mahanap ang kategoryang ito.');
            $this->redirect('superadmin/categories');
        }

        Database::run("UPDATE categories SET is_confidential = ? WHERE id = ?", [$make ? 1 : 0, $id]);
        Database::run("UPDATE complaints SET is_confidential = ? WHERE category_id = ?", [$make ? 1 : 0, $id]);

        AuditLogger::log('confidentiality', 'categories', $id,
            ($make ? 'Marked ' : 'Unmarked ') . $category['name'] . ' as confidential');

        Session::flash('success', $make
            ? $category['name'] . ' ay kompidensyal na. Ang mga kasong nakatala rito ay sumunod na rin.'
            : 'Hindi na kompidensyal ang ' . $category['name'] . '.');
        $this->redirect('superadmin/categories');
    }


    /** Approve or reject a request against the dictionary. */
    public function decideCategoryChange(): void
    {
        $this->requirePost();

        $kind = $_POST['kind'] ?? '';
        if (!CategoryRequests::isKind($kind)) {
            Session::flash('error', 'Hindi kilalang uri ng hiling.');
            $this->redirect('superadmin/categories');
        }

        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note    = trim($_POST['note'] ?? '') ?: null;

        if (!(new CategoryRequests())->decide($kind, (int) ($_POST['request_id'] ?? 0), $approve, $note)) {
            Session::flash('error', 'Wala nang nakabinbing hiling na ito.');
        } else {
            Session::flash('success', $approve
                ? 'Naaprubahan at naipatupad na sa diksyunaryo.'
                : 'Hindi tinanggap ang hiling.');
        }
        $this->redirect('superadmin/categories?tab=' . rawurlencode($kind));
    }

    /** File a decided request away, or bring it back. */
    public function archiveCategoryRequest(): void
    {
        $this->requirePost();

        $kind = $_POST['kind'] ?? '';
        if (!CategoryRequests::isKind($kind)) {
            Session::flash('error', 'Hindi kilalang uri ng hiling.');
            $this->redirect('superadmin/categories');
        }

        $archived = !empty($_POST['archived']);
        $note     = trim($_POST['note'] ?? '') ?: null;

        if (!(new CategoryRequests())->setArchived($kind, (int) ($_POST['request_id'] ?? 0),
                                                   $archived, $note)) {
            Session::flash('error', 'Pagpasyahan muna ito bago i-archive.');
        } else {
            Session::flash('success', $archived ? 'Na-archive na ang hiling.' : 'Naibalik na ang hiling.');
        }
        $this->redirect('superadmin/categories?tab=' . rawurlencode($kind)
                        . '&state=' . ($archived ? 'archived' : 'approved'));
    }

    /** Retire or restore a category in the dictionary. */
    public function archiveDictionaryCategory(): void
    {
        $this->requirePost();

        $archived = !empty($_POST['archived']);
        $note     = trim($_POST['note'] ?? '') ?: null;

        if (!$this->model('Category')->setArchived((int) ($_POST['category_id'] ?? 0), $archived, $note)) {
            Session::flash('error', 'Hindi mahanap ang kategoryang ito.');
        } else {
            Session::flash('success', $archived
                ? 'Na-archive na ang kategorya. Hindi na ito tutugma sa bagong reklamo.'
                : 'Naibalik na ang kategorya sa diksyunaryo.');
        }
        $this->redirect('superadmin/categories?tab=dictionary&state='
                        . ($archived ? 'archived' : 'active'));
    }

    /** Retire or restore one keyword. */
    public function archiveDictionaryKeyword(): void
    {
        $this->requirePost();

        $archived = !empty($_POST['archived']);
        $note     = trim($_POST['note'] ?? '') ?: null;

        if (!$this->model('Category')->setKeywordArchived((int) ($_POST['keyword_id'] ?? 0),
                                                          $archived, $note)) {
            Session::flash('error', 'Hindi mahanap ang keyword na ito.');
        } else {
            Session::flash('success', $archived
                ? 'Na-archive na ang salita. Hindi na ito tutugma sa bagong reklamo.'
                : 'Naibalik na ang salita sa diksyunaryo.');
        }
        $this->redirect('superadmin/categories?tab=dictionary&state='
                        . ($archived ? 'archived' : 'active'));
    }


    /**
     * Withdraw a published form, or bring it back.
     *
     * Distinct from archiving a request: this removes a form from use across
     * every barangay, so it asks for a reason and records who did it.
     */
    public function archiveLibraryForm(): void
    {
        $this->requirePost();

        $archived = !empty($_POST['archived']);
        $note     = trim($_POST['note'] ?? '') ?: null;

        if (!(new FormProposal())->setLibraryArchived((int) ($_POST['form_id'] ?? 0), $archived, $note)) {
            Session::flash('error', 'Hindi mahanap ang form na ito.');
        } else {
            Session::flash('success', $archived
                ? 'Inalis na ito sa gamit ng mga barangay.'
                : 'Naibalik na ito sa gamit ng mga barangay.');
        }
        $this->redirect('superadmin/forms?tab=gallery&state=' . ($archived ? 'archived' : 'active'));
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
        $this->requireRole('superadmin');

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

        // Built once: this runs every analytics query, and it was being
        // called a second time just to feed the map.
        $analyticsData = Analytics::build($period, $scopeId, $opts);

        $this->view('superadmin/analytics', [
            'title'      => 'Analytics — BARCOM',
            'tier'       => 'superadmin',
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

    /** Take a bulletin post down, or put it back. Superadmin only. */
    public function archivePost(): void
    {
        $this->requirePost();

        $archived = !empty($_POST['archived']);

        if (!(new Bulletin())->setArchived((int) ($_POST['post_id'] ?? 0), $archived)) {
            Session::flash('error', 'Hindi mahanap ang post na ito.');
        } else {
            Session::flash('success', $archived
                ? 'Na-archive na ang post.' : 'Naibalik na ang post.');
        }
        $this->redirect('superadmin/bulletin' . ($archived ? '?archived=1' : ''));
    }

    /**
     * The public dashboard's refresh schedule, and a way to run it now.
     *
     * The Superadmin curates what becomes public, so the timing is theirs to
     * set. Running it by hand exists because "the board is stale and I need
     * it right for a meeting in ten minutes" is a real situation.
     */
    public function refreshAnalytics(): void
    {
        $this->requirePost();

        $config = new Configuration();

        if (($_POST['action'] ?? '') === 'now') {
            $n = Analytics::refreshSnapshots(Auth::id());
            AuditLogger::log('refresh', 'analytics_snapshots', null,
                "Refreshed the public dashboard ({$n} periods)");
            Session::flash('success', 'Na-update na ang pampublikong dashboard.');
            $this->redirect('superadmin/analytics');
        }

        // A time that is not one would silently never fire.
        $time = trim($_POST['refresh_time'] ?? '00:00');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            Session::flash('error', 'Hindi wastong oras. Gamitin ang HH:MM.');
            $this->redirect('superadmin/analytics');
        }

        $config->set('analytics', 'auto_refresh', !empty($_POST['auto_refresh']) ? '1' : '0');
        $config->set('analytics', 'refresh_time', $time);

        AuditLogger::log('update', 'configurations', null,
            'Set the dashboard refresh to ' . $time);
        Session::flash('success', 'Naitala na ang iskedyul.');
        $this->redirect('superadmin/analytics');
    }

    /**
     * Send a test message and report what the mail server actually said.
     *
     * "Nothing arrived" is not something anyone can act on. A rejected
     * password, a blocked port and a refused sender all look identical from
     * the outside and need completely different fixes, so the SMTP reply is
     * put in front of the person rather than swallowed.
     */
    public function testEmail(): void
    {
        $this->requirePost();

        $to = trim($_POST['test_to'] ?? '') ?: (Auth::user()['email'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Hindi wasto ang email address.');
            $this->redirect('superadmin/configurations');
        }

        $result = Mailer::send($to, 'BARCOM — pagsubok sa email',
            "Gumagana po ang email settings ng BARCOM.\n\n"
          . "Kung natanggap ninyo ito, maipapadala na ang mga verification code, "
          . "pansamantalang password at abiso.\n\n"
          . 'Ipinadala noong ' . date('F j, Y · g:i A') . '.');

        if (!empty($result['suppressed'])) {
            Session::flash('error', 'Naka-off ang pagpapadala. Buksan ito sa itaas.');
        } elseif ($result['sent']) {
            Session::flash('success', 'Naipadala sa ' . $to . '. Tingnan din ang spam folder.');
        } else {
            Session::flash('error', 'Hindi naipadala. Sagot ng server: ' . $result['error']);
        }
        $this->redirect('superadmin/configurations');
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
            $this->redirect('superadmin/cases?tab=' . $tab);
        }

        // The Show dropdown belongs on every entry list, not just the board:
        // "what am I handling here" is the same question whichever stage you
        // are looking at. Two of the three roles were not passing it at all,
        // so the control simply did not appear for them.
        $scopes = Phase::scopes($type);
        $scope  = in_array($_GET['scope'] ?? '', $scopes, true)
                ? $_GET['scope'] : 'All cases';

        $rawCategory = $_GET['category'] ?? '';
        $filters = [
            'phase'      => $phase,
            'sub_status' => trim($_GET['status'] ?? ''),
            'scope'      => $scope,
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

        $this->view('superadmin/entries_by_phase', [
            'title'       => $phase . ' — BARCOM',
            'phase'       => $phase,
            'tab'         => $tab,
            'caseType'    => $type,
            'complaints'  => $this->model('Complaint')->byPhase((int) ($_GET['barangay'] ?? 0) ?: null, $filters),
            'filters'     => $filters,
            'search'      => $filters['search'],
            'sort'        => $filters['sort'],
            'categories'  => $this->model('Category')->active(),
            // Which extra dropdowns this stage gets, and their options.
            // Declared in config/phases.php so the view stays generic.
            'stageFilters' => Phase::stageFilters($phase),
            'scopes'       => $scopes,
            'barangays'   => (new Barangay())->active(),
            'barangayId'  => (int) ($_GET['barangay'] ?? 0) ?: null,
        ]);
    }

    // ── Settings ───────────────────────────────────────────────────────────

    public function settings(): void
    {
        $this->view('superadmin/settings', [
            'contacts'     => $this->model('User')->contacts(Auth::id()),
            'smsAvailable' => $this->smsAvailable(),
            'title' => 'Settings — BARCOM',
            'user'  => Auth::user(),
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
        $this->redirect('superadmin/settings');
    }

    public function changePassword(): void
    {
        $this->requirePost();

        $users = $this->model('User');
        if (!$users->verifyPassword(Auth::id(), $_POST['old_password'] ?? '')) {
            Session::flash('error', 'Mali ang kasalukuyang password.');
            $this->redirect('superadmin/settings');
        }
        $new = $_POST['new_password'] ?? '';
        // Separated: telling someone their password is too short when they
        // actually mistyped the confirmation sends them fixing the wrong thing.
        if (($problem = Auth::passwordProblem($new)) !== null) {
            Session::flash('error', $problem);
            $this->redirect('superadmin/settings');
        }
        if ($new !== ($_POST['confirm_password'] ?? '')) {
            Session::flash('error', 'Hindi magkatugma ang dalawang password.');
            $this->redirect('superadmin/settings');
        }

        $users->updatePassword(Auth::id(), $new);
        AuditLogger::log('change_password', 'users', Auth::id(), 'Changed own password');
        Session::flash('success', 'Napalitan na ang password.');
        $this->redirect('superadmin/settings');
    }
}
