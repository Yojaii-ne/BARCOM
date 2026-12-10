<?php
/**
 * EmployeeController — barangay staff, fourteen screens.
 *
 * Every case read goes through Complaint's visibility clause, so a
 * confidential (VAWC) case only reaches staff holding that desk. Opening one
 * writes an audit row.
 */
class EmployeeController extends Controller
{
    // Preferences and contact numbers work the same for every role.
    use ManagesSettings;

    protected function settingsRoute(): string
    {
        return 'employee/settings';
    }

    public function __construct()
    {
        $this->requireRole('employee');
    }

    // ── Home ───────────────────────────────────────────────────────────────

    public function home(): void
    {
        $complaints = $this->model('Complaint');
        $brgy       = Auth::barangayId();

        $counts = $complaints->statusCounts($brgy);

        // Hearings within two days, which is what the section shows.
        $upcoming = (new Appointment())->upcoming(Auth::barangayId());

        $this->view('employee/home', [
            'upcoming'   => $upcoming,
            'title'        => 'Employee Home — BARCOM',
            'todayLabel'   => todayLabel(),
            'firstName'    => Auth::firstName(),
            'counts'       => $counts,
            'activeTotal'  => array_sum(array_intersect_key($counts, array_flip(Complaint::ACTIVE))),
            // A queue, not a feed: the complaint that has waited longest is
            // the one to deal with, so it leads. Uncategorized ones are
            // Pending like any other and appear here too.
            'urgent'       => $complaints->forBarangay($brgy, [
                                  'status'    => 'Pending',
                                  'sort'      => 'Oldest',
                                  'case_type' => 'complaint',
                              ]),
                        'unread'       => (new Notification())->unreadCount(Auth::id()),
        ]);
    }

    // ── Cases ──────────────────────────────────────────────────────────────

    /**
     * The Cases board: two tabs, Complaints and Incidents. Each shows the
     * three boards from STATUS-ACTION-PROCESS with the status cards that
     * apply to that case type.
     */
    public function cases(): void
    {
        $complaints = $this->model('Complaint');
        $categories = $this->model('Category');
        $brgy       = Auth::barangayId();

        $tab = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type = $tab === 'incidents' ? Workflow::INCIDENT : Workflow::COMPLAINT;

        $scopes = Phase::scopes($type);

        $rawCategory = $_GET['category'] ?? '';
        $filters = [
            'search'    => trim($_GET['q'] ?? ''),
            'scope'     => in_array($_GET['scope'] ?? '', $scopes, true) ? $_GET['scope'] : 'All cases',
            // 'none' is the Uncategorized option, which is not a category id.
            'category'  => $rawCategory === 'none' ? 'none' : (int) $rawCategory,
            'case_type' => $type,
            // The board's entry list is the part people read first, so how it
            // is ordered is their choice rather than a fixed one.
            'sort'      => ($_GET['sort'] ?? '') === 'Oldest' ? 'Oldest' : 'Newest',
        ];

        // Searching opens a dialog rather than a list far below the cards, so
        // the results are gathered here and rendered into it.
        $results = $filters['search'] !== ''
            ? $complaints->forBarangay($brgy, $filters)
            : [];

        $this->view('employee/cases', [
            'title'      => 'Cases Board — BARCOM',
            'tab'        => $tab,
            'caseType'   => $type,
            'counts'     => $complaints->phaseCounts($brgy, $filters),
            'boards'     => Phase::boards($type),
            'recent'     => $complaints->forBarangay($brgy, $filters),
            // Only the categories this member of staff may actually see.
            'categories' => $categories->visibleTo(Auth::id()),
            'hiddenCategories' => $categories->hiddenCountFor(Auth::id()),
            'scopes'     => $scopes,
            'filters'    => $filters,
            'results'    => $results,
        ]);
    }

    /** /employee/cases/status/{Status} */
    /** /employee/cases/status/{Status} — the list behind a board tile. */
    public function entriesByStatus($status = null): void
    {
        $status = urldecode((string) $status);
        $tab    = ($_GET['tab'] ?? 'complaints') === 'incidents' ? 'incidents' : 'complaints';
        $type   = $tab === 'incidents' ? Workflow::INCIDENT : Workflow::COMPLAINT;

        if (!in_array($status, Workflow::statuses($type), true)) {
            $this->redirect('employee/cases?tab=' . $tab);
        }

        $complaints = $this->model('Complaint');
        $categories = $this->model('Category');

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

        $this->view('employee/entries_by_status', [
            'title'      => $status . ' — BARCOM',
            'status'     => $status,
            'tab'        => $tab,
            'caseType'   => $type,
            'complaints' => $complaints->forBarangay(Auth::barangayId(), $filters),
            'filters'    => $filters,
            'search'     => $filters['search'],
            'sort'       => $filters['sort'],
            'categories' => $categories->visibleTo(Auth::id()),
            'scopes'     => $scopes,
        ]);
    }

    /**
     * Live categorization for the incident log.
     *
     * Unlike the resident's preview this returns the category id — the desk
     * officer's Confirm needs it — and the severity, which staff may see.
     */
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

    /** /employee/case/{id} */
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
            $this->redirect('employee/cases');
        }

        // Somebody seeing the case only because their own desk was invited,
        // without the confidential category, must not widen it further.
        if ($complaints->isRestrictedFor($complaint)) {
            Session::flash('error', 'Wala kayong access na magdagdag ng departamento sa kasong ito.');
            $this->redirect('employee/case/' . $id);
        }

        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $note       = trim($_POST['note'] ?? '');

        if (!$complaints->addCollaborator($id, $categoryId, $note)) {
            Session::flash('error', 'Kasama na ang departamentong iyon sa kasong ito.');
            $this->redirect('employee/case/' . $id);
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
        $this->redirect('employee/case/' . $id);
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
            $this->redirect('employee/cases');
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
        $this->redirect('employee/case/' . $id);
    }

    public function caseDetail($id = null): void
    {
        $id = (int) $id;
        $complaints = $this->model('Complaint');

        $complaint = $complaints->detail($id);
        if (!$complaint) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('employee/cases');
        }

        // RA 9262 access must be traceable to a person and a time.
        if ($complaint['is_confidential']) {
            AuditLogger::viewedConfidential($id, $complaint['tracking_no']);
        }

        $type  = ($complaint['case_type'] ?? 'complaint') === 'incident'
                 ? Workflow::INCIDENT : Workflow::COMPLAINT;
        $forms = $this->model('FormRecord');

        $this->view('employee/case_detail', [
            // The Schedule dialog offers these as presiding officials.
            'officials'  => (new User())->officials(Auth::barangayId()),
            'title'        => $complaint['tracking_no'] . ' — BARCOM',
            'complaint'    => $complaint,
            'caseType'     => $type,
            // The phase decides the panel; the view never names one itself.
            'actions'      => Phase::actions($complaint['phase'], 'employee', $type,
                                            $complaint['sub_status'] ?? null),
            // A pending withdrawal is separate work on the same case,
            // so its buttons come from their own list.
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
     * Every case action routes through here. The workflow decides what is
     * legal; this method only carries it out.
     */
    public function act(): void
    {
        $this->requirePost();

        $id     = (int) ($_POST['complaint_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        $complaints = $this->model('Complaint');
        $complaint  = $complaints->detail($id);

        if (!$complaint) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('employee/cases');
        }

        // What the action does is CaseAction's business; this method only
        // decides who may reach it and where they end up afterwards.
        $result = CaseAction::run($complaint, 'employee', $action, $_POST, $_FILES);

        if (!$result['ok']) {
            Session::flash('error', $result['error']);
            $this->redirect('employee/case/' . $id);
        }

        // The person who acted is now handling this case, so it shows under
        // "Assigned to Me" without them having to say so separately.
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
            'back_url' => url('employee/cases/phase/' . Phase::slug($result['from'] ?? $complaint['phase']))
                        . '?tab=' . (($complaint['case_type'] ?? 'complaint') === 'incident'
                                     ? 'incidents' : 'complaints'),
            'view_url' => url('employee/case/' . $id),
        ];

        Session::flash('success', $result['message']);
        $this->redirect('employee/case/' . $id);
    }

    /**
     * Privacy Options. Marking a case private restricts it to the assigned
     * colleague; the Admin and Superadmin can still read it, which is what
     * makes the setting reviewable rather than a way to hide work.
     */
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
        $this->requireRole('employee');

        $complaints = new Complaint();
        $id         = (int) ($_POST['complaint_id'] ?? 0);
        $complaint  = $complaints->findVisible($id);

        if (!$complaint) {
            Session::flash('error', 'Hindi mahanap ang kaso.');
            $this->redirect('employee/cases');
        }

        $to = (int) ($_POST['assign_to'] ?? 0);

        if ($to > 0) {
            $allowed = array_column(
                (new User())->assignableFor($id, (int) $complaint['barangay_id']), 'id');

            if (!in_array($to, array_map('intval', $allowed), true)) {
                Session::flash('error',
                    'Walang access ang staff na iyon sa kategorya ng kasong ito.');
                $this->redirect('employee/case/' . $id);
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
        $this->redirect('employee/case/' . $id);
    }

    public function setPrivacy(): void
    {
        $this->requirePost();

        $id = (int) ($_POST['complaint_id'] ?? 0);
        $complaints = $this->model('Complaint');
        $complaint  = $complaints->detail($id);

        if (!$complaint) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('employee/cases');
        }

        $assignTo = (int) ($_POST['assign_to'] ?? 0) ?: null;
        if ($assignTo) {
            // Only a colleague in the same barangay may be assigned.
            $ok = Database::scalar(
                "SELECT COUNT(*) FROM users WHERE id = ? AND barangay_id = ?
                 AND role IN ('employee','admin') AND is_archived = 0",
                [$assignTo, Auth::barangayId()]
            );
            if (!$ok) {
                Session::flash('error', 'Hindi kabilang sa barangay na ito ang napiling kawani.');
                $this->redirect('employee/case/' . $id);
            }
        }

        $complaints->setPrivacy($id, !empty($_POST['is_private']), $assignTo,
                                trim($_POST['privacy_note'] ?? '') ?: null);

        Session::flash('success', 'Na-update na ang privacy options.');
        $this->redirect('employee/case/' . $id);
    }

    /** Files attached from an action dialog become case evidence. */
    private function storeActionFile(int $complaintId): void
    {
        (new AttachmentStore())->save(
            $complaintId,
            $_FILES['attachments'] ?? null,
            $_POST['attachment_names'] ?? '[]'
        );
    }

    public function processOptions($id = null): void
    {
        $id = (int) $id;
        $complaint = $this->model('Complaint')->detail($id);
        if (!$complaint) {
            $this->redirect('employee/cases');
        }

        $this->view('employee/process_options', [
            'title'     => 'Process Options — BARCOM',
            'complaint' => $complaint,
            'statuses'  => Complaint::STATUSES,
        ]);
    }

    /**
     * The Process Options dialog. One of four outcomes:
     * no action (stay Ongoing), Schedule, Forward, or Resolve.
     */
    public function submitProcess(): void
    {
        $this->requirePost();

        $id     = (int) ($_POST['complaint_id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $note   = trim($_POST['note'] ?? '') ?: null;

        $complaints = $this->model('Complaint');
        $complaint  = $complaints->detail($id);
        if (!$complaint) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect('employee/cases');
        }

        switch ($action) {
            case 'Schedule':
                $date  = $_POST['appointment_date'] ?? '';
                $time  = $_POST['appointment_time'] ?? '';
                $venue = trim($_POST['venue'] ?? '') ?: 'Barangay Hall';
                if (!$date || !$time) {
                    Session::flash('error', 'Kailangan ang petsa at oras ng appointment.');
                    $this->redirect('employee/case/' . $id);
                }
                (new Appointment())->schedule($id, (int) $complaint['barangay_id'], $date, $time, $venue);
                break;

            case 'Forward':
                $agency = trim($_POST['agency'] ?? '');
                if ($agency === '') {
                    Session::flash('error', 'Isulat po ang ipapasahang ahensya.');
                    $this->redirect('employee/case/' . $id);
                }
                $complaints->update($id, ['forwarded_agency' => $agency]);
                $complaints->changeStatus($id, 'Escalated',
                    "Naipasa ang inyong kaso sa {$agency}." . ($note ? ' ' . $note : ''));
                break;

            case 'Resolve':
                $complaints->update($id, ['resolution_note' => $note]);
                $complaints->changeStatus($id, 'Resolved', $note ?: 'Nalutas na ang kaso.');
                break;

            default:
                // No status choice: log the note and keep the case Ongoing.
                if ($complaint['status'] === 'Pending') {
                    $complaints->changeStatus($id, 'Ongoing', $note);
                } elseif ($note) {
                    $complaints->addUpdate($id, 'note', null, null, $note);
                }
        }

        // A note addressed to the complainant puts the ball in their court.
        if (!empty($_POST['needs_client_action'])) {
            $complaints->update($id, [
                'needs_client_action' => 1,
                'client_action_note'  => $note,
            ]);
        }

        $this->notifyComplainant($complaint, $note);

        Session::flash('success', 'Naitala na ang aksyon.');
        $this->redirect('employee/case/' . $id);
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

    public function recategorize(): void
    {
        $this->requirePost();

        $id     = (int) ($_POST['complaint_id'] ?? 0);
        $catId  = (int) ($_POST['category_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        if (!$id || !$catId || $reason === '') {
            Session::flash('error', 'Kailangan ang bagong kategorya at ang dahilan.');
            $this->redirect('employee/case/' . $id);
        }

        $this->model('Complaint')->recategorize($id, $catId, $reason);
        Session::flash('success', 'Nabago na ang kategorya.');
        $this->redirect('employee/case/' . $id);
    }

    // ── Statutory forms ────────────────────────────────────────────────────

    public function idlForm(): void
    {
        $this->view('employee/idl_form', [
            'title'      => 'Incident Log Form — BARCOM',
            'categories' => (new Category())->visibleTo(Auth::id()),
            'statuses'   => Complaint::STATUSES,
        ]);
    }

    public function storeIdl(): void
    {
        $this->requirePost();

        $narrative = trim($_POST['narrative'] ?? '');
        if ($narrative === '') {
            Session::flash('error', 'Kailangan ang salaysay ng insidente.');
            Session::flashInput($_POST);
            $this->redirect('employee/idl');
        }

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
                $this->redirect('employee/idl');
            }
        }

        $forms = new FormRecord();
        $idlId = $forms->storeIdl([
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

        // The same success dialog every action shows: what happened, then
        // Go back to the board or View Update to open the incident that was
        // just logged. A flash message alone left staff hunting for the case
        // they had only just created.
        $newId = $forms->lastComplaintId();
        if ($newId) {
            $_SESSION['update_result'] = [
                'message'  => 'Naitala na ang incident.',
                'headline' => 'You had successfully submitted the incident.',
                'back_url' => url('employee/cases') . '?tab=incidents',
                'view_url' => url('employee/case/' . $newId),
            ];
            $this->redirect('employee/case/' . $newId);
        }

        Session::flash('success', 'Naitala na ang incident.');
        $this->redirect('employee/cases?tab=incidents');
    }

    public function iirForm($complaintId = null): void
    {
        $complaint = $complaintId ? $this->model('Complaint')->detail((int) $complaintId) : null;

        $this->view('employee/iir_form', [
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
            $this->redirect('employee/iir');
        }

        (new FormRecord())->storeIir([
            'complaint_id'     => $complaintId,
            'proceeding_type'  => $_POST['proceeding_type'] ?? 'Mediation',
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
        $this->redirect('employee/case/' . $complaintId);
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

        $this->view('employee/forms', [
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
            $this->redirect('employee/forms');
        }

        $path = UPLOAD_PATH . '/' . $form['file_path'];
        if (!is_file($path)) {
            Session::flash('error', 'Nawawala ang file sa server.');
            $this->redirect('employee/forms');
        }

        $name = preg_replace('/[^\w \.\-]/u', '', $form['title']) ?: 'form.pdf';
        if (!preg_match('/\.pdf$/i', $name)) $name .= '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($path);
        exit;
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

        $this->view('employee/citizens', [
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
                 WHERE ui.status = 'pending' AND u.barangay_id = ?
                 ORDER BY ui.created_at",
                [Auth::barangayId()]
            ),
        ]);
    }

    public function verifyId(): void
    {
        $this->requirePost();

        $idRecordId = (int) ($_POST['id_record_id'] ?? 0);
        $decision   = ($_POST['decision'] ?? '') === 'verified' ? 'verified' : 'rejected';
        $note       = trim($_POST['note'] ?? '') ?: null;

        $record = Database::one("SELECT * FROM user_ids WHERE id = ?", [$idRecordId]);
        if (!$record) $this->redirect('employee/citizens');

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
        $this->redirect('employee/citizens');
    }

    /** The barangay's staff. Employees read; only the Admin manages. */
    public function employees(): void
    {
        $users = $this->model('User');
        $this->view('employee/employees', [
            'title'        => 'Employees — BARCOM',
            'staff'        => $users->staffWithDesks(Auth::barangayId(), !empty($_GET['archived'])),
            'categories'   => (new Category())->active(),
            'showArchived' => !empty($_GET['archived']),
            'barangayName' => (string) Database::scalar("SELECT name FROM barangays WHERE id = ?", [(int) Auth::barangayId()]),
            'canManage'    => false,
        ]);
    }

    /** One staff member's full profile. */
    public function employeeDetail($id = null): void
    {
        $users  = $this->model('User');
        $person = $users->staffProfile((int) $id);

        // Scoped to the barangay: staff look up colleagues, not the city.
        if (!$person || (int) $person['barangay_id'] !== Auth::barangayId()) {
            Session::flash('error', 'Hindi mahanap ang kawaning ito.');
            $this->redirect('employee/employees');
        }

        $this->view('employee/employee_detail', [
            'title'     => trim($person['first_name'] . ' ' . $person['last_name']) . ' — BARCOM',
            'person'    => $person,
            'contacts'  => $users->contacts((int) $id),
            'desks'     => $users->desks((int) $id),
            'canManage' => false,
        ]);
    }


    // ── Dictionary ─────────────────────────────────────────────────────────

    /**
     * Categories — the dictionary, and the three kinds of request that change
     * it. One action for four tabs, because they are four views of one thing.
     */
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

        $this->view('employee/categories', [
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
            'canRequest'    => false,
        ]);
    }

    /** One category, with every word that routes to it. */
    public function categoryDetail($id = null): void
    {
        $categories = $this->model('Category');
        $category   = $categories->find((int) $id);

        if (!$category || !$category['is_active']) {
            Session::flash('error', 'Hindi mahanap ang kategoryang ito.');
            $this->redirect('employee/categories');
        }

        // A confidential category is only readable by a desk that holds it.
        $visible = array_column($categories->visibleTo(Auth::id()), 'id');
        if (!in_array((int) $category['id'], array_map('intval', $visible), true)) {
            Session::flash('error', 'Wala kayong access sa kategoryang ito.');
            $this->redirect('employee/categories');
        }

        $keywords = $categories->keywordsByTier((int) $id);

        $this->view('employee/category_detail', [
            'title'    => $category['name'] . ' — BARCOM',
            'category' => $category,
            'keywords' => $keywords,
            'total'    => array_sum(array_map('count', $keywords)),
        ]);
    }

    /**
     * Staff propose words; only the superadmin promotes them. Nothing here
     * writes to category_keywords.
     */
    public function suggestKeyword(): void
    {
        $this->requirePost();

        $keyword = mb_strtolower(trim($_POST['keyword'] ?? ''));
        $catId   = (int) ($_POST['category_id'] ?? 0);
        $tier    = $_POST['tier'] ?? 'MEDIUM';

        if ($keyword === '' || !$catId || !in_array($tier, ['LOW', 'MEDIUM', 'HIGH'], true)) {
            Session::flash('error', 'Punan po ang kategorya, tier at keyword.');
            $this->redirect('employee/categories');
        }

        Database::run(
            "INSERT INTO keyword_suggestions
                (category_id, tier, keyword, language, rationale, suggested_by, barangay_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$catId, $tier, $keyword, $_POST['language'] ?? 'tl',
             trim($_POST['rationale'] ?? '') ?: null, Auth::id(), Auth::barangayId()]
        );

        Session::flash('success', 'Naipasa na ang mungkahi sa Superadmin.');
        $this->redirect('employee/categories');
    }

    // ── Comms ──────────────────────────────────────────────────────────────

    public function alerts(): void
    {
        $this->view('employee/alerts', [
            'title'         => 'Alerts — BARCOM',
            'notifications' => (new Notification())->forUser(Auth::id()),
            'unread'        => (new Notification())->unreadCount(Auth::id()),
        ]);
    }

    public function markAllRead(): void
    {
        $this->requirePost();
        (new Notification())->markAllRead(Auth::id());
        $this->redirect('employee/alerts');
    }

    public function bulletin(): void
    {
        $this->view('employee/bulletin', [
            'title' => 'Bulletin — BARCOM',
            'posts' => (new Bulletin())->feed(Auth::barangayId(), !empty($_GET['archived'])),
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
            $this->redirect('employee/bulletin');
        }

        (new Bulletin())->publish([
            'barangay_id' => Auth::barangayId(),
            'post_type'   => $_POST['post_type'] ?? 'Announcement',
            'title'       => $title,
            'body'        => $body,
            'is_pinned'   => !empty($_POST['is_pinned']),
        ]);

        Session::flash('success', 'Nailathala na ang post.');
        $this->redirect('employee/bulletin');
    }

    public function suggestions(): void
    {
        $this->view('employee/suggestions', [
            'title'       => 'Suggestions — BARCOM',
            'suggestions' => Database::all(
                "SELECT * FROM suggestions WHERE raised_by = ? ORDER BY created_at DESC", [Auth::id()]
            ),
        ]);
    }

    public function submitSuggestion(): void
    {
        $this->requirePost();

        $subject = trim($_POST['subject'] ?? '');
        $body    = trim($_POST['body'] ?? '');
        if ($subject === '' || $body === '') {
            Session::flash('error', 'Kailangan ang paksa at nilalaman.');
            $this->redirect('employee/suggestions');
        }

        Database::run(
            "INSERT INTO suggestions (barangay_id, raised_by, subject, body) VALUES (?, ?, ?, ?)",
            [Auth::barangayId(), Auth::id(), $subject, $body]
        );

        Session::flash('success', 'Naipasa na ang inyong mungkahi.');
        $this->redirect('employee/suggestions');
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
            $this->redirect('employee/cases');
        }

        $case = $this->model('Complaint')->detail((int) $iir['complaint_id']);
        if (!$case) {
            Session::flash('error', 'Wala kayong access sa ulat na ito.');
            $this->redirect('employee/cases');
        }

        if ($case['is_confidential']) {
            AuditLogger::viewedConfidential((int) $case['id'], $case['tracking_no']);
        }

        $this->view('employee/iir_detail', [
            'title'   => 'IIR — ' . $iir['tracking_no'],
            'iir'     => $iir,
            'backUrl' => url('employee/case/' . $iir['complaint_id']),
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
            $this->redirect('employee/citizens');
        }

        $tab = in_array($_GET['tab'] ?? '', ['complainants','respondents'], true)
             ? $_GET['tab'] : 'complainants';

        $this->view('employee/person_detail', [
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
            $this->redirect('employee/citizens/person/' . $id . '?tab=' . $tab);
        }

        Session::flash('success', 'Na-update na ang talaan.');
        $this->redirect('employee/citizens/person/' . $id . '?tab=' . $tab);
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
            $this->redirect('employee/citizens');
        }

        Session::flash('success', $archived ? 'Na-archive na ang talaan.' : 'Naibalik na ang talaan.');
        $this->redirect('employee/citizens/person/' . $id . '?tab=' . $tab);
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
            $this->redirect('employee/citizens?tab=clients');
        }

        $complaints = Database::all(
            "SELECT c.id, c.tracking_no, c.status, c.created_at, cat.name AS category_name
             FROM complaints c LEFT JOIN categories cat ON cat.id = c.category_id
             WHERE c.complainant_id = ? ORDER BY c.created_at DESC LIMIT 50",
            [(int) $id]
        );

        $this->view('employee/client_detail', [
            'title'          => trim($person['first_name'] . ' ' . $person['last_name']) . ' — BARCOM',
            'person'         => $person,
            'contacts'       => $users->contacts((int) $id),
            'idRecord'       => Database::one(
                "SELECT * FROM user_ids WHERE user_id = ? ORDER BY created_at DESC LIMIT 1", [(int) $id]),
            'complaints'     => $complaints,
            'complaintCount' => count($complaints),
            'canVerify'      => false,
            'backState'      => in_array($_GET['state'] ?? '', ['all','none','pending','verified'], true)
                                ? $_GET['state'] : 'all',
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
            $this->redirect('employee/cases');
        }

        if (!$this->model('Complaint')->detail((int) $appt['complaint_id'])) {
            Session::flash('error', 'Wala kayong access sa appointment na ito.');
            $this->redirect('employee/cases');
        }

        $this->view('employee/appointment_detail', [
            'title'   => 'Appointment — ' . $appt['tracking_no'],
            'appt'    => $appt,
            'backUrl' => url('employee/case/' . $appt['complaint_id']),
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
        $this->requireRole('employee');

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

        $this->view('employee/analytics', [
            'title'      => 'Analytics — BARCOM',
            'tier'       => 'employee',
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
            $this->redirect('employee/cases?tab=' . $tab);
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

        $this->view('employee/entries_by_phase', [
            'title'       => $phase . ' — BARCOM',
            'phase'       => $phase,
            'tab'         => $tab,
            'caseType'    => $type,
            'complaints'  => $this->model('Complaint')->byPhase(Auth::barangayId(), $filters),
            'filters'     => $filters,
            'search'      => $filters['search'],
            'sort'        => $filters['sort'],
            'categories'  => $this->model('Category')->visibleTo(Auth::id()),
            // Which extra dropdowns this stage gets, and their options.
            // Declared in config/phases.php so the view stays generic.
            'stageFilters' => Phase::stageFilters($phase),
            'scopes'       => $scopes,
        ]);
    }

    // ── Settings ───────────────────────────────────────────────────────────

    public function settings(): void
    {
        $this->view('employee/settings', [
            'contacts'     => $this->model('User')->contacts(Auth::id()),
            'smsAvailable' => $this->smsAvailable(),
            'title' => 'Settings — BARCOM',
            'user'  => Auth::user(),
            'desks' => Database::all(
                "SELECT c.* FROM employee_categories ec
                 JOIN categories c ON c.id = ec.category_id
                 WHERE ec.user_id = ? ORDER BY c.sort_order", [Auth::id()]
            ),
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
        $this->redirect('employee/settings');
    }

    public function changePassword(): void
    {
        $this->requirePost();

        $users = $this->model('User');
        if (!$users->verifyPassword(Auth::id(), $_POST['old_password'] ?? '')) {
            Session::flash('error', 'Mali ang kasalukuyang password.');
            $this->redirect('employee/settings');
        }
        $new = $_POST['new_password'] ?? '';
        // Separated: telling someone their password is too short when they
        // actually mistyped the confirmation sends them fixing the wrong thing.
        if (($problem = Auth::passwordProblem($new)) !== null) {
            Session::flash('error', $problem);
            $this->redirect('employee/settings');
        }
        if ($new !== ($_POST['confirm_password'] ?? '')) {
            Session::flash('error', 'Hindi magkatugma ang dalawang password.');
            $this->redirect('employee/settings');
        }

        $users->updatePassword(Auth::id(), $new);
        AuditLogger::log('change_password', 'users', Auth::id(), 'Changed own password');
        Session::flash('success', 'Napalitan na ang password.');
        $this->redirect('employee/settings');
    }
}
