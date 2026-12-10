<?php
/**
 * CaseAction — carries out what the phase model permits.
 *
 * The action panel has been reading `Phase::actions()` for a while, but every
 * controller's `act()` still validated against `Workflow` and the old status
 * column. Pressing Validate, Proceed, Monitor or Dispose therefore found no
 * matching rule and failed. This class closes that gap.
 *
 * One class rather than a copy in each of the three staff controllers: they
 * post identical fields, and three implementations would disagree within a
 * week. Each controller keeps its own redirect target and its own access
 * check — those genuinely differ — and hands everything else to `run()`.
 *
 * Nothing here names a phase. What an action does, and where it goes, comes
 * from config/phases.php via the Phase helper.
 */
class CaseAction
{
    /**
     * @return array{ok: bool, error: ?string, message: ?string}
     */
    public static function run(array $complaint, string $role, string $action, array $post, array $files): array
    {
        $type  = ($complaint['case_type'] ?? 'complaint') === 'incident' ? 'incident' : 'complaint';
        $phase = $complaint['phase'] ?? 'Pending';
        $sub   = $complaint['sub_status'] ?? null;
        $note  = trim($post['note'] ?? '');

        $model = new Complaint();
        $needs = null;

        $actions = Phase::actions($phase, $role, $type, $sub);
        $def     = $actions[$action] ?? null;

        // "Choose an action" is a fork, not a destination. Undo, Redo and
        // Reopen all end somewhere the staff member picks, so the action that
        // was pressed hands over to the one that was chosen — which already
        // has a modal asking the right questions and a handler that knows
        // where it goes. Without this the fork's own 'choose' placeholder
        // would be written to the database as if it were a stage.
        if ($def !== null && ($def['to'] ?? '') === 'choose') {
            $picked = $post['choice'] ?? '';

            // Looked up in the canonical list rather than in this stage's
            // buttons: the actions a fork offers belong to other stages —
            // Monitor is a Monitoring button, Proceed a Validated one — so
            // the current stage has no definition for them.
            $allowed = $def['choices'] ?? [];
            $chosen  = in_array($picked, $allowed, true) ? Phase::chosenAction($picked) : null;

            if ($chosen === null) {
                return self::fail('Pumili po ng aksyon para sa kasong ito.');
            }

            // The fork is what the timeline records, so the history says the
            // staff member undid something rather than merely monitored it.
            $post['undo_verb'] = self::verb($action);
            $action = $picked;
            $def    = $chosen;
            $needs  = $def['needs'] ?? null;
        }

        if ($def === null) {
            return self::fail("Hindi pinapayagan ang \"{$action}\" habang nasa {$phase} ang kaso.");
        }

        // What the dialog promised to collect must actually have arrived.
        // The browser checks this too, but a form can be posted without it.
        $needs = $needs ?? ($def['needs'] ?? null);
        if ($needs === 'input' && !self::hasAnyInput($post, $files)) {
            return self::fail('Kailangan ng kahit isa: note, larawan, o file.');
        }
        if ($needs === 'ps' && trim($post['ps_date'] ?? '') === '') {
            return self::fail('Kailangang punan ang Proceeding Sheet Form bago maisumite.');
        }
        if (($def['note'] ?? 'none') === 'required' && $note === '') {
            return self::fail('Kailangan ang note para sa aksyong ito.');
        }

        $kind = $def['modal'] ?? 'basic';

        // Carried so the attachment saver knows which document names are
        // legitimate for this action. Set here, where the action is known for
        // certain, rather than trusted from the form.
        $post['__action'] = $action;

        $result = match ($kind) {
            'raise'    => self::withCategory($model, $complaint, $def, $action, $post, $files, $note, false),
            'validate' => self::withCategory($model, $complaint, $def, $action, $post, $files, $note, true),
            'monitor'  => self::monitor($model, $complaint, $def, $action, $post, $files, $note),
            'proceed'  => self::proceed($model, $complaint, $def, $action, $post, $files, $note),
            'complete' => self::complete($model, $complaint, $def, $action, $post, $files, $note),
            'restate'  => self::restate($model, $complaint, $def, $action, $post, $files, $note),
            default    => self::basic($model, $complaint, $def, $action, $post, $files, $note),
        };

        // Tell the other staff involved.
        //
        // Here rather than in each handler: every action passes through this
        // one point, and a rule written once cannot be forgotten by the next
        // action somebody adds. Only on success — a refused action is not news.
        //
        // "Involved" reaches the people assignment alone misses: whoever
        // validated the case weeks ago, whoever raised it to the Admin, and
        // any desk brought in to collaborate. The person who pressed the
        // button is never told about their own action.
        if (!empty($result['ok'])) {
            // The form this Submit produces — Proceeding Sheet, Monitoring
            // Sheet, Escalation or Resolution Form — saved as a DRAFT for an
            // authorised staff member to approve. Never fails the action.
            try {
                CaseForms::capture($complaint, $action, $kind, $post, $model->lastUpdateId());
            } catch (Throwable $e) {
            }

            try {
                (new Notification())->pushToInvolved(
                    (int) $complaint['id'],
                    'case_update',
                    self::verb($action) . ' — ' . $complaint['tracking_no'],
                    trim(($note !== '' ? $note . ' ' : '')
                         . '(' . ($result['from'] ?? $phase) . ' → ' . ($result['to'] ?? $phase) . ')')
                );
            } catch (Throwable $e) {
                // An alert is never worth failing a recorded action over.
            }
        }

        return $result;
    }

    /**
     * Where an action sends the case.
     *
     * Most actions name their stage outright. Two do not: `state` defers to
     * the Proceeding Sheet's "State As", and `same` keeps the stage and moves
     * only the sub-status.
     *
     * @return array{phase: string, sub: ?string}
     */
    private static function destination(array $complaint, array $def, array $post): array
    {
        $to = $def['to'] ?? 'same';

        if ($to === 'state') {
            $modal  = ($def['modal'] ?? 'proceed') === 'complete' ? 'complete' : 'proceed';
            $first  = Phase::stateAsChoices($modal)[0] ?? '';
            $choice = Phase::stateAs($post['state_as'] ?? '', $modal)
                   ?? Phase::stateAs($first, $modal);
            return ['phase' => $choice['to'], 'sub' => $choice['sub'], 'self' => !empty($choice['self_approved'])];
        }

        if ($to === 'same') {
            return [
                'phase' => $complaint['phase'],
                // A `sub` of null on a 'same' move means "leave it alone",
                // not "clear it" — Edit must not silently reset a sub-status.
                'sub'   => $def['sub'] ?? $complaint['sub_status'],
            ];
        }

        return ['phase' => $to, 'sub' => $def['sub'] ?? null];
    }

    /** The verb the timeline records, chosen from the button that was pressed. */
    private static function verb(string $action, array $post = []): string
    {
        // A chosen action carried out through Undo is still an undo: that is
        // what the staff member did, and the timeline should say so.
        if (!empty($post['undo_verb'])) {
            return $post['undo_verb'];
        }

        return match ($action) {
            'Validate'   => 'validate',
            'Raise'      => 'raise',
            'Undo'       => 'undo',
            'Redo'       => 'redo',
            'Complete'   => 'complete',
            'Discard'    => 'dispose',
            'Edit'       => 'edit',
            'Intervene'  => 'intervene',
            'Monitor'    => 'monitor',
            'Proceed',
            'Reschedule' => 'proceed',
            'Confirm'    => 'approve',
            'Reopen'     => 'reopen',
            'Respond',
            'Dismiss',
            'Reject'     => 'withdraw_decision',
            default      => 'phase_change',
        };
    }

    /**
     * The plain dialogs: a note, some files, and a move.
     *
     * Invalidate, Respond, Discard, Undo, Intervene, Return, Confirm, Archive
     * and Dismiss all land here. What separates them is where they go and
     * what verdict they carry, both of which the config already states.
     */
    private static function basic(Complaint $model, array $complaint, array $def,
                                  string $action, array $post, array $files, string $note): array
    {
        $id   = (int) $complaint['id'];
        $dest = self::destination($complaint, $def, $post);

        // A verdict travels with the case into Approving, so the Admin
        // approves the decision that was actually made rather than one
        // re-derived later from the stage it happens to be sitting in.
        if (!empty($def['verdict'])) {
            $model->update($id, ['pending_verdict' => $def['verdict']]);
        }

        // Confirming an approval is what turns the pending verdict into the
        // case's outcome. Read from the case, never asked for twice.
        //
        // A completed case now goes straight to the archive, carrying that
        // outcome as its sub-status, so the archive records WHAT happened and
        // not merely that the case ended.
        //
        // Only when the destination does not already name one: Invalidate and
        // Cancel also archive a case, and they bring their own reason. Those
        // never had a verdict to confirm, and demanding one would have
        // blocked them outright.
        if ($dest['phase'] === 'Archived' && ($dest['sub'] ?? null) === null) {
            $verdict = $complaint['pending_verdict'] ?? null;
            if (!$verdict) {
                return self::fail('Walang nakatalang pasya sa kasong ito. Ibalik po ito sa staff.');
            }
            $dest['sub'] = $verdict;
            $model->update($id, ['pending_verdict' => null, 'disposed_at' => date('Y-m-d H:i:s')]);
        }

        $model->changePhase($id, $dest['phase'], $dest['sub'], $note ?: null, null,
                            self::verb($action, $post), null, null,
                            $action . ' by ' . self::actorName());

        self::storeInputs($id, $model->lastUpdateId(), $post, $files);

        return self::ok('Naitala na ang aksyon.', $complaint['phase'], $dest['phase']);
    }

    /**
     * Raise and Validate — a move that may also re-file the case.
     *
     * Both carry a category, and Validate also carries an assignee. Changing
     * either is part of the same action rather than a separate one, so it
     * produces one timeline entry: splitting it put two lines a second apart
     * on the resident's timeline saying the same thing had happened.
     */
    private static function withCategory(Complaint $model, array $complaint, array $def,
                                         string $action, array $post, array $files,
                                         string $note, bool $withAssign): array
    {
        $id     = (int) $complaint['id'];
        $dest   = self::destination($complaint, $def, $post);
        $catId  = (int) ($post['category_id'] ?? 0);
        $oldCat = (int) ($complaint['category_id'] ?? 0);
        $assign = (int) ($post['assign_to'] ?? 0);

        $movedCat    = $catId !== $oldCat;
        $movedAssign = $withAssign && $assign > 0 && $assign !== (int) ($complaint['assigned_to'] ?? 0);

        // Read before anything moves, so the headline describes what was true
        // at the moment of the action rather than what a renamed category
        // says next year.
        $fromCat = $oldCat ? Database::scalar("SELECT name FROM categories WHERE id = ?", [$oldCat]) : 'Uncategorized';
        $toCat   = $catId  ? Database::scalar("SELECT name FROM categories WHERE id = ?", [$catId])  : 'Uncategorized';

        if ($movedCat && $catId > 0 && $toCat === null) {
            return self::fail('Hindi mahanap ang kategoryang iyon.');
        }

        if ($movedCat) {
            $model->update($id, ['category_id' => $catId ?: null]);
            // Raise and Validate re-file the case; the category table follows.
            $model->syncPrimaryCategory($id);
        }
        if ($movedAssign) {
            $model->update($id, ['assigned_to' => $assign]);
        }

        // The case type, chosen under the category (before Validation only).
        $oldType = trim((string) ($complaint['case_class'] ?? ''));
        $newType = array_key_exists('case_class', $post)
            ? CaseAssessment::setTypeFromAction($id, (string) $post['case_class'])
            : null;

        $headline = $action . ' by ' . self::actorName();
        if ($movedCat) {
            $headline = $action . ' and Recategorized by ' . self::actorName()
                      . ' from ' . $fromCat . ' to ' . $toCat;
        }
        if ($movedAssign) {
            $headline .= ', assigned to ' . self::userName($assign);
        }
        if ($newType !== null && $newType !== '' && strcasecmp($newType, $oldType) !== 0) {
            $headline .= ', case type set to ' . $newType;
        }

        $model->changePhase($id, $dest['phase'], $dest['sub'], $note ?: null, null,
                            self::verb($action, $post), null, null, $headline);

        self::storeInputs($id, $model->lastUpdateId(), $post, $files);

        return self::ok('Naitala na ang aksyon.', $complaint['phase'], $dest['phase']);
    }

    /**
     * Monitor — records the Monitoring Sheet and whatever came with it.
     *
     * The sheet is staff-only; the note and the attachments beside it are the
     * resident's. That split is the whole reason the sheet is a form rather
     * than a long note: internal findings and recommendations stay internal
     * without anybody having to remember to mark them so.
     */
    private static function monitor(Complaint $model, array $complaint, array $def,
                                    string $action, array $post, array $files, string $note): array
    {
        $id   = (int) $complaint['id'];
        $dest = self::destination($complaint, $def, $post);

        $forms   = new FormRecord();
        $sheetId = $forms->storeMonitoringSheet($id, $post);

        $summary = 'Monitoring update by ' . self::actorName();
        if ($sheetId) {
            $rec = $forms->findIir($sheetId);
            $summary = 'Monitoring Sheet — ' . $rec['proceeding_type'] . ', '
                     . date('F j, Y', strtotime($rec['date_conducted']))
                     . ' by ' . self::actorName();
        }

        $model->changePhase($id, $dest['phase'], $dest['sub'], $note ?: null, null,
                            self::verb($action, $post), $sheetId ? 'iir' : null, $sheetId, $summary);

        self::storeInputs($id, $model->lastUpdateId(), $post, $files);

        return self::ok('Naitala na ang monitoring update.', $complaint['phase'], $dest['phase']);
    }

    /**
     * Proceed and Reschedule — files a Proceeding Sheet and arranges the date.
     *
     * Where the case lands is the sheet's own "State As": an arrangement
     * still needing somebody's signature goes to Scheduling, one already
     * agreed goes straight to Proceedings.
     */
    private static function proceed(Complaint $model, array $complaint, array $def,
                                    string $action, array $post, array $files, string $note): array
    {
        $id   = (int) $complaint['id'];
        $dest = self::destination($complaint, $def, $post);

        $sheet = new ProceedingSheet();
        $ps    = $sheet->store($id, (int) $complaint['barangay_id'], $post);

        if ($ps === null) {
            return self::fail('Kailangang punan ang Proceeding Sheet Form bago maisumite.');
        }

        $headline = ($action === 'Reschedule' ? 'Rescheduled' : 'Proceeding arranged')
                  . ' — ' . $ps['proceeding_type'] . ', '
                  . date('F j, Y', strtotime($ps['scheduled_date']))
                  . ' by ' . self::actorName();

        $model->changePhase($id, $dest['phase'], $dest['sub'], $note ?: null, null,
                            self::verb($action, $post), 'proceeding_sheet', $ps['id'], $headline);

        self::storeInputs($id, $model->lastUpdateId(), $post, $files);

        return self::ok('Naitala na ang proceeding.', $complaint['phase'], $dest['phase']);
    }

    /**
     * Complete — the case was worked through and reached a verdict.
     *
     * Only Resolved and Escalated are offered: Discarded and Dismissed
     * describe cases that ended some other way and have their own buttons, so
     * offering all four here would let staff record an outcome the case never
     * actually had.
     */
    private static function complete(Complaint $model, array $complaint, array $def,
                                     string $action, array $post, array $files, string $note): array
    {
        $id      = (int) $complaint['id'];
        $choice  = $post['dispose_as'] ?? '';
        $options = Phase::disposeAs();

        if (!isset($options[$choice])) {
            return self::fail('Pumili po ng uri ng disposition.');
        }

        if (!empty($options[$choice]['needs_agency'])) {
            $offices = self::nameList($post['agency'] ?? []);
            if (!$offices) {
                return self::fail('Kailangan ang tanggapan ng lungsod para sa escalation.');
            }
            // Office and contact are kept in one field rather than adding a
            // column for a second string: both are free text naming where the
            // case went, and splitting them buys nothing the reader notices.
            $staff = self::nameList($post['agency_staff'] ?? []);
            $model->update($id, [
                'forwarded_agency' => implode(', ', $offices)
                                    . ($staff ? ' — ' . implode(', ', $staff) : ''),
            ]);
        }

        // 'State As' decides whether the Admin still has to agree. Read
        // through the config rather than compared here, so the two options
        // stay defined in one place.
        $state = $post['state_as'] ?? 'For Approval';
        $rule  = Phase::stateAs($state, 'complete') ?? Phase::stateAs('For Approval', 'complete');
        $self  = !empty($rule['self_approved']);

        // Some verdicts are not the staff member's to conclude. Refused
        // rather than quietly downgraded to For Approval: somebody who chose
        // Approved should be told the case still needs the Admin, not left
        // believing it is finished.
        if ($self && !empty($options[$choice]['requires_admin'])) {
            return self::fail(
                "Ang {$choice} ay kailangang aprubahan ng Admin. Piliin po ang For Approval.");
        }

        $model->update($id, [
            // Cleared when staff conclude it themselves: there is nothing
            // left pending, and leaving the verdict here would make the case
            // look like it were still waiting on somebody.
            'pending_verdict'  => $self ? null : $choice,
            'disposition_type' => $choice === 'Escalated' ? 'Escalate' : 'Resolve',
            'disposed_at'      => date('Y-m-d H:i:s'),
        ]);

        $headline = $self
            ? $choice . ' — concluded and self-approved by ' . self::actorName()
            : $choice . ' by ' . self::actorName() . ', awaiting approval';

        $model->changePhase($id, $rule['to'], $self ? $choice : $rule['sub'], $note ?: null, null,
                            self::verb($action, $post), null, null, $headline);

        self::storeInputs($id, $model->lastUpdateId(), $post, $files);

        return self::ok(
            $self ? 'Naitala at naaprubahan na ang disposition.'
                  : 'Naitala na ang disposition. Hinihintay ang pag-apruba.',
            $complaint['phase'], $rule['to']);
    }

    /**
     * Reject and Confirm, on a reschedule request.
     *
     * Both answer the resident and both re-state where the appointment
     * stands; they differ in what the answer was, which is the note and the
     * timeline verb rather than the destination.
     */
    private static function restate(Complaint $model, array $complaint, array $def,
                                    string $action, array $post, array $files, string $note): array
    {
        $id   = (int) $complaint['id'];
        $dest = self::destination($complaint, $def, $post);

        // The appointment stops waiting on an answer either way.
        Database::run(
            "UPDATE appointments SET status = ?
              WHERE complaint_id = ? AND status = 'Reschedule Requested'",
            [$action === 'Confirm' ? 'Rescheduled' : 'Scheduled', $id]
        );

        $headline = ($action === 'Confirm'
                    ? 'Reschedule request confirmed by '
                    : 'Reschedule request rejected by ') . self::actorName();

        $model->changePhase($id, $dest['phase'], $dest['sub'], $note ?: null, null,
                            self::verb($action, $post), null, null, $headline);

        self::storeInputs($id, $model->lastUpdateId(), $post, $files);

        return self::ok('Naitala na ang tugon.', $complaint['phase'], $dest['phase']);
    }

    /** Repeatable name inputs, blanks dropped. @return string[] */
    private static function nameList(mixed $raw): array
    {
        if (!is_array($raw)) $raw = $raw === null ? [] : [$raw];
        return array_values(array_unique(array_filter(array_map(
            static fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n)), $raw))));
    }

    /**
     * Has anything at all been supplied?
     *
     * The dialogs that record an observation refuse an empty submission. An
     * entry with no note, no file and nothing chosen puts a line on the
     * resident's timeline saying that nothing happened, which is worse than
     * no line at all.
     */
    private static function hasAnyInput(array $post, array $files): bool
    {
        return trim($post['note'] ?? '') !== ''
            || !empty($files['attachments']['name'][0]);
    }

    /**
     * Validate — and, on the same form, re-categorise and reassign.
     *
     * One action, so one timeline entry. Splitting it produced two lines a
     * second apart saying the same thing had happened, and the resident could
     * not tell whether their case had been validated once or twice.
     */
    // ── Shared storage ────────────────────────────────────────────────────

    /**
     * Save the extra notes and the attachments against one timeline entry.
     *
     * Both are optional and both are per-audience, which is why they are
     * written here rather than by the caller: an action that forgot one of
     * them would silently lose what the staff member typed.
     */
    private static function storeInputs(int $complaintId, ?int $updateId,
                                        array $post, array $files): void
    {
        // Everything staff attach is the resident's to see. The audience
        // selector that used to sit on each note is gone: it asked the same
        // question on every note and the answer was almost always the same,
        // and the one genuine exception — the Monitoring Sheet's internal
        // findings — is withheld by being a form rather than by a switch
        // somebody has to remember to set.
        // The department and document name chosen in the dialog. The name is
        // checked against what this action is actually allowed to produce, so
        // a tampered POST cannot file a "Resolution Form" against an
        // Invalidate — the gallery and the entry-list summary both read these
        // labels as fact.
        $action  = (string) ($post['__action'] ?? '');
        $docName = trim((string) ($post['attach_doc_name'] ?? ''));

        if ($action !== '' && !DocumentTypes::isValid($action, $docName)) {
            $docName = '';
        }

        $deptId = (int) ($post['attach_department_id'] ?? 0);

        // 1 to 10, or nothing. Anything else is somebody editing the form.
        $page = (int) ($post['attach_page_number'] ?? 0);
        $page = ($page >= 1 && $page <= 10) ? $page : null;

        (new AttachmentStore())->save(
            $complaintId,
            $files['attachments'] ?? null,
            $post['attachment_names'] ?? '[]',
            $updateId,
            true,
            $deptId > 0 ? $deptId : null,
            $docName !== '' ? $docName : null,
            $page
        );
    }

    /** The person acting, for a headline that names them. */
    private static function actorName(): string
    {
        return self::userName((int) Auth::id()) ?: 'staff';
    }

    private static function userName(int $id): string
    {
        if ($id <= 0) return '';
        return (string) Database::scalar(
            "SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$id]);
    }

    // ── Result helpers ────────────────────────────────────────────────────

    private static function ok(string $message, ?string $from = null, ?string $to = null): array
    {
        return [
            'ok'      => true,
            'error'   => null,
            'message' => $message,
            // The success dialog offers "Go back" to where the case was and
            // "View Update" to where it now is. Only this class knows both.
            'from'    => $from,
            'to'      => $to,
        ];
    }

    private static function fail(string $error): array
    {
        return ['ok' => false, 'error' => $error, 'message' => null,
                'from' => null, 'to' => null];
    }
}
