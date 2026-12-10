<?php
/**
 * Which documents can be attached, and where.
 *
 * Keyed by the action the modal belongs to. The list a desk officer sees is
 * the list of things that action actually produces — a Notice of Mediation
 * has no business appearing on the Invalidate modal, and offering it there
 * invites a mislabelled file that nobody can find later.
 *
 * "Evidence" appears wherever a photograph of the thing complained about is
 * plausible. It is deliberately absent from Complete and Discard: by then the
 * case is ending, and what is filed is the paperwork that ends it.
 *
 * Complete is split by outcome, because the form that closes a case differs:
 * a resolved case produces a Resolution Form, an escalated one an Escalation
 * Form, and offering both would let a case be closed with the wrong one.
 */
return [

    // Validation board.
    'Raise'       => ['Evidence', 'Complaint Intake'],
    'Invalidate'  => ['Evidence', 'Complaint Intake'],
    'Validate'    => ['Evidence', 'Complaint Intake'],

    // Progression: arranging and holding a proceeding.
    'Proceed'     => [
        'Evidence',
        'Notice of Mediation Proceeding',
        'Summons for Mediation Proceeding',
        'Notice of Conciliation Proceeding',
        'Summons for Conciliation Proceeding',
        'Onsite-Inspection',
        'Performance Monitoring Sheet',
    ],

    // What the proceeding produced.
    'Monitor'     => [
        'Minutes of Mediation Proceeding',
        'Minutes of Conciliation Proceeding',
    ],

    // Completion, by outcome. Read by verdict, not by action name.
    'Complete'    => [
        'Resolved'  => ['Resolution Form'],
        'Escalated' => ['Escalation Form'],
    ],

    'Discard'     => ['Certificate to File Action'],

    'Dismiss'     => ['Evidence', 'Certification to Bar Action'],

    // ── Actions whose paperwork depends on the STAGE, not just the name ──
    //
    // "Confirm" means two different things. Under Scheduling it confirms an
    // arranged proceeding and files the notices for it; under Approving it
    // confirms an outcome and files the form that ends the case. Keyed
    // "Action@Stage" so the two cannot borrow each other's list.
    'Confirm@Scheduling' => [
        'Summons for Mediation Proceeding',
        'Notice of Conciliation Proceeding',
        'Summons for Conciliation Proceeding',
        'Onsite-Inspection',
        'Performance Monitoring Sheet',
    ],

    'Confirm@Approving' => [
        'Resolved'  => ['Resolution Form'],
        'Escalated' => ['Escalation Form'],
    ],
];
