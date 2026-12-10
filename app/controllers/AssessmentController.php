<?php
/**
 * Staff verification of the AI case assessment, and the complaint form.
 *
 * One controller for Staff, Admin and Superadmin rather than three copies:
 * every case is loaded through Complaint::detail(), which already applies the
 * barangay, category and confidentiality rules for whoever is logged in.
 *
 * The resident may open the form for their own case — but only once a staff
 * member has approved it. A draft is never shown outside the barangay.
 */
class AssessmentController extends Controller
{
    private const STAFF = ['employee', 'admin', 'superadmin'];

    /** The case, if this staff member may verify it; otherwise back out. */
    private function staffCase(int $id): array
    {
        $this->requireRole(...self::STAFF);
        $complaints = new Complaint();
        $c = $id ? $complaints->detail($id) : null;
        if (!$c || $complaints->isRestrictedFor($c)) {
            Session::flash('error', 'Wala kayong access sa kasong ito.');
            $this->redirect(Auth::homeRoute());
        }
        return $c;
    }

    private function back(int $id): void
    {
        // Moving a case to a department this account does not cover saves
        // fine but leaves nothing to come back to; say so instead of showing
        // a "no access" page that reads like the save failed.
        if (!(new Complaint())->detail($id)) {
            Session::flash('success', 'Saved. The case now belongs to a department you do not handle, so it has left your list.');
            $this->redirect(Auth::homeRoute());
        }
        $this->redirect(Auth::role() . '/case/' . $id . '#assessment');
    }

    /**
     * Save edits as draft — or, from the Approve pop-up, Validate or
     * Invalidate. Validate approves the form AND moves the case to Validated;
     * Invalidate (a reason is required) marks the form invalidated AND moves
     * the case to Archived · Invalid. The case moves through CaseAction, the
     * same path as the Validate / Invalidate buttons, so the stage rules,
     * timeline and notifications are identical. If the case is past the stage
     * where that is possible, only the form changes.
     */
    public function save(): void
    {
        $this->requirePost();
        $id = (int) ($_POST['complaint_id'] ?? 0);
        $c  = $this->staffCase($id);

        $intent = (string) ($_POST['intent'] ?? 'draft');
        if (in_array($c['form_status'], ['approved', 'invalidated'], true)) {
            Session::flash('error', 'This form has already been decided. Reopen it first to make changes.');
            $this->back($id);
        }

        if ($intent === 'invalidate') {
            $reason = trim((string) ($_POST['invalid_reason'] ?? ''));
            $error  = CaseAssessment::invalidate($id, $_POST, $reason);
            if ($error !== null) {
                Session::flash('error', $error);
                $this->back($id);
            }
            $moved = $this->moveCase($id, 'Invalidate', 'Invalidated through the AI Case Assessment: ' . $reason);
            Session::flash('success', 'Form invalidated.' . ($moved ? ' The case is now Archived · Invalid.' : ''));
            $this->back($id);
        }

        $approve = in_array($intent, ['approve', 'validate'], true);
        $error   = CaseAssessment::save($id, $_POST, $approve);
        if ($error !== null) {
            Session::flash('error', $error);
            $this->back($id);
        }
        if ($approve) {
            $moved = $this->moveCase($id, 'Validate', 'Validated through the AI Case Assessment.');
            Session::flash('success', 'The form has been validated.' . ($moved ? ' The case is now Validated.' : ''));
        } else {
            Session::flash('success', 'Draft saved.');
        }
        $this->back($id);
    }

    /**
     * Move the case with the stage's own Validate / Invalidate action, if this
     * role may do that at the case's current stage. Returns whether it moved.
     */
    private function moveCase(int $id, string $action, string $note): bool
    {
        $c = Database::one("SELECT * FROM complaints WHERE id = ?", [$id]);
        if (!$c) return false;
        $type    = ($c['case_type'] ?? 'complaint') === 'incident' ? 'incident' : 'complaint';
        $actions = Phase::actions($c['phase'], Auth::role(), $type, $c['sub_status'] ?? null);
        if (!isset($actions[$action])) {
            return false;
        }
        try {
            // The case keeps its department and assignee: Validate re-files the
            // case under whatever category_id it is given, so the current one
            // is passed — leaving it out would mean "Uncategorized".
            $r = CaseAction::run($c, Auth::role(), $action, [
                'note'         => $note,
                'complaint_id' => $id,
                'category_id'  => (int) ($c['category_id'] ?? 0),
                'assign_to'    => (int) ($c['assigned_to'] ?? 0),
            ], []);
        } catch (Throwable $e) {
            return false;
        }
        if (!empty($r['ok'])) {
            (new Complaint())->claim($id);
        }
        return !empty($r['ok']);
    }

    /** Ask the AI again (or re-read the keywords) and redraw the draft. */
    public function run(): void
    {
        $this->requirePost();
        $id = (int) ($_POST['complaint_id'] ?? 0);
        $c  = $this->staffCase($id);

        if ($c['form_status'] === 'approved') {
            Session::flash('error', 'This form is already approved. Reopen it first.');
            $this->back($id);
        }

        $engine = ['category_id' => $c['category_id'], 'confidential' => (int) $c['is_confidential']];
        $ai = AiCategorizer::attach($id, (string) $c['narration'], $engine);
        // Re-drafting replaces the previous draft, including staff edits not
        // yet approved — the button says so.
        Database::run("UPDATE complaints SET form_status = 'none' WHERE id = ? AND form_status = 'draft'", [$id]);
        CaseAssessment::draft($id, $ai['assessment'] ?? null);

        Session::flash('success', !empty($ai['assessment'])
            ? 'AI assessment drafted. Review it below before approving.'
            : 'Draft prepared from the case details' . (
                ($ai['status'] ?? '') === 'skipped_vawc' ? ' (VAWC cases are never sent to the AI).'
                : (($ai['status'] ?? '') === 'disabled' ? ' (AI is off).' : ' (the AI did not answer).')));
        $this->back($id);
    }

    public function reopen(): void
    {
        $this->requirePost();
        $id = (int) ($_POST['complaint_id'] ?? 0);
        $this->staffCase($id);
        CaseAssessment::reopen($id);
        Session::flash('success', 'The form is back in draft.');
        $this->back($id);
    }

    /** The complaint form, filled in, ready to print or save as PDF. */
    public function form($id = null): void
    {
        $this->requireLogin();
        $id = (int) $id;

        if (Auth::role() === 'client') {
            $c = Database::one(
                "SELECT c.*, cat.name AS category_name, cat.department AS category_dept,
                        b.name AS barangay_name
                   FROM complaints c
                   LEFT JOIN categories cat ON cat.id = c.category_id
                   LEFT JOIN barangays  b   ON b.id   = c.barangay_id
                  WHERE c.id = ? AND c.complainant_id = ?", [$id, (int) Auth::id()]);
            if (!$c) {
                Session::flash('error', 'Hindi mahanap ang reklamong ito.');
                $this->redirect('client/track');
            }
        } else {
            $c = $this->staffCase($id);
        }

        if ($c['form_status'] === 'none') {
            CaseAssessment::draft($id);
            $c = array_merge($c, Database::one("SELECT * FROM complaints WHERE id = ?", [$id]) ?: []);
        }

        if (Auth::role() === 'client' && $c['form_status'] === 'invalidated') {
            Session::flash('error', 'Na-invalidate ng barangay ang complaint form na ito.');
            $this->redirect('client/complaint/' . $id);
        }

        $a = CaseAssessment::forCase($c);

        // Until staff validate it, the resident gets the PENDING COMPLAINT
        // FORM: exactly what they submitted, with the barangay's section left
        // blank — they print it and bring it to the barangay. The AI's draft
        // and staff's unapproved edits are never shown to them.
        if (Auth::role() === 'client' && $a['status'] !== 'approved') {
            $a['fields']   = CaseAssessment::baseline($c);
            $a['class']    = $a['severity'] = $a['office'] = null;
            $a['in_scope'] = null;            // department left blank too
        }

        $this->view('partials/complaint_form_print', ['c' => $c, 'a' => $a], 'none');
    }

    // ── Generated case forms (Proceeding, Monitoring, Escalation, Resolution) ──

    /** The form, if this staff member may see the case it belongs to. */
    private function staffForm(int $formId): array
    {
        $this->requireRole(...self::STAFF);
        $f = $formId ? CaseForms::find($formId) : null;
        if (!$f) {
            Session::flash('error', 'Form not found.');
            $this->redirect(Auth::homeRoute());
        }
        $this->staffCase((int) $f['complaint_id']);
        return $f;
    }

    private function backToForms(array $f): void
    {
        $this->redirect(Auth::role() . '/case/' . (int) $f['complaint_id'] . '#case-forms');
    }

    public function approveForm(): void
    {
        $this->requirePost();
        $f = $this->staffForm((int) ($_POST['form_id'] ?? 0));
        if ($f['status'] === 'draft') {
            CaseForms::approve($f);
            Session::flash('success', CaseForms::KINDS[$f['kind']] . ' approved. It can now be downloaded as official.');
        }
        $this->backToForms($f);
    }

    public function reopenForm(): void
    {
        $this->requirePost();
        $f = $this->staffForm((int) ($_POST['form_id'] ?? 0));
        CaseForms::reopen($f);
        Session::flash('success', CaseForms::KINDS[$f['kind']] . ' is back in draft.');
        $this->backToForms($f);
    }

    /** /case/sheet/{formId} — the generated form, ready to print or save as PDF. */
    public function sheet($formId = null): void
    {
        $f = $this->staffForm((int) $formId);
        $this->view('partials/case_form_print', [
            'f' => $f,
            'c' => Database::one(
                "SELECT c.*, cat.name AS category_name FROM complaints c
                   LEFT JOIN categories cat ON cat.id = c.category_id WHERE c.id = ?",
                [(int) $f['complaint_id']]),
        ], 'none');
    }
}
