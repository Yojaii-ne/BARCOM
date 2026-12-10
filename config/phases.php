<?php
/**
 * BARCOM — the stage model.
 *
 * Eleven stages for complaints, nine for incidents, grouped onto three boards
 * that follow a case from arrival to filing:
 *
 *   Validation   is this real, and what is it?
 *   Progression  a proceeding is being arranged, held, or followed up.
 *   Disposition  it is ending, or it has ended.
 *
 * Four rules the rest of the system depends on:
 *
 *   Scheduling, Proceedings and Monitoring alternate. A case with three
 *   hearings does not need three stages. The proof a proceeding happened is
 *   its recorded result, and Monitoring is the checkpoint where staff decide
 *   whether another is needed or the case is ready to be disposed of.
 *
 *   Withdrawal is a stage, not a flag. A resident may only withdraw after
 *   validation; before that the verb is Cancel, which voids the complaint
 *   outright. A withdrawal is a request, so the case waits in Withdrawal for
 *   staff to confirm it — and is then approved like any other disposition,
 *   because "every disposition is approved by the Admin" is easier to defend
 *   as a rule with no exceptions.
 *
 *   Disposed and Archived are both terminal, and differ in temperature.
 *   Disposed is recently concluded and can still be reopened; Archived is
 *   cold storage, reached automatically after a period of inactivity. Nothing
 *   is ever deleted: a barangay complaint record is the only proof a dispute
 *   was handled.
 *
 *   Incidents start at Under Review and cannot be withdrawn. Staff create
 *   them having already identified what happened, so nothing is Pending; and
 *   a staff-created incident has no complainant who could withdraw it.
 *
 * Every button any role can press is declared here and nowhere else.
 * Controllers ask this class what is allowed; they never name a stage inline.
 */

return [

    // ── Boards ────────────────────────────────────────────────────────────
    //
    // Rendered as stacked rows rather than side-by-side columns: three
    // columns of four cards are cramped on a projector and collapse badly on
    // a phone, while rows keep the Validation → Progression → Disposition
    // reading order intact at every width.
    'boards' => [
        'complaint' => [
            'Validation'  => ['Pending', 'Under Review', 'Intervention', 'Validated'],
            'Progression' => ['Scheduling', 'Proceedings', 'Monitoring'],
            'Completion'  => ['Withdrawal', 'Approving', 'Archived'],
        ],
        // No Pending: staff log an incident having already identified it.
        // No Withdrawal: there is no complainant to withdraw it.
        'incident' => [
            'Validation'  => ['Under Review', 'Intervention', 'Validated'],
            'Progression' => ['Scheduling', 'Proceedings', 'Monitoring'],
            'Completion'  => ['Approving', 'Archived'],
        ],
    ],

    /**
     * How each board is tinted, and what it is for.
     *
     * The tint is a wash behind the cards, not a fill — a saturated band
     * would fight the cards sitting on it and the dark green the rest of the
     * system is built from.
     */
    'board_meta' => [
        'Validation'  => ['tint' => 'sand',
                          'note' => 'Deciding whether the case is real, and what it is.'],
        'Progression' => ['tint' => 'slate',
                          'note' => 'A proceeding is being arranged, held, or followed up.'],
        'Completion'  => ['tint' => 'sage',
                          'note' => 'The case is ending, or has ended.'],
    ],

    // ── Stage appearance ──────────────────────────────────────────────────
    //
    // Colour encodes urgency, not category, so the board can be read at a
    // glance and still survives being photocopied in black and white:
    //
    //   teal   moving normally through Validation
    //   green  moving normally through Progression — a proceeding is in hand
    //   amber  somebody must act before this case can move
    //   red    the resident has pulled out
    //   slate  concluded, still reopenable
    //   grey   filed away
    //
    // Colour is never the only signal: every card also carries its
    // sub-state breakdown as text.
    'stage_tones' => [
        'Pending'      => 'teal',
        'Under Review' => 'teal',
        'Intervention' => 'amber',
        'Validated'    => 'teal',
        // Green rather than teal: the Progression cards are a different kind
        // of "normal" from the Validation ones, and telling the two apart at
        // a glance is most of what the board is for.
        'Scheduling'   => 'green',
        'Proceedings'  => 'green',
        'Monitoring'   => 'green',
        'Withdrawal'   => 'red',
        'Approving'    => 'amber',
        'Archived'     => 'grey',
    ],

    // ── Sub-statuses ──────────────────────────────────────────────────────
    // What a case can be doing inside a stage. A stage absent from this list
    // has no sub-states, and its sub_status column stays NULL.
    'sub_statuses' => [
        'Under Review' => ['Responded'],
        // Two moments, not two stages: somebody has been asked, and somebody
        // has answered. The second still needs staff to act on the answer,
        // which is why an intervened case does not leave the card.
        'Intervention' => ['For Intervention', 'Intervened'],
        'Scheduling'   => ['For Confirmation', 'Reschedule Requested'],
        // Answering the resident and deciding on the request are two moments,
        // not one: a resident may change their mind once staff explain what
        // withdrawing means.
        'Withdrawal'   => ['For Response', 'Responded'],
        'Proceedings'  => ['Scheduled'],
        // Returned is an approval that was refused: the Admin has sent it
        // back, and staff must do something before asking again.
        'Approving'    => ['For Approval', 'Returned'],
        // Archived carries the same four, plus the two ways a case ends
        // without ever having been disposed of.
        'Archived'     => ['Resolved', 'Escalated', 'Dismissed', 'Discarded',
                           'Invalid', 'Cancelled'],
    ],

    /**
     * Stages only one kind of case ever reaches.
     *
     * Declared here rather than checked inline so a card, a board and an
     * action panel all agree about which tab a stage belongs to.
     */
    'complaint_only_stages' => ['Pending', 'Withdrawal'],

    /**
     * The seven kinds of proceeding.
     *
     * Ordered as they tend to occur: fact-finding first, settlement next,
     * determination last.
     */
    'proceeding_types' => [
        'Investigation'        => 'Fact-finding: statements, documents, records and other evidence.',
        'Respondent Interview' => 'Structured interview with the person involved, for their statement.',
        'Inspection'           => 'On-site examination of the place, property or condition complained of.',
        'Mediation'            => 'An impartial official helps the parties reach their own agreement.',
        'Conciliation'         => 'Barangay dispute settlement, aiming at an amicable settlement.',
        'Arbitration'          => 'An authorised arbitrator determines the dispute.',
        'Hearing'              => 'Formal proceeding where parties present statements and evidence.',
    ],

    /** The four verdicts a disposed case can carry. */
    'disposition_types' => ['Resolved', 'Escalated', 'Dismissed', 'Discarded'],

    /**
     * What the Dispose dialog offers.
     *
     * All four now stop in Approval. Discard used to archive itself on the
     * grounds that a case nobody is pursuing has nothing to confirm — but
     * that made Discard the one way to end a case without the Admin ever
     * seeing it, which is exactly the decision most worth reviewing.
     */
    'dispose_choices' => [
        'Resolve'  => ['to'=>'Approval', 'sub'=>'For Approval', 'verdict'=>'Resolved',
                       'label'=>'Resolve',
                       'help'=>'Naayos ang kaso, hinihintay ang kumpirmasyon ng Admin.'],
        'Escalate' => ['to'=>'Approval', 'sub'=>'For Approval', 'verdict'=>'Escalated',
                       'label'=>'Escalate', 'needs_agency'=>true,
                       'help'=>'Ipapasa sa tanggapan ng lungsod matapos kumpirmahin.'],
        'Dismiss'  => ['to'=>'Approval', 'sub'=>'For Approval', 'verdict'=>'Dismissed',
                       'label'=>'Dismiss',
                       'help'=>'Ititigil ang kaso matapos kumpirmahin ng Admin.'],
        'Discard'  => ['to'=>'Approval', 'sub'=>'For Approval', 'verdict'=>'Discarded',
                       'label'=>'Discard',
                       'help'=>'Hindi na maipagpapatuloy — kailangan pa ring kumpirmahin.'],
    ],

    /**
     * Dialogs that refuse an entirely empty submission.
     *
     * Each of these records something staff observed. An entry with no note,
     * no file and nothing chosen records only that somebody opened a dialog,
     * which is worse than no entry at all: it puts a line on the resident's
     * timeline that says nothing happened.
     */
    'requires_input' => ['intervene', 'validate', 'monitor'],

    /**
     * What a monitoring update may be made of.
     *
     * More than one can be chosen at once: a monitoring visit is usually a
     * written observation *and* a photograph, and forcing one entry per input
     * type would scatter a single visit across several timeline entries.
     */
    'monitoring_inputs' => [
        'note'   => 'Note in Textbox',
        'file'   => 'Upload File',
        'camera' => 'Camera Capture',
        'form'   => 'Fill Up a Form',
    ],

    /** Why a case ended. */
    'termination_types' => [
        'Cancelled' => 'Voided by the resident before validation.',
        'Invalid'   => 'Found during review to be invalid or not eligible.',
        'Resolved'  => 'Settled, and the settlement confirmed by an administrator.',
        'Escalated' => 'Confirmed and formally referred to a city office.',
        'Dismissed' => 'Discontinued by staff, including a confirmed withdrawal.',
        'Discarded' => 'Abandoned, incomplete or unusable after the required follow-up.',
    ],

    'severities' => ['LOW','MEDIUM','HIGH'],

    /**
     * How long a Disposed case waits before it is filed away.
     *
     * Days, and deliberately configurable: a thirty-day wait cannot be shown
     * to a panel. Set it low during a demonstration and the sweep can be
     * watched happening.
     */
    'archive_after_days' => 30,

    // ── Actions, by stage ─────────────────────────────────────────────────
    //
    // Reading an entry:
    //   'to'       the stage it moves to ('same' = stays, sub-status changes)
    //   'sub'      the sub-status it lands on, if any
    //   'verdict'  the verdict it carries into Approving, where that applies
    //   'modal'    which form the dialog shows (see 'modals' below)
    //   'headline' the sentence at the top of that dialog, which says plainly
    //              what is about to happen and where the case will end up —
    //              staff should not have to remember the stage model to use it
    //   'needs'    what must be supplied before Submit will go: 'input' means
    //              a note, a photo or a file; 'ps' means a Proceeding Sheet
    //
    // Buttons are listed in the order they appear, left to right.
    'phases' => [

        'Pending' => [
            'description' => 'Newly submitted, awaiting first staff review.',
            'complaint_only' => true,
            'client' => [
                'Edit'   => ['to'=>'same','label'=>'Edit','note'=>'none','edit_form'=>true],
                'Cancel' => ['to'=>'Archived','sub'=>'Cancelled','label'=>'Cancel','note'=>'optional',
                             'modal'=>'basic','confirm'=>'Update this case?'],
            ],
            'employee' => [
                'Invalidate' => ['to'=>'Archived','sub'=>'Invalid','label'=>'Invalidate',
                                 'modal'=>'basic','needs'=>'input',
                                 'headline'=>'You are going to Invalidate a Pending complaint to forward it to the Archived stage.'],
                // "Raise" is the staff-facing word for asking the Admin to
                // step in. The stage is still called Intervention, because
                // that is what the case is waiting for rather than what the
                // staff member did.
                'Raise'      => ['to'=>'Intervention','sub'=>'For Intervention','label'=>'Raise',
                                 'modal'=>'raise','needs'=>'input',
                                 'headline'=>'You are going to raise a Pending complaint to forward it to the Intervention stage.'],
                'Validate'   => ['to'=>'Validated','label'=>'Validate',
                                 'modal'=>'validate','needs'=>'input',
                                 'headline'=>'You are going to validate a Pending complaint to forward it to the Validated stage.'],
                'Respond'    => ['to'=>'Under Review','sub'=>'Responded','label'=>'Respond',
                                 'modal'=>'basic','needs'=>'input',
                                 'headline'=>'You are going to respond a Pending complaint to forward it to the Under Review stage.'],
            ],
        ],

        'Under Review' => [
            'description' => 'Being examined for completeness, validity and correct categorisation.',
            'client' => [
                // Nothing has been validated yet, so the resident may still
                // correct what they wrote — a wrong date, a missing detail.
                // Once staff validate it the text becomes the record of what
                // was reported, and editing stops there.
                'Edit'   => ['to'=>'same','label'=>'Edit','note'=>'none','edit_form'=>true],
                'Cancel' => ['to'=>'Archived','sub'=>'Cancelled','label'=>'Cancel','note'=>'optional',
                             'modal'=>'basic','confirm'=>'Update this case?'],
            ],
            'employee' => [
                'Discard'    => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Discarded',
                                 'label'=>'Discard','modal'=>'basic','needs'=>'input',
                                 'headline'=>'You are going to discard an Under Review complaint to forward it to the Approving stage.'],
                'Raise'      => ['to'=>'Intervention','sub'=>'For Intervention','label'=>'Raise',
                                 'modal'=>'raise','needs'=>'input',
                                 'headline'=>'You are going to raise an Under Review complaint to forward it to the Intervention stage.'],
                'Invalidate' => ['to'=>'Archived','sub'=>'Invalid','label'=>'Invalidate',
                                 'modal'=>'basic','needs'=>'input',
                                 'headline'=>'You are going to Invalidate an Under Review complaint to forward it to the Archived stage.'],
                'Validate'   => ['to'=>'Validated','label'=>'Validate',
                                 'modal'=>'validate','needs'=>'input',
                                 'headline'=>'You are going to validate an Under Review complaint to forward it to the Validated stage.'],
            ],
        ],

        'Intervention' => [
            'description' => 'Raised to the Admin for a decision staff cannot make alone.',
            'by_sub' => [
                'For Intervention' => [
                    'employee' => [
                        // Undoing a request for help must say something: the
                        // Admin was asked, and withdrawing that silently
                        // leaves the next reader wondering what happened.
                        'Undo' => ['to'=>'Under Review','label'=>'Undo',
                                   'modal'=>'basic','needs'=>'input',
                                   'headline'=>'You are going to undo an Intervention complaint, undoing this will be updated into the Under Review stage. Submission with filling up a note, or attaching a file through uploading or camera capture is a MUST.'],
                        'Edit' => ['to'=>'same','label'=>'Edit','modal'=>'raise','edit'=>true,
                                   'headline'=>'You are editing the details of this raised complaint.'],
                    ],
                    'admin' => [
                        'Intervene' => ['to'=>'same','sub'=>'Intervened','label'=>'Intervene',
                                        'modal'=>'basic','needs'=>'input',
                                        'headline'=>'You are going to Intervene a For Intervention complaint to state it as Already Intervened under Intervention stage, the respective staff/s can view this.'],
                    ],
                ],
                'Intervened' => [
                    'employee' => [
                        'Invalidate' => ['to'=>'Archived','sub'=>'Invalid','label'=>'Invalidate',
                                         'modal'=>'basic','needs'=>'input',
                                         'headline'=>'You are going to Invalidate an Already Intervened complaint to forward it to the Archived stage.'],
                        'Validate'   => ['to'=>'Validated','label'=>'Validate',
                                         'modal'=>'validate','needs'=>'input',
                                         'headline'=>'You are going to Validate an Already Intervened complaint to forward it to the Validated stage.'],
                    ],
                ],
            ],
        ],

        'Validated' => [
            'description' => 'Passed validation and eligible for proceedings.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawal','sub'=>'For Response','label'=>'Withdraw',
                               'note'=>'required','modal'=>'basic',
                               'confirm'=>'Request to withdraw this case?'],
            ],
            'employee' => [
                'Discard' => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Discarded',
                              'label'=>'Discard','modal'=>'basic','needs'=>'input',
                              'headline'=>'You are going to discard a Validated complaint to forward it to the Approving stage.'],
                // Monitoring without a prior proceeding is allowed: a site
                // visit or a phone follow-up is real work, and the Monitoring
                // Sheet records which kind it was.
                'Monitor' => ['to'=>'Monitoring','label'=>'Monitor','modal'=>'monitor','needs'=>'input',
                              'headline'=>'You are going to monitor a Validated complaint to forward it to the Monitoring stage.'],
                'Dismiss'  => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Dismissed',
                               'label'=>'Dismiss','modal'=>'basic','needs'=>'input',
                               'only'=>'incident',
                               'headline'=>'You are going to dismiss a Validated incident to forward it to the Approving stage.'],
                'Proceed' => ['to'=>'state','label'=>'Proceed','modal'=>'proceed','needs'=>'ps',
                              'headline'=>'You are going to proceed with a Validated complaint to forward it to the Proceeding stage.'],
            ],
        ],

        'Scheduling' => [
            'description' => 'A proceeding is being arranged, and the schedule is not yet settled.',
            'by_sub' => [
                'For Confirmation' => [
                    // The resident can say they cannot make the date, while
                    // it is still being arranged. Waiting until it is
                    // confirmed means the other party has already been told,
                    // and moving it then costs everybody a second trip.
                    'client' => [
                        // A date being arranged is still a case the resident
                        // may want to stop altogether, not only move.
                        'Withdraw' => ['to'=>'Withdrawal','sub'=>'For Response','label'=>'Withdraw',
                               'note'=>'required','modal'=>'basic',
                               'confirm'=>'Request to withdraw this case?'],
                        'Request Reschedule' => [
                            'to'=>'same', 'label'=>'Request Reschedule',
                            'note'=>'required', 'modal'=>'basic', 'needs'=>'input',
                            'headline'=>'You are going to request for reschedule a For Confirmation complaint.',
                            'confirm'=>'Are you sure to send this request?',
                        ],
                    ],
                    'employee' => [
                        // Confirming is what turns an arrangement into a
                        // hearing. Without it a case could be put into
                        // Scheduling and never leave: Undo abandons the
                        // schedule and Edit only changes it, so there was no
                        // way forward at all.
                        'Confirm' => ['to'=>'Proceedings','sub'=>'Scheduled','label'=>'Confirm',
                                      'modal'=>'basic','needs'=>'input',
                                      'headline'=>'You are going to confirm a For Confirmation complaint.'],
                        // Undo here is not a destination but a fork: the
                        // schedule is being abandoned, and the case has to go
                        // somewhere, so the dialog asks where.
                        'Undo' => ['to'=>'choose','label'=>'Undo','modal'=>'choose',
                                   'choices'=>['Discard','Complete','Monitor'],
                                   'headline'=>'You are going to undo a Scheduling complaint, undoing this requires choosing another action to update.'],
                        'Edit' => ['to'=>'same','label'=>'Edit','modal'=>'proceed','edit'=>true,
                                   'headline'=>'You are editing the Proceeding Sheet for this complaint.'],
                    ],
                ],
                'Reschedule Requested' => [
                    'complaint_only' => true,
                    'employee' => [
                        'Reject'  => ['to'=>'state','label'=>'Reject','modal'=>'restate','needs'=>'input',
                                      'headline'=>'You are going to reject a Reschedule Request complaint.'],
                        'Confirm' => ['to'=>'state','label'=>'Confirm','modal'=>'restate','needs'=>'input',
                                      'headline'=>'You are going to confirm a Reschedule Request complaint.'],
                    ],
                ],
            ],
        ],

        'Proceedings' => [
            'description' => 'A proceeding is confirmed and awaiting its date.',
            // A resident who has settled the matter — or simply changed
            // their mind — should not have to wait for the case to finish
            // before saying so. Withdrawing is a request, not a decision:
            // staff answer it, and the case only ends if they agree.
            'client' => [
                'Withdraw' => ['to'=>'Withdrawal','sub'=>'For Response','label'=>'Withdraw',
                               'note'=>'required','modal'=>'basic',
                               'confirm'=>'Request to withdraw this case?'],
            ],
            'employee' => [
                'Discard'    => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Discarded',
                                 'label'=>'Discard','modal'=>'basic','needs'=>'input',
                                 'headline'=>'You are going to discard a Proceeding complaint to forward it to the Approving stage.'],
                'Reschedule' => ['to'=>'state','label'=>'Reschedule','modal'=>'proceed','needs'=>'ps',
                                 'reason'=>true,
                                 'headline'=>'You are going to reschedule a Proceeding complaint to forward it to the Proceeding stage.'],
                'Dismiss'  => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Dismissed',
                               'label'=>'Dismiss','modal'=>'basic','needs'=>'input',
                               'only'=>'incident',
                               'headline'=>'You are going to dismiss a Proceeding incident to forward it to the Approving stage.'],
                'Monitor'    => ['to'=>'Monitoring','label'=>'Monitor','modal'=>'monitor','needs'=>'input',
                                 'headline'=>'You are going to monitor a Proceeding complaint to forward it to the Monitoring stage.'],
            ],
        ],

        'Monitoring' => [
            'description' => 'Followed up on the result of the last proceeding.',
            // A resident who has settled the matter — or simply changed
            // their mind — should not have to wait for the case to finish
            // before saying so. Withdrawing is a request, not a decision:
            // staff answer it, and the case only ends if they agree.
            'client' => [
                'Withdraw' => ['to'=>'Withdrawal','sub'=>'For Response','label'=>'Withdraw',
                               'note'=>'required','modal'=>'basic',
                               'confirm'=>'Request to withdraw this case?'],
            ],
            'employee' => [
                'Discard'  => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Discarded',
                               'label'=>'Discard','modal'=>'basic','needs'=>'input',
                               'headline'=>'You are going to discard a Monitoring complaint to forward it to the Approving stage.'],
                // Complete is the ordinary ending: the case was worked and
                // reached a verdict. Only two are offered, because Discarded
                // and Dismissed describe cases that were *not* worked to a
                // conclusion and have their own buttons.
                'Complete' => ['to'=>'Approving','sub'=>'For Approval','label'=>'Complete',
                               'modal'=>'complete','needs'=>'input',
                               'headline'=>'You are going to complete a Monitoring complaint to forward it to the Approving stage.'],
                'Dismiss'  => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Dismissed',
                               'label'=>'Dismiss','modal'=>'basic','needs'=>'input',
                               'only'=>'incident',
                               'headline'=>'You are going to dismiss a Monitoring incident to forward it to the Approving stage.'],
                'Proceed'  => ['to'=>'state','label'=>'Proceed','modal'=>'proceed','needs'=>'ps',
                               'headline'=>'You are going to proceed with a Monitoring complaint to forward it to the Proceeding stage.'],
                'Monitor'  => ['to'=>'same','label'=>'Monitor','modal'=>'monitor','needs'=>'input',
                               'headline'=>'You are going to monitor a Monitoring complaint to forward it to the Monitoring stage.'],
            ],
        ],

        'Withdrawal' => [
            'description' => 'The resident has asked to withdraw; staff must answer, then decide.',
            'complaint_only' => true,
            'by_sub' => [
                // Answering is deliberately separate from deciding. A
                // resident who asked to withdraw may change their mind once
                // staff explain what it means, and dismissing on the first
                // click would take that chance away.
                'For Response' => [
                    'employee' => [
                        'Respond' => ['to'=>'same','sub'=>'Responded','label'=>'Respond',
                                      'modal'=>'basic','needs'=>'input',
                                      'headline'=>'You are going to respond to a withdrawn complaint.'],
                    ],
                ],
                'Responded' => [
                    'employee' => [
                        'Dismiss' => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Dismissed',
                                      'label'=>'Dismiss','modal'=>'basic','needs'=>'input',
                                      'headline'=>'You are going to dismiss a withdrawn complaint.'],
                    ],
                ],
            ],
        ],

        'Approving' => [
            'description' => 'A verdict has been reached and is awaiting confirmation.',
            'by_sub' => [
                'For Approval' => [
                    'employee' => [
                        'Undo'    => ['to'=>'choose','label'=>'Undo','modal'=>'choose',
                                      'choices'=>['Discard','Complete','Proceed','Monitor'],
                                      'headline'=>'You are going to undo an Approving complaint, undoing this requires choosing another action to update.'],
                        'Edit'    => ['to'=>'same','label'=>'Edit','modal'=>'complete','edit'=>true,
                                      'headline'=>'You are editing the completion of this complaint.'],
                        'Confirm' => ['to'=>'Archived','label'=>'Confirm','modal'=>'basic','needs'=>'input',
                                      'headline'=>'You are going to confirm a For Approval complaint. It will be completed and filed.'],
                    ],
                    'admin' => [
                        'Return'  => ['to'=>'same','sub'=>'Returned','label'=>'Return',
                                      'modal'=>'basic','needs'=>'input',
                                      'headline'=>'You are going to return a For Approval complaint.'],
                        'Edit'    => ['to'=>'same','label'=>'Edit','modal'=>'complete','edit'=>true,
                                      'headline'=>'You are editing the completion of this complaint.'],
                        'Confirm' => ['to'=>'Archived','label'=>'Confirm','modal'=>'basic','needs'=>'input',
                                      'headline'=>'You are going to confirm a For Approval complaint. It will be completed and filed.'],
                    ],
                ],
                'Returned' => [
                    'employee' => [
                        'Redo' => ['to'=>'choose','label'=>'Redo','modal'=>'choose',
                                   'choices'=>['Discard','Complete','Proceed','Monitor'],
                                   'headline'=>'You are going to redo a Returned complaint, redoing this requires choosing another action to update.'],
                        'Edit' => ['to'=>'same','label'=>'Edit','modal'=>'complete','edit'=>true,
                                   'headline'=>'You are editing the completion of this complaint.'],
                    ],
                ],
            ],
        ],

        'Archived' => [
            // A completed case comes straight here, carrying its outcome as
            // its sub-status — Resolved, Escalated, Dismissed or Discarded —
            // so the archive says what happened, not merely that it ended.
            'description' => 'Completed and filed. Kept indefinitely, with its outcome.',
            // No Delete, by decision. A barangay complaint record is the
            // only proof a dispute was handled, and a case that has reached
            // the archive has already been through a verdict and an approval.
            // Archived is the end of the line; nothing removes it.
            //
            // Reopen lives here now. It used to sit on Disposed, and with
            // that stage gone a completed case could never be revisited —
            // which is not the same decision as "no Delete" and was never
            // intended. A reopened case returns to the working stages and
            // its outcome is cleared, because it no longer has one.
            'employee' => [
                'Reopen' => ['to'=>'choose','label'=>'Reopen','modal'=>'choose','needs'=>'input',
                             'choices'=>['Discard','Complete','Proceed','Monitor'],
                             'headline'=>'You are going to reopen a completed complaint.'],
            ],
        ],
    ],

    /**
     * What each modal kind contains, beyond the note, camera and upload that
     * every one of them carries.
     *
     *   basic     nothing further
     *   raise     + Recategorize
     *   validate  + Recategorize + Assign Staff
     *   monitor   + the Monitoring Sheet
     *   proceed   + the Proceeding Sheet + State As
     *   complete  + Dispose As (+ city offices when Escalated) + State As
     *   restate   + State As
     *   choose    a single "Choose an action" dropdown, which then opens the
     *             chosen action's own modal
     */
    'modals' => [
        'basic'    => [],
        'raise'    => ['recategorize'],
        'validate' => ['recategorize', 'assign'],
        'monitor'  => ['monitoring_sheet'],
        'proceed'  => ['proceeding_sheet', 'state_as'],
        'complete' => ['dispose_as', 'state_as'],
        'restate'  => ['state_as'],
        'choose'   => ['choose_action'],
    ],

    /**
     * What the fork actions may choose.
     *
     * Undo, Redo and Reopen offer actions that belong to *other* stages —
     * Monitor is a Monitoring button, Proceed a Validated one — so looking
     * them up in the current stage's list finds nothing. These are the
     * canonical definitions used when a fork picks one, which also means the
     * four behave identically wherever they are reached from.
     */
    'choose_targets' => [
        'Discard'  => ['to'=>'Approving','sub'=>'For Approval','verdict'=>'Discarded',
                       'label'=>'Discard','modal'=>'basic','needs'=>'input'],
        'Complete' => ['to'=>'Approving','sub'=>'For Approval','label'=>'Complete',
                       'modal'=>'complete','needs'=>'input'],
        'Proceed'  => ['to'=>'state','label'=>'Proceed','modal'=>'proceed','needs'=>'ps'],
        'Monitor'  => ['to'=>'Monitoring','label'=>'Monitor','modal'=>'monitor','needs'=>'input'],
    ],

    /**
     * Where a newly logged incident starts.
     *
     * A desk officer taking a walk-in already knows how far along it is: some
     * reports need checking, some need the Admin, and some are plainly
     * genuine and ready to proceed. The later stages are deliberately not
     * offered — an incident filed straight into Disposed would claim work
     * nobody had done.
     *
     * The key is what the officer picks; `to` and `sub` are where the case
     * lands, which is also the entry list they are taken to afterwards.
     */
    'idl_statuses' => [
        'Under Review'     => ['to' => 'Under Review', 'sub' => null,
                               'hint' => 'Kailangan pang suriin ang ulat.'],
        'For Intervention' => ['to' => 'Intervention', 'sub' => 'For Intervention',
                               'hint' => 'Kailangan ng desisyon ng Admin.'],
        'Validated'        => ['to' => 'Validated', 'sub' => null,
                               'hint' => 'Malinaw na tunay at handa nang ituloy.'],
    ],

    /**
     * "State As" — the same control on two modals, asking different things.
     *
     * On Proceed it says whether the arrangement is settled. On Complete it
     * says whether the verdict still needs the Admin. Keyed by modal because
     * one shared list would offer Scheduled as a way to dispose of a case.
     */
    'state_as' => [
        'proceed' => [
            'For Confirmation' => ['to' => 'Scheduling',  'sub' => 'For Confirmation'],
            'Scheduled'        => ['to' => 'Proceedings', 'sub' => 'Scheduled'],
        ],
        // Approved is staff concluding a case without the Admin. It is
        // offered because barangay staff are the ones who did the work and
        // often the only ones in the office — but every use is recorded as
        // self-approved on the timeline, so an audit can tell the two apart.
        'complete' => [
            'For Approval' => ['to' => 'Approving', 'sub' => 'For Approval'],
            'Approved'     => ['to' => 'Archived',  'sub' => null, 'self_approved' => true],
        ],
    ],

    /**
     * What Complete may conclude.
     *
     * Escalated needs the receiving office named, because a referral nobody
     * can trace is not a referral.
     */
    'dispose_as' => [
        // Resolved is a judgement about work the barangay did itself, so the
        // staff who did it may conclude it.
        'Resolved'  => ['label' => 'Resolved'],
        // Escalated is not. It commits another office's time and creates a
        // paper trail outside the barangay, so it always goes past the Admin
        // however the staff member sets "State As".
        'Escalated' => ['label' => 'Escalated', 'needs_agency' => true,
                        'requires_admin' => true],
    ],

    /**
     * What the "Show" dropdown offers — on the board and on every entry list.
     *
     * Four questions a staff member actually asks about a queue: everything,
     * my desks, what was handed to me, and what I have touched. The last two
     * are not the same, and conflating them was hiding work: a case can be
     * assigned to a colleague while you are the one who validated it and
     * scheduled its hearing, and "Assigned to Me" would never show it back
     * to you.
     *
     * Incidents add a fifth, because staff create those themselves and
     * "the ones I logged" is a meaningful list only there.
     */
    'scopes' => [
        'complaint' => ['All cases', 'Categories I handle', 'Assigned to Me', 'Handled by Me'],
        'incident'  => ['All cases', 'Categories I handle', 'Assigned to Me', 'Handled by Me',
                        'Submitted by Me'],
    ],

    /**
     * The filters the entry list offers for each stage.
     *
     * Sort, Show and Category are on every page and are not listed here. What
     * is listed is the extra question worth asking about *that* stage, which
     * differs: Scheduling is filtered by what the schedule is waiting for,
     * Proceedings by the kind of proceeding, Disposed by the verdict.
     *
     * Declared as data rather than branched on in the view, so a stage gains
     * or loses a filter by being edited here — and so the view cannot end up
     * offering a filter the model does not implement.
     */
    'stage_filters' => [
        'Intervention' => [
            'status' => ['Status', [
                'For Intervention' => 'For Intervention',
                'Intervened'       => 'Already Intervened',
            ]],
        ],
        'Scheduling' => [
            'status' => ['Scheduling status', [
                'For Confirmation'     => 'For Confirmation',
                'Reschedule Requested' => 'Reschedule Request',
            ]],
        ],
        'Proceedings' => [
            'proceeding' => ['Proceeding type', null],   // null = the seven types
        ],
        'Monitoring' => [
            'proceeding' => ['Proceeding type', null],
        ],
        'Withdrawal' => [
            'response' => ['Status', [
                'Responded'    => 'Responded',
                'For Response' => 'For Response',
            ]],
            // Only the four stages a withdrawal can actually come from.
            // Before Validated the resident's verb is Cancel; from Approving
            // onward a verdict is already pending.
            'origin' => ['Current stage', [
                'Validated'   => 'Validated',
                'Scheduling'  => 'Scheduling',
                'Proceedings' => 'Proceedings',
                'Monitoring'  => 'Monitoring',
            ]],
        ],
        'Approving' => [
            'verdict' => ['Completion type', [
                'Escalated' => 'Escalated',
                'Resolved'  => 'Resolved',
                'Dismissed' => 'Dismissed',
                'Discarded' => 'Discarded',
            ]],
            'status' => ['Approving status', [
                'For Approval' => 'For Approval',
                'Returned'     => 'Returned',
            ]],
        ],
        'Disposed' => [
            'verdict' => ['Completion type', [
                'Escalated' => 'Escalated',
                'Resolved'  => 'Resolved',
                'Dismissed' => 'Dismissed',
                'Discarded' => 'Discarded',
            ]],
        ],
        'Archived' => [
            // Six, not four: a case can reach the archive without ever having
            // been disposed of, by being found invalid or cancelled outright.
            'verdict' => ['Outcome', [
                'Escalated' => 'Escalated',
                'Resolved'  => 'Resolved',
                'Dismissed' => 'Dismissed',
                'Discarded' => 'Discarded',
                'Invalid'   => 'Invalid',
                'Cancelled' => 'Cancelled',
            ]],
        ],
    ],

    /**
     * Re-categorisation, wherever the Validate dialog is offered.
     *
     * It sits inside Validate because putting the right category on a case
     * *is* a way of validating it: staff read the narration, decide it
     * belongs somewhere else, and the case is then ready to proceed under its
     * correct category.
     */
    'recategorize' => [
        'to'    => 'Validated',
        'sub'   => null,
        'note'  => 'optional',
        'label' => 'Recategorize',
    ],
];
