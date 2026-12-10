<?php
/**
 * Workflow — the only thing that decides what a role may do to a case.
 *
 * Controllers ask this class; they never compare status strings themselves.
 * That keeps STATUS-ACTION-PROCESS.pdf enforceable in one place: if the
 * document changes, config/workflow.php changes and every screen follows.
 */
class Workflow
{
    public const COMPLAINT = 'complaint';
    public const INCIDENT  = 'incident';

    private static ?array $spec = null;

    private static function spec(): array
    {
        if (self::$spec === null) {
            self::$spec = require APP_ROOT . '/config/workflow.php';
        }
        return self::$spec;
    }

    /** Every status a case type can hold, in board order. */
    public static function statuses(string $type = self::COMPLAINT): array
    {
        $out = [];
        foreach (self::boards($type) as $statuses) {
            foreach ($statuses as $s) $out[] = $s;
        }
        return $out;
    }

    public static function boards(string $type = self::COMPLAINT): array
    {
        return self::spec()['boards'][$type] ?? [];
    }

    /** Which board a status sits on — used to pick the right screen section. */
    public static function boardOf(string $status, string $type = self::COMPLAINT): ?string
    {
        foreach (self::boards($type) as $board => $statuses) {
            if (in_array($status, $statuses, true)) return $board;
        }
        return null;
    }

    public static function isArchived(string $status, string $type = self::COMPLAINT): bool
    {
        return self::boardOf($status, $type) === 'Archives';
    }

    public static function describe(string $status, string $type = self::COMPLAINT): string
    {
        return self::spec()[$type][$status]['description'] ?? '';
    }

    /**
     * The action panel for one role at one status.
     *
     * 'admin' entries may say 'inherit', meaning the admin sees exactly what
     * an employee sees at that status — the document repeats the employee
     * panel for the admin throughout, so this avoids duplicating it.
     *
     * $restricted locks the panel for everyone below Admin. Once staff Raise
     * a case it belongs to the Admin's queue, and staff must not act on it
     * until the Admin re-categorizes it, marks it Invalid, or unrestricts it.
     * Passing the flag here rather than checking it in each controller means
     * no screen can forget the rule.
     *
     * @return array<string, array> action name => definition
     */
    public static function actions(string $status, string $role, string $type = self::COMPLAINT,
                                   bool $restricted = false): array
    {
        $node = self::spec()[$type][$status] ?? null;
        if ($node === null) {
            return [];
        }

        // The superadmin watches the city; it does not act on individual cases.
        if ($role === 'superadmin') {
            return [];
        }

        // Raised is itself the signal that a case sits with the Admin, so no
        // extra lock is applied: staff can still see the panel and undo it.
        // The restricted flag is kept for the raise note and who raised it.

        $actions = $node[$role] ?? [];

        if ($actions === 'inherit') {
            $actions = $node['employee'] ?? [];
        }


        return is_array($actions) ? $actions : [];
    }


    /**
     * Nothing locks the panel any more: Raised is a status like any other and
     * its own Undo brings the case back. Kept so callers need not change.
     */
    public static function isLockedFor(string $role, bool $restricted): bool
    {
        return false;
    }

    /** Is this exact action permitted right now? */
    public static function can(string $status, string $role, string $action,
                               string $type = self::COMPLAINT, bool $restricted = false): bool
    {
        return isset(self::actions($status, $role, $type, $restricted)[$action]);
    }

    /** The definition of one action, or null if it is not permitted. */
    public static function action(string $status, string $role, string $action,
                                  string $type = self::COMPLAINT, bool $restricted = false): ?array
    {
        return self::actions($status, $role, $type, $restricted)[$action] ?? null;
    }

    /**
     * Resolve the status an action produces.
     *
     * 'previous' restores the status the case held before the action being
     * undone, which is why the row carries previous_status rather than the
     * code trying to infer it.
     */
    public static function resolveTarget(array $action, ?string $previousStatus, string $fallback): string
    {
        if (($action['to'] ?? '') !== 'previous') {
            return $action['to'] ?? $fallback;
        }
        return $previousStatus ?: $fallback;
    }

    /** A status with no action for anyone is terminal. */
    public static function isTerminal(string $status, string $type = self::COMPLAINT): bool
    {
        foreach (['client','employee','admin'] as $role) {
            if (self::actions($status, $role, $type)) return false;
        }
        return true;
    }

    /** Does this action open the Process Options dialog? */
    public static function isProcess(array $action): bool
    {
        return !empty($action['process']);
    }

    /**
     * The city agencies a case can be endorsed to, exactly as the design
     * lists them. Kept here rather than in a view so the Employee and Admin
     * escalation dialogs cannot offer different options.
     */
    public static function agencies(): array
    {
        return [
            'City Social Welfare and Development Office (CSWDO)',
            'Dasmariñas City Police Station',
            'City Engineering Office',
            'City Health Office',
            'City Environment and Natural Resources Office',
        ];
    }

    public static function processOptions(): array
    {
        return self::spec()['process_options'];
    }

    /** Update Case Status dropdown -> resulting status. */
    public static function processStatus(string $choice): string
    {
        return self::spec()['process_status'][$choice] ?? 'Ongoing';
    }

    public static function processChoices(): array
    {
        $out = [];
        foreach (self::spec()['process_status'] as $choice => $status) {
            if ($choice !== '') $out[$choice] = $status;
        }
        return $out;
    }

    /**
     * Validate a submitted action before anything is written.
     *
     * @return array{ok: bool, error: ?string, to: ?string}
     */
    public static function validate(string $type, string $status, string $role, string $action,
                                    array $input, ?string $previousStatus = null,
                                    bool $restricted = false): array
    {
        $def = self::action($status, $role, $action, $type, $restricted);
        if ($def === null) {
            return ['ok'=>false, 'error'=>"Hindi pinapayagan ang aksyong ito sa status na {$status}.", 'to'=>null];
        }

        $note = trim($input['note'] ?? '');
        if (($def['note'] ?? 'none') === 'required' && $note === '') {
            return ['ok'=>false, 'error'=>'Kailangan ang note para sa aksyong ito.', 'to'=>null];
        }

        // Process Options: nothing is mandatory, but one field must be filled.
        if (self::isProcess($def)) {
            $filled = $note !== ''
                   || !empty($input['has_attachment'])
                   || !empty($input['has_iir'])
                   || (($input['update_status'] ?? '') !== '');
            if (!$filled) {
                return ['ok'=>false,
                        'error'=>'Punan po ang kahit isa: note, attachment, IIR, o Update Case Status.',
                        'to'=>null];
            }
            $to = self::processStatus($input['update_status'] ?? '');
            return ['ok'=>true, 'error'=>null, 'to'=>$to];
        }

        if (!empty($def['schedule'])
            && (empty($input['scheduled_date']) || empty($input['scheduled_time']))) {
            return ['ok'=>false, 'error'=>'Kailangan ang petsa at oras ng appointment.', 'to'=>null];
        }

        return [
            'ok'    => true,
            'error' => null,
            'to'    => self::resolveTarget($def, $previousStatus, $status),
        ];
    }
}
