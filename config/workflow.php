<?php
/**
 * BARCOM — the status/action/process state machine.
 *
 * This file is the executable form of STATUS-ACTION-PROCESS.pdf. Every
 * button any role can press on a case, and the status each one produces,
 * is declared here and nowhere else. Controllers ask Workflow what is
 * allowed; they never hard-code a status name.
 *
 * Two case types share the machine but not the same status set:
 *
 *   complaint  filed by a resident through the Complaint Entry Form
 *   incident   filed by staff through the Incident Log
 *
 * Reading an action entry:
 *
 *   'Withdraw' => [
 *       'to'      => 'Withdrawn',   target status ('previous' = restore prior)
 *       'confirm' => '...',         the Yes/No prompt text
 *       'note'    => 'optional',    none | optional | required
 *       'attach'  => false,         may the actor attach a file
 *       'label'   => 'Withdraw',    button text
 *   ]
 *
 * 'previous' means the case returns to whatever status it held before the
 * action being undone — which is why complaints carry a previous_status
 * column rather than the code guessing.
 */

return [

    // ── Boards ────────────────────────────────────────────────────────────
    // The three-board grouping the Cases screens render as status cards.
    'boards' => [
        'complaint' => [
            'Employee Waitlist' => ['Pending','Responded','Ongoing','Scheduled','Request','Withdrawn','Returned'],
            'Admin Waitlist'    => ['Rejected','Cancelled','Raised','Forwarded','Resolved','Discarded','Dismissed'],
            'Archives'          => ['Escalated','Terminated','Closed','Invalid'],
        ],
        'incident' => [
            'Employee Waitlist' => ['Ongoing','Scheduled','Returned'],
            'Admin Waitlist'    => ['Raised','Forwarded','Resolved','Dismissed'],
            'Archives'          => ['Escalated','Terminated','Closed'],
        ],
    ],

    // Severity drives queue order only; it is never shown to a resident.
    'severities' => ['LOW','MEDIUM','HIGH'],

    // ── COMPLAINTS ────────────────────────────────────────────────────────
    'complaint' => [

        'Pending' => [
            'description' => 'Submitted by the client, not yet updated by an employee.',
            'client' => [
                'Edit'   => ['to'=>'Pending','label'=>'Edit','note'=>'none','edit_form'=>true],
                'Cancel' => ['to'=>'Cancelled','label'=>'Cancel','note'=>'optional',
                             'confirm'=>'Are you sure you want to cancel?'],
            ],
            'employee' => [
                'Reject'  => ['to'=>'Rejected','label'=>'Reject','note'=>'required',
                              'confirm'=>'Are you sure you want to reject?'],
                'Raise'   => ['to'=>'Raised','label'=>'Raise','note'=>'required',
                              'confirm'=>'Are you sure you want to raise?'],
                'Respond' => ['to'=>'Responded','label'=>'Respond','note'=>'required',
                              'confirm'=>'Are you sure of this response?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Cancelled' => [
            'description' => 'Pending complaint cancelled by the client. Resubmitting makes it Pending again.',
            'client'   => [
                'Resubmit' => ['to'=>'Pending','label'=>'Resubmit','note'=>'none','edit_form'=>true],
            ],
            'employee' => [],
            'admin'    => [
                'Terminate' => ['to'=>'Terminated','label'=>'Terminate','note'=>'optional',
                                'confirm'=>'Are you sure you want to terminate this?'],
            ],
        ],

        'Rejected' => [
            'description' => 'Rejected by an employee. Editing and resubmitting makes it Pending again.',
            'client' => [
                'Edit'   => ['to'=>'Pending','label'=>'Edit','note'=>'none','edit_form'=>true],
                'Cancel' => ['to'=>'Cancelled','label'=>'Cancel','note'=>'optional',
                             'confirm'=>'Are you sure you want to cancel?'],
            ],
            // Staff may take back a rejection they made. Marking a case
            // Invalid stays with the Admin: that is the one-way door.
            'employee' => [
                'Recover' => ['to'=>'Pending','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
            ],
            'admin'    => [
                'Recover' => ['to'=>'Pending','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
                'Invalid' => ['to'=>'Invalid','label'=>'Mark Invalid','note'=>'optional',
                              'confirm'=>'Are you sure you want to mark this invalid?'],
            ],
        ],

        'Responded' => [
            'description' => 'Needs further review; the client has been told the schedule and department.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Discard' => ['to'=>'Discarded','label'=>'Discard','note'=>'required',
                              'confirm'=>'Are you sure you want to discard this?'],
                'Raise'   => ['to'=>'Raised','label'=>'Raise','note'=>'required',
                              'confirm'=>'Are you sure you want to raise?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Raised' => [
            'description' => 'Flagged for category concerns or anomalies, for the admin to re-route.',
            'client' => [
                'Edit'     => ['to'=>'Pending','label'=>'Edit','note'=>'none','edit_form'=>true],
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Reject'  => ['to'=>'Rejected','label'=>'Reject','note'=>'required',
                              'confirm'=>'Are you sure you want to reject this?'],
                'Undo'    => ['to'=>'Pending','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
                'Respond' => ['to'=>'Responded','label'=>'Respond','note'=>'required','attach'=>true],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','note'=>'optional','attach'=>true,
                              'process'=>true],
            ],
            'admin' => 'inherit',
        ],

        'Ongoing' => [
            'description' => 'An employee pressed Proceed and is managing the case.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Discard' => ['to'=>'Discarded','label'=>'Discard','note'=>'required',
                              'confirm'=>'Are you sure you want to discard this?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Scheduled' => [
            'description' => 'An appointment is set — mediation, conciliation or a meeting.',
            'client' => [
                'Request Reschedule' => ['to'=>'Request','label'=>'Request Reschedule','note'=>'required',
                                         'schedule'=>true,
                                         'confirm'=>'Are you sure you want to request for rescheduling?'],
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Reschedule' => ['to'=>'Scheduled','label'=>'Reschedule','note'=>'required','schedule'=>true,
                                 'confirm'=>'Are you sure to submit this?'],
                'Discard'    => ['to'=>'Discarded','label'=>'Discard','note'=>'required',
                                 'confirm'=>'Are you sure you want to discard this?'],
                'Proceed'    => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                                 'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Request' => [
            'description' => 'The client asked to reschedule. Confirming returns it to Scheduled.',
            'client' => [
                'Unsubmit' => ['to'=>'Scheduled','label'=>'Unsubmit','note'=>'none',
                               'confirm'=>'Are you sure you want to unsubmit?'],
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Confirm'    => ['to'=>'Scheduled','label'=>'Confirm','note'=>'none',
                                 'confirm'=>'Are you sure you want to confirm?'],
                'Send Reply' => ['to'=>'Request','label'=>'Send Reply','note'=>'required'],
            ],
            'admin' => 'inherit',
        ],

        'Withdrawn' => [
            'description' => 'Withdrawn by the client, awaiting the employee to dismiss or reply.',
            'client' => [
                'Unwithdraw' => ['to'=>'previous','label'=>'Unwithdraw','note'=>'required',
                                 'confirm'=>'Are you sure you want to unwithdraw?'],
            ],
            'employee' => [
                'Dismiss'    => ['to'=>'Dismissed','label'=>'Dismiss','note'=>'required','attach'=>true,
                                 'confirm'=>'Are you sure you want to dismiss this?'],
                'Send Reply' => ['to'=>'Withdrawn','label'=>'Send Reply','note'=>'required'],
            ],
            'admin' => 'inherit',
        ],

        'Dismissed' => [
            'description' => 'The withdrawal was confirmed by the employee.',
            'client'   => [],
            'employee' => [
                'Undismiss' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
            ],
            'admin' => [
                'Undismiss' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
                'Terminate' => ['to'=>'Terminated','label'=>'Terminate','note'=>'optional',
                                'confirm'=>'Are you sure you want to terminate this?'],
            ],
        ],

        'Discarded' => [
            'description' => 'Archived because the client left it without action.',
            'client'   => [],
            'employee' => [
                'Undiscard' => ['to'=>'Ongoing','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
            ],
            'admin' => [
                'Undiscard' => ['to'=>'Ongoing','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
                'Terminate' => ['to'=>'Terminated','label'=>'Terminate','note'=>'optional',
                                'confirm'=>'Are you sure you want to terminate this?'],
            ],
        ],

        'Forwarded' => [
            'description' => 'Sent to the admin for approval of escalation, with both parties consenting.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Unforward' => ['to'=>'Ongoing','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
            ],
            'admin' => [
                'Escalate'  => ['to'=>'Escalated','label'=>'Escalate','note'=>'required','attach'=>true,
                                'agency'=>true,
                                'confirm'=>'Are you sure you want to escalate this?'],
                'Return'    => ['to'=>'Returned','label'=>'Return','note'=>'required',
                                'confirm'=>'Are you sure you want to return this?'],
                'Unforward' => ['to'=>'Ongoing','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
            ],
        ],

        'Returned' => [
            'description' => 'The admin sent a forwarded case back for further action.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Discard' => ['to'=>'Discarded','label'=>'Discard','note'=>'required',
                              'confirm'=>'Are you sure you want to discard this?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Escalated' => [
            'description' => 'Approved for escalation by the admin and sent to a city agency.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [],
            'admin'    => [
                'Undo' => ['to'=>'Forwarded','label'=>'Undo','note'=>'required','attach'=>true,
                                'confirm'=>'Are you sure to undo this?'],
            ],
        ],

        'Resolved' => [
            'description' => 'Resolved within the barangay, awaiting the admin to close.',
            'client' => [
                'Withdraw' => ['to'=>'Withdrawn','label'=>'Withdraw','note'=>'optional',
                               'confirm'=>'Are you sure you want to withdraw?'],
            ],
            'employee' => [
                'Unresolve' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
            ],
            'admin' => [
                'Close'     => ['to'=>'Closed','label'=>'Close','note'=>'required',
                                'confirm'=>'Are you sure you want to close this?'],
                'Unresolve' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
            ],
        ],

        'Closed'     => ['admin'=>['Undo' => ['to'=>'Resolved','label'=>'Undo','note'=>'required','attach'=>true,
                                'confirm'=>'Are you sure to undo this?']],
                         'description'=>'Closed by the admin and sent to the archives.',
                         'client'=>[], 'employee'=>[],
                         'admin'=>['Undo' => ['to'=>'Resolved','label'=>'Undo','note'=>'required','attach'=>true,
                                'confirm'=>'Are you sure to undo this?']]],
        // Terminated is reached from Cancelled, Discarded or Dismissed, so it
        // restores whichever one it left rather than guessing at one of them.
        'Terminated' => ['description'=>'Cancelled, discarded or dismissed, then archived by the admin.',
                         'client'=>[], 'employee'=>[],
                         'admin'=>['Undo' => ['to'=>'previous','label'=>'Undo','note'=>'required','attach'=>true,
                                'confirm'=>'Are you sure to undo this?']]],
        'Invalid'    => ['description'=>'Rejected and never edited or cancelled, then archived by the admin.',
                         'client'=>[], 'employee'=>[],
                         'admin'=>['Undo' => ['to'=>'Rejected','label'=>'Undo','note'=>'required','attach'=>true,
                                'confirm'=>'Are you sure to undo this?']]],
    ],

    // ── INCIDENTS ─────────────────────────────────────────────────────────
    // Filed by staff, so there is no client actor and no Pending/Rejected
    // stage: an incident starts life already being worked.
    'incident' => [

        'Raised' => [
            'description' => 'Flagged for category concerns or anomalies.',
            'employee' => [
                'Dismiss' => ['to'=>'Dismissed','label'=>'Dismiss','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure you want to dismiss this?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Ongoing' => [
            'description' => 'An employee pressed Proceed and is managing the incident.',
            'employee' => [
                'Dismiss' => ['to'=>'Dismissed','label'=>'Dismiss','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure you want to dismiss this?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Scheduled' => [
            'description' => 'An appointment is set for the incident.',
            'employee' => [
                'Reschedule' => ['to'=>'Scheduled','label'=>'Reschedule','note'=>'required','schedule'=>true,
                                 'confirm'=>'Are you sure to submit this?'],
                'Dismiss'    => ['to'=>'Dismissed','label'=>'Dismiss','note'=>'required','attach'=>true,
                                 'confirm'=>'Are you sure you want to dismiss this?'],
                'Proceed'    => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                                 'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Dismissed' => [
            'description' => 'Dismissed by the employee.',
            'employee' => [
                'Undismiss' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
            ],
            'admin' => [
                'Undismiss' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
                'Terminate' => ['to'=>'Terminated','label'=>'Terminate','note'=>'optional',
                                'confirm'=>'Are you sure you want to terminate this?'],
            ],
        ],

        'Forwarded' => [
            'description' => 'Sent to the admin for approval of escalation.',
            'employee' => [
                'Unforward' => ['to'=>'Ongoing','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
            ],
            'admin' => [
                'Escalate'  => ['to'=>'Escalated','label'=>'Escalate','note'=>'required','attach'=>true,
                                'agency'=>true,
                                'confirm'=>'Are you sure you want to escalate this?'],
                'Return'    => ['to'=>'Returned','label'=>'Return','note'=>'required',
                                'confirm'=>'Are you sure you want to return this?'],
                'Unforward' => ['to'=>'Ongoing','label'=>'Undo / Recover','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to recover this?'],
            ],
        ],

        'Returned' => [
            'description' => 'The admin sent a forwarded incident back for further action.',
            'employee' => [
                'Discard' => ['to'=>'Dismissed','label'=>'Discard','note'=>'required',
                              'confirm'=>'Are you sure you want to discard this?'],
                'Proceed' => ['to'=>'Ongoing','label'=>'Proceed','process'=>true,
                              'confirm'=>'Are you sure to submit this?'],
            ],
            'admin' => 'inherit',
        ],

        'Escalated' => ['description'=>'Approved for escalation by the admin.',
                        'employee'=>[],
                        'admin'=>['Undo' => ['to'=>'Forwarded','label'=>'Undo','note'=>'required','attach'=>true,
                                    'confirm'=>'Are you sure to undo this?']]],

        'Resolved' => [
            'description' => 'Resolved within the barangay, awaiting the admin to close.',
            'employee' => [
                'Unresolve' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
            ],
            'admin' => [
                'Close'     => ['to'=>'Closed','label'=>'Close','note'=>'required',
                                'confirm'=>'Are you sure you want to close this?'],
                'Unresolve' => ['to'=>'Ongoing','label'=>'Undo','note'=>'required','attach'=>true,
                              'confirm'=>'Are you sure to undo this?'],
            ],
        ],

        'Closed'     => ['description'=>'Closed by the admin and sent to the archives.',
                         'employee'=>[],
                         'admin'=>['Undo' => ['to'=>'Resolved','label'=>'Undo','note'=>'required','attach'=>true,
                                    'confirm'=>'Are you sure to undo this?']]],
        'Terminated' => ['description'=>'Archived by the admin.',
                         'employee'=>[],
                         'admin'=>['Undo' => ['to'=>'previous','label'=>'Undo','note'=>'required','attach'=>true,
                                    'confirm'=>'Are you sure to undo this?']]],
    ],

    /**
     * Process Options — the dialog behind every Proceed button.
     * None of these is mandatory, but at least one must be filled.
     */
    'process_options' => [
        'note'       => ['label'=>'Note',        'hint'=>'Viewable by the client.'],
        'attachment' => ['label'=>'Attach a File','hint'=>'Camera capture or upload. Viewable by the client.'],
        'iir'        => ['label'=>'File IIR',     'hint'=>'Investigation & Inquiry Report. Staff only.'],
    ],

    /** The Update Case Status dropdown inside Process Options. */
    'process_status' => [
        ''         => 'Ongoing',    // nothing chosen
        'Schedule' => 'Scheduled',
        'Forward'  => 'Forwarded',
        'Resolve'  => 'Resolved',
    ],
];
