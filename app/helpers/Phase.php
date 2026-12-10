<?php
/**
 * Phase — what a case can do, and where it can go.
 *
 * The counterpart to Workflow for the phase model. Kept as a separate class
 * rather than a rewrite of Workflow so both can be live at once: the boards
 * and action panels move over first, and anything still reading `status`
 * keeps working until it is moved too.
 *
 * Nothing here names a phase inline. Everything comes from config/phases.php,
 * so a phase added or a button moved is one edit in one file.
 */
class Phase
{
    private static ?array $config = null;

    private static function config(): array
    {
        return self::$config ??= require APP_ROOT . '/config/phases.php';
    }

    // ── Vocabulary ────────────────────────────────────────────────────────

    /** @return string[] */
    public static function all(): array
    {
        return array_keys(self::config()['phases']);
    }

    /** The boards, and the cards on each, for this kind of case. */
    public static function boards(string $caseType = 'complaint'): array
    {
        $boards = self::config()['boards'];
        return $boards[$caseType] ?? $boards['complaint'];
    }

    /**
     * Every stage that has a card, flattened across the three boards.
     *
     * Used where something needs the whole vocabulary rather than the board
     * grouping — validating a stage name from a URL, for instance.
     *
     * @return string[]
     */
    public static function stages(string $caseType = 'complaint'): array
    {
        return array_values(array_unique(array_merge(...array_values(self::boards($caseType)))));
    }

    /**
     * What the "Show" dropdown offers for this kind of case.
     *
     * One source, so the board and the eleven entry lists cannot drift into
     * offering different options — which they had: two of the three roles
     * were not passing a scope list to the entry list at all, so the control
     * simply did not appear for them.
     *
     * @return string[]
     */
    public static function scopes(string $caseType = 'complaint'): array
    {
        $all = self::config()['scopes'];
        return $all[$caseType] ?? $all['complaint'];
    }

    /**
     * A stage's URL form.
     *
     * "Under Review" cannot travel in a path as itself. The router sanitises
     * the path with FILTER_SANITIZE_URL, which strips spaces outright, so
     * "Under Review" arrived as "UnderReview", matched no stage and bounced
     * the user back — the only stage with a space in its name, and so the
     * only one that broke.
     *
     * Percent-encoding does not help: mod_rewrite hands the path over already
     * decoded, so the space is back before the router sees it. A slug avoids
     * the question entirely.
     */
    public static function slug(string $stage): string
    {
        return strtolower(str_replace(' ', '-', $stage));
    }

    /**
     * The stage a slug names, or null if it names none.
     *
     * Matched against the stages this case type actually has, so a slug for a
     * stage the other tab owns — 'withdrawal' on Incidents — is rejected
     * rather than rendering a page that can never hold anything.
     */
    public static function fromSlug(string $slug, string $caseType = 'complaint'): ?string
    {
        $slug = strtolower(trim($slug));
        foreach (self::stages($caseType) as $stage) {
            if (self::slug($stage) === $slug) {
                return $stage;
            }
        }
        // Tolerate the old space-free form, so a bookmark or a link pasted
        // into a chat before this change still resolves.
        foreach (self::stages($caseType) as $stage) {
            if (strtolower(str_replace(' ', '', $stage)) === str_replace('-', '', $slug)) {
                return $stage;
            }
        }
        return null;
    }

    /** Which board a stage sits on, or null if it has no card. */
    public static function boardOf(string $stage, string $caseType = 'complaint'): ?string
    {
        foreach (self::boards($caseType) as $board => $cards) {
            if (in_array($stage, $cards, true)) {
                return $board;
            }
        }
        return null;
    }

    /** A board's tint and its one-line purpose. */
    public static function boardMeta(string $board): array
    {
        return self::config()['board_meta'][$board] ?? ['tint' => 'sand', 'note' => ''];
    }

    /**
     * A stage's tone: teal, amber, red, slate or grey.
     *
     * Tone is about urgency rather than category — amber means somebody must
     * act — so the board can be read at a glance without learning eleven
     * separate colours.
     */
    public static function tone(string $stage): string
    {
        return self::config()['stage_tones'][$stage] ?? 'teal';
    }

    /** @return string[] the sub-statuses this phase can hold */
    public static function subStatuses(string $phase): array
    {
        return self::config()['sub_statuses'][$phase] ?? [];
    }

    public static function proceedingTypes(): array
    {
        return self::config()['proceeding_types'];
    }

    public static function dispositionTypes(): array
    {
        return self::config()['disposition_types'];
    }

    /** What the Dispose dialog offers: Resolve, Escalate, Dismiss, Discard. */
    public static function disposeChoices(): array
    {
        return self::config()['dispose_choices'];
    }

    /**
     * Where a dispose choice lands.
     *
     * Returns null for anything not on the list, so an edited form field
     * cannot invent a destination.
     *
     * `verdict` is what the case will be recorded as once the Admin approves
     * — Resolved, Escalated, Dismissed or Discarded. It is carried from the
     * moment staff choose, rather than re-derived at approval time, so the
     * Admin approves the decision that was actually made.
     *
     * @return array{to: string, sub: ?string, verdict: ?string, needs_agency: bool}|null
     */
    public static function disposeDestination(string $choice): ?array
    {
        $def = self::config()['dispose_choices'][$choice] ?? null;
        if (!$def) {
            return null;
        }
        return [
            'to'           => $def['to'],
            'sub'          => $def['sub'] ?? null,
            'verdict'      => $def['verdict'] ?? null,
            'needs_agency' => !empty($def['needs_agency']),
        ];
    }

    /** How many days a Disposed case waits before it files itself away. */
    public static function archiveAfterDays(): int
    {
        return max(0, (int) (self::config()['archive_after_days'] ?? 30));
    }

    /**
     * Does this dialog refuse an entirely empty submission?
     *
     * Asked of the modal rather than the action, because the rule belongs to
     * the form: every action that opens the Validate dialog wants the same
     * answer, whichever phase offered the button.
     */
    public static function requiresInput(string $modal): bool
    {
        return in_array($modal, self::config()['requires_input'] ?? [], true);
    }

    /** The four things a monitoring update can be made of. */
    public static function monitoringInputs(): array
    {
        return self::config()['monitoring_inputs'];
    }

    /**
     * The extra filters the entry list offers for one stage.
     *
     * Sort, Show and Category are on every page and are not returned here.
     * A `null` option list means the seven proceeding types, which live in
     * their own config entry and would otherwise have to be repeated.
     *
     * @return array<string, array{label: string, options: array<string,string>}>
     */
    public static function stageFilters(string $stage): array
    {
        $out = [];
        foreach (self::config()['stage_filters'][$stage] ?? [] as $key => [$label, $options]) {
            if ($options === null) {
                $types   = array_keys(self::proceedingTypes());
                $options = array_combine($types, $types);
            }
            $out[$key] = ['label' => $label, 'options' => $options];
        }
        return $out;
    }

    /**
     * What a modal kind contains, beyond the note, camera and upload that
     * every one of them carries.
     *
     * @return string[]
     */
    public static function modalParts(string $kind): array
    {
        return self::config()['modals'][$kind] ?? [];
    }

    /**
     * The canonical definition of an action a fork may choose.
     *
     * Returns null for anything not on the list, so an edited form cannot
     * send a case somewhere no button offers.
     */
    public static function chosenAction(string $name): ?array
    {
        return self::config()['choose_targets'][$name] ?? null;
    }

    /**
     * The stages a newly logged incident may start in.
     *
     * A desk officer taking a walk-in already knows how far along it is.
     * Offering the later stages would let an incident be filed as Disposed
     * without anybody having done the work those stages represent.
     *
     * @return array<string, array{to:string, sub:?string, hint:string}>
     */
    public static function idlStatuses(): array
    {
        return self::config()['idl_statuses'];
    }

    /** Where one of those choices lands, or null if it names none. */
    public static function idlStatus(string $choice): ?array
    {
        return self::config()['idl_statuses'][$choice] ?? null;
    }

    /**
     * Where a "State As" choice sends the case.
     *
     * Scoped to the modal that asked, because Proceed and Complete use the
     * same control for different questions.
     */
    public static function stateAs(string $choice, string $modal = 'proceed'): ?array
    {
        return self::config()['state_as'][$modal][$choice] ?? null;
    }

    /** The options for "State As" on one modal. @return string[] */
    public static function stateAsChoices(string $modal = 'proceed'): array
    {
        return array_keys(self::config()['state_as'][$modal] ?? []);
    }

    /**
     * What Complete may conclude.
     *
     * Only the two verdicts a case reaches by being worked through. Discarded
     * and Dismissed describe cases that ended some other way and have their
     * own buttons, so offering all four here would let staff record an
     * outcome the case never actually had.
     */
    public static function disposeAs(): array
    {
        return self::config()['dispose_as'];
    }

    /** Where a re-categorisation lands, and what it demands. */
    public static function recategorize(): array
    {
        return self::config()['recategorize'];
    }

    public static function terminationTypes(): array
    {
        return self::config()['termination_types'];
    }

    public static function describe(string $phase): string
    {
        return self::config()['phases'][$phase]['description'] ?? '';
    }

    public static function exists(string $phase): bool
    {
        return isset(self::config()['phases'][$phase]);
    }

    /**
     * Does this stage apply to this kind of case?
     *
     * Two sources agree here: the stage's own `complaint_only` flag and the
     * `complaint_only_stages` list. The list is what the boards read, the
     * flag is what the action panel reads, and a stage missing from one but
     * not the other would show a card with no buttons.
     */
    public static function appliesTo(string $phase, string $caseType): bool
    {
        $def = self::config()['phases'][$phase] ?? null;
        if (!$def) {
            return false;
        }
        if ($caseType === 'complaint') {
            return true;
        }
        $only = self::config()['complaint_only_stages'] ?? [];
        return empty($def['complaint_only']) && !in_array($phase, $only, true);
    }

    // ── Actions ───────────────────────────────────────────────────────────

    /**
     * The buttons this role may press on a case in this phase.
     *
     * The sub-status matters in Proceedings and only there: an appointment
     * nobody has approved offers Edit and Cancel, while a scheduled one
     * offers Dispose and Monitor. Everywhere else the phase alone decides.
     *
     * An Admin inherits the employee's buttons unless the phase names its own
     * — Disposition does, because confirming a case out is the Admin's job.
     */
    public static function actions(string $phase, string $role,
                                   string $caseType = 'complaint',
                                   ?string $subStatus = null): array
    {
        $def = self::config()['phases'][$phase] ?? null;
        if (!$def || !self::appliesTo($phase, $caseType)) {
            return [];
        }

        // Proceedings splits its buttons by sub-status.
        if (isset($def['by_sub'])) {
            $sub = $subStatus ?? array_key_first($def['by_sub']);
            $branch = $def['by_sub'][$sub] ?? null;
            if (!$branch) {
                return [];
            }
            if (!empty($branch['complaint_only']) && $caseType !== 'complaint') {
                return [];
            }
            $def = $branch;
        }

        $actions = $def[$role] ?? [];

        // Admin and Superadmin fall back to the employee's buttons where the
        // phase does not single them out, so a phase gaining an action does
        // not have to be listed three times.
        if (!$actions && in_array($role, ['admin', 'superadmin'], true)) {
            $actions = $def['employee'] ?? [];
        }
        if (!$actions && $role === 'superadmin') {
            $actions = $def['admin'] ?? [];
        }

        // A few buttons belong to one tab only. Dismiss is the clear case:
        // a complaint is dismissed by the resident withdrawing it, which has
        // its own stage, while a staff-logged incident has no complainant to
        // withdraw and so needs the button on the working stages instead.
        return array_filter($actions, static function (array $a) use ($caseType) {
            $only = $a['only'] ?? null;
            return $only === null || $only === $caseType;
        });
    }

    /**
     * Resolve an action into the phase and sub-status it produces.
     *
     * 'same' means the case stays where it is and only the sub-status moves —
     * pressing Monitor while already Monitoring, for instance.
     *
     * @return array{phase: string, sub: ?string}|null
     */
    public static function destination(string $phase, string $action, string $role,
                                       string $caseType = 'complaint',
                                       ?string $subStatus = null): ?array
    {
        $actions = self::actions($phase, $role, $caseType, $subStatus);
        $def = $actions[$action] ?? null;
        if (!$def) {
            return null;
        }

        $to = $def['to'] ?? 'same';
        return [
            'phase' => $to === 'same' ? $phase : $to,
            // An explicit sub wins; otherwise moving phase clears the old one,
            // because a sub-status belongs to the phase that defined it.
            'sub'   => array_key_exists('sub', $def)
                ? $def['sub']
                : ($to === 'same' ? $subStatus : null),
        ];
    }

    /** Is this action allowed here, for this role? */
    public static function can(string $phase, string $action, string $role,
                               string $caseType = 'complaint', ?string $subStatus = null): bool
    {
        return isset(self::actions($phase, $role, $caseType, $subStatus)[$action]);
    }

    /**
     * Which modal an action opens.
     *
     * 'confirm' is the plain note-and-confirm box; the others are the richer
     * ones — validate, proceed, dispose, monitor.
     */
    public static function modal(string $phase, string $action, string $role,
                                 string $caseType = 'complaint', ?string $subStatus = null): string
    {
        $def = self::actions($phase, $role, $caseType, $subStatus)[$action] ?? [];
        return $def['modal'] ?? 'confirm';
    }

    // ── Presentation ──────────────────────────────────────────────────────

    /**
     * A phase's colours, reusing the existing status palette where the names
     * still line up so the boards do not suddenly look unfamiliar.
     */
    public static function colors(string $phase): array
    {
        // Follows the tone rather than the stage, so eleven stages need five
        // pairs rather than eleven. Anything unknown falls back to surface,
        // which is legible whatever it turns out to be.
        return match (self::tone($phase)) {
            'green' => ['var(--tone-green-bg)', 'var(--tone-green-fg)'],
            'amber' => ['var(--tone-amber-bg)', 'var(--tone-amber-fg)'],
            'red'   => ['var(--tone-red-bg)',   'var(--tone-red-fg)'],
            'slate' => ['var(--tone-slate-bg)', 'var(--tone-slate-fg)'],
            'grey'  => ['var(--tone-grey-bg)',  'var(--tone-grey-fg)'],
            default => ['var(--tone-teal-bg)',  'var(--tone-teal-fg)'],
        };
    }

    /**
     * How a phase reads to a resident.
     *
     * "Under Review" and "Disposition" are administrative words. A resident
     * asking after their complaint wants to know what is happening to it.
     */
    public static function forClient(string $phase, ?string $sub = null): string
    {
        return match ($phase) {
            'Pending'      => 'Naisumite na — hinihintay ang pagsusuri',
            'Under Review' => $sub === 'Responded'
                              ? 'May tanong ang barangay tungkol dito'
                              : 'Sinusuri ng barangay',
            // The resident is told somebody senior is looking, not which
            // internal queue it sits in.
            'Intervention' => 'Isinangguni sa administrador',
            'Validated'    => 'Tinanggap na — inihahanda ang aksyon',
            'Scheduling'   => $sub === 'Reschedule Requested'
                              ? 'Hinihintay ang pasya sa hiling ninyong ibang petsa'
                              : 'Inaayos ang petsa ng pagdinig',
            'Proceedings'  => 'May nakatakdang pagdinig',
            'Monitoring'   => 'Binabantayan ang resulta',
            'Withdrawal'   => 'Hinihintay ang pasya sa hiling ninyong iurong ito',
            // "Awaiting approval" would invite the question of whose, and the
            // answer is internal. What matters to the resident is that the
            // decision is made and being checked.
            'Approving'     => 'May pasya na — sinusuri bago ito tapusin',
            'Disposed'     => $sub ? 'Tapos na — ' . self::verdictForClient($sub) : 'Tapos na',
            'Archived'     => $sub ? 'Sarado — ' . self::verdictForClient($sub) : 'Sarado na',
            default        => $phase,
        };
    }

    /** The four verdicts, and the two non-verdicts, in the resident's words. */
    private static function verdictForClient(string $sub): string
    {
        return match ($sub) {
            'Resolved'  => 'naayos',
            'Escalated' => 'ipinasa sa tanggapan ng lungsod',
            'Dismissed' => 'itinigil',
            'Discarded' => 'hindi naipagpatuloy',
            'Invalid'   => 'hindi tinanggap',
            'Cancelled' => 'binawi ninyo',
            default     => strtolower($sub),
        };
    }
}
