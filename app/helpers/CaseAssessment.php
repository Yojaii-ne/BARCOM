<?php
/**
 * CaseAssessment — the department, case type, severity, office and complaint
 * form for one case, as the AI drafted it and as staff verify it.
 *
 *   draft      written automatically when a case is filed: from the AI when it
 *              is on and allowed to see the case, otherwise from the keyword
 *              engine and the case_classes keywords. A draft is never official.
 *   approved   a staff member checked it, edited what was wrong, and signed
 *              off. Only then does the form print without the DRAFT mark and
 *              become available to the resident.
 *
 * The AI's own answer is kept untouched in ai_snapshot, so what the model said
 * and what staff approved can always be compared.
 */
class CaseAssessment
{
    public const SEVERITIES = ['Low', 'Moderate', 'High', 'Critical'];

    /** Form fields, in the order they print. key => label */
    public const FIELDS = [
        'complainant_name'    => 'Complainant',
        'complainant_address' => 'Complainant address',
        'complainant_contact' => 'Complainant contact no.',
        'respondent_name'     => 'Respondent',
        'respondent_address'  => 'Respondent address',
        'witnesses'           => 'Witnesses',
        'incident_date'       => 'Date of incident',
        'incident_time'       => 'Time of incident',
        'incident_location'   => 'Place of incident',
        'statement'           => 'Statement of facts',
        'relief_sought'       => 'Relief sought',
    ];

    /** Words that push a case to Critical whatever its class says. */
    private const CRITICAL_WORDS = ['baril', 'gun', 'saksak', 'sinaksak', 'stab', 'patay',
        'pinatay', 'dying', 'naghihingalo', 'dugo', 'bleeding', 'hostage', 'sunog', 'fire',
        'ginahasa', 'rape', 'kidnap', 'dinukot'];

    // ── Reference lists ──────────────────────────────────────────────────

    /** The departments the barangay handles itself. */
    public static function departments(): array
    {
        return Database::all(
            "SELECT id, name, department, is_confidential FROM categories
              WHERE in_scope = 1 AND is_active = 1 ORDER BY sort_order, name");
    }

    /** category_id => [ {name, severity, office, keywords}, … ] */
    /** Remembered for the request: a list page asks once per row. */
    private static ?array $classCache = null;

    public static function classes(): array
    {
        if (self::$classCache !== null) return self::$classCache;
        $out = [];
        foreach (Database::all(
            "SELECT category_id, name, severity, office, keywords FROM case_classes
              WHERE is_active = 1 ORDER BY category_id, sort_order, name") as $r) {
            $out[(int) $r['category_id']][] = $r;
        }
        return self::$classCache = $out;
    }

    public static function inScope(?int $categoryId): bool
    {
        return $categoryId && (bool) Database::scalar(
            "SELECT in_scope FROM categories WHERE id = ? AND is_active = 1", [$categoryId]);
    }

    // ── Drafting ─────────────────────────────────────────────────────────

    /**
     * Write the draft for a newly filed case. Never throws: filing must not
     * fail because a draft could not be written.
     *
     * @param array|null $ai  the 'assessment' part of AiCategorizer::suggest()
     */
    public static function draft(int $complaintId, ?array $ai = null): void
    {
        try {
            $c = Database::one("SELECT * FROM complaints WHERE id = ?", [$complaintId]);
            if (!$c || ($c['form_status'] ?? 'none') === 'approved') {
                return;
            }

            $base  = self::baseline($c);
            $local = self::localGuess($c);

            $class    = $local['class'];
            $severity = $local['severity'];
            $office   = $local['office'];
            $fields   = $base;

            if ($ai) {
                $class    = $ai['case_class']         ?: $class;
                $severity = $ai['severity']           ?: $severity;
                $office   = $ai['recommended_office'] ?: $office;
                // Structured data the resident typed wins; the AI only fills
                // what is still blank — plus the two fields it writes itself.
                foreach ((array) ($ai['fields'] ?? []) as $k => $v) {
                    $v = trim((string) $v);
                    if ($v === '' || !isset(self::FIELDS[$k])) continue;
                    if (in_array($k, ['statement', 'relief_sought'], true) || trim((string) ($fields[$k] ?? '')) === '') {
                        $fields[$k] = $v;
                    }
                }
            }

            // Danger words override a mild class: a "noise" report that says
            // somebody has a gun is not Low.
            if (self::hasCriticalWords((string) $c['narration'])) {
                $severity = 'Critical';
            }

            Database::run(
                "UPDATE complaints
                    SET case_class = ?, case_severity = ?, recommended_office = ?,
                        form_data = ?, ai_snapshot = ?, form_status = 'draft'
                  WHERE id = ? AND form_status <> 'approved'",
                [
                    $class ? mb_substr($class, 0, 80) : null,
                    in_array($severity, self::SEVERITIES, true) ? $severity : null,
                    $office ? mb_substr($office, 0, 160) : null,
                    json_encode($fields, JSON_UNESCAPED_UNICODE),
                    $ai ? json_encode($ai, JSON_UNESCAPED_UNICODE) : null,
                    $complaintId,
                ]
            );
        } catch (Throwable $e) {
            // Staff can still fill the form by hand from the case page.
        }
    }

    /** What is already known from the filing itself. */
    public static function baseline(array $c): array
    {
        $f = array_fill_keys(array_keys(self::FIELDS), '');

        $people = Database::all(
            "SELECT p.full_name, p.address, p.contact_no, r.role
               FROM case_person_roles r JOIN case_persons p ON p.id = r.person_id
              WHERE r.complaint_id = ? ORDER BY r.id", [(int) $c['id']]);

        $names = ['complainant' => [], 'respondent' => [], 'witness' => []];
        foreach ($people as $p) {
            $role = $p['role'];
            if (!isset($names[$role])) continue;
            $names[$role][] = $p['full_name'];
            if ($role === 'complainant') {
                $f['complainant_address'] = $f['complainant_address'] ?: (string) $p['address'];
                $f['complainant_contact'] = $f['complainant_contact'] ?: (string) $p['contact_no'];
            }
            if ($role === 'respondent') {
                $f['respondent_address'] = $f['respondent_address'] ?: (string) $p['address'];
            }
        }
        if (!$names['complainant'] && !empty($c['complainant_id'])) {
            $u = Database::one("SELECT first_name, last_name, address FROM users WHERE id = ?",
                               [(int) $c['complainant_id']]);
            if ($u) {
                $names['complainant'][] = trim($u['first_name'] . ' ' . $u['last_name']);
                $f['complainant_address'] = $f['complainant_address'] ?: (string) $u['address'];
            }
        }
        if (!$names['respondent'] && !empty($c['respondent_name'])) {
            $names['respondent'][] = $c['respondent_name'];
        }

        $f['complainant_name']  = implode(', ', array_unique($names['complainant']));
        $f['respondent_name']   = implode(', ', array_unique($names['respondent']));
        $f['witnesses']         = implode(', ', array_unique($names['witness']));
        $f['incident_date']     = (string) ($c['incident_date'] ?? '');
        $f['incident_time']     = !empty($c['incident_time']) ? substr((string) $c['incident_time'], 0, 5) : '';
        $f['incident_location'] = (string) ($c['incident_location'] ?? '');
        $f['statement']         = trim((string) $c['narration']);

        return array_map(fn($v) => trim((string) $v), $f);
    }

    /** Keyword guess at the case type — what the draft uses with the AI off. */
    public static function localGuess(array $c): array
    {
        $cat  = (int) ($c['category_id'] ?? 0);
        $best = self::matchClass($cat, (string) ($c['narration'] ?? ''));

        $severity = $best['severity'] ?? match ($c['severity'] ?? '') {
            'HIGH' => 'High', 'LOW' => 'Low', default => 'Moderate',
        };

        $office = $best['office'] ?? (self::inScope($cat)
            ? (string) Database::scalar("SELECT department FROM categories WHERE id = ?", [$cat])
            : 'Refer to the City (outside barangay scope)');

        return ['class' => $best['name'] ?? null, 'severity' => $severity, 'office' => $office];
    }

    /** The case-type row whose keywords the narration hits most, or null. */
    private static function matchClass(int $categoryId, string $narration): ?array
    {
        $text = mb_strtolower($narration);
        $best = null; $bestHits = 0;
        foreach (self::classes()[$categoryId] ?? [] as $row) {
            $hits = 0;
            foreach (array_filter(array_map('trim', explode(',', (string) $row['keywords']))) as $kw) {
                if ($kw !== '' && str_contains($text, mb_strtolower($kw))) $hits++;
            }
            if ($hits > $bestHits) { $best = $row; $bestHits = $hits; }
        }
        return $best;
    }

    /**
     * The case type the keywords point to, for the live Auto-categorization
     * panel while a narration is being typed. Null when no type matches yet.
     */
    public static function guessClass(?int $categoryId, string $text): ?string
    {
        if (!$categoryId || trim($text) === '') return null;
        return self::matchClass((int) $categoryId, $text)['name'] ?? null;
    }

    /**
     * Give case rows that have no case type yet the one their keywords point
     * to, and keep it, so a Pending case shows its type like any other. Cases
     * filed before case types existed are filled the first time they are
     * listed. Never touches a form staff have already decided, and never
     * replaces a type that is already set.
     */
    public static function withTypes(array $rows): array
    {
        foreach ($rows as &$r) {
            $r = self::withType($r);
        }
        unset($r);
        return $rows;
    }

    public static function withType(?array $r): ?array
    {
        if (!$r || trim((string) ($r['case_class'] ?? '')) !== '' || empty($r['category_id'])
            || !in_array($r['form_status'] ?? 'none', ['none', 'draft'], true)
            || !array_key_exists('narration', $r)) {
            return $r;
        }
        $type = self::guessClass((int) $r['category_id'], (string) $r['narration']);
        if ($type !== null) {
            try {
                Database::run(
                    "UPDATE complaints SET case_class = ?
                      WHERE id = ? AND (case_class IS NULL OR case_class = '')
                        AND form_status IN ('none','draft')", [$type, (int) $r['id']]);
                $r['case_class'] = $type;
            } catch (Throwable $e) {
                // A list must still render if the write is refused.
            }
        }
        return $r;
    }

    /**
     * The category changed: a type that belongs to the old category no
     * longer fits, so it is read again for the new one. A decided form keeps
     * its type; a type typed by hand that the new category also lists stays.
     */
    public static function refreshClass(int $complaintId): void
    {
        $c = Database::one("SELECT id, category_id, narration, case_class, form_status
                              FROM complaints WHERE id = ?", [$complaintId]);
        if (!$c || !in_array($c['form_status'], ['none', 'draft'], true)) return;
        $current = mb_strtolower(trim((string) $c['case_class']));
        foreach (self::classes()[(int) $c['category_id']] ?? [] as $row) {
            if ($current !== '' && mb_strtolower($row['name']) === $current) return;
        }
        Database::run("UPDATE complaints SET case_class = ? WHERE id = ?",
            [self::guessClass((int) $c['category_id'], (string) $c['narration']), $complaintId]);
    }

    /**
     * The case type picked in an action pop-up. Only before the form is
     * decided; only a type of the case's own category is accepted; '' means
     * "automatic" — read it from the narration. Returns the type now set, or
     * null when nothing was changed.
     */
    public static function setTypeFromAction(int $complaintId, string $type): ?string
    {
        $c = Database::one("SELECT id, category_id, narration, case_class, form_status, phase
                              FROM complaints WHERE id = ?", [$complaintId]);
        if (!$c || !in_array($c['form_status'], ['none', 'draft'], true)) return null;

        $type  = trim($type);
        $names = array_column(self::classes()[(int) $c['category_id']] ?? [], 'name');
        if ($type === '') {
            $type = (string) self::guessClass((int) $c['category_id'], (string) $c['narration']);
        } elseif (!in_array($type, $names, true) && strcasecmp($type, (string) $c['case_class']) !== 0) {
            return null;                       // not a type of this category
        }
        Database::run("UPDATE complaints SET case_class = ? WHERE id = ?", [$type !== '' ? $type : null, $complaintId]);
        return $type;
    }

    public static function hasCriticalWords(string $text): bool
    {
        $text = mb_strtolower($text);
        foreach (self::CRITICAL_WORDS as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . '\b/u', $text)) return true;
        }
        return false;
    }

    // ── Reading ──────────────────────────────────────────────────────────

    /** Everything the panel and the printed form need, for one case row. */
    public static function forCase(array $c): array
    {
        $fields = json_decode((string) ($c['form_data'] ?? ''), true);
        if (!is_array($fields)) {
            $fields = self::baseline($c);
        }
        $fields += array_fill_keys(array_keys(self::FIELDS), '');

        $approver = !empty($c['form_approved_by'])
            ? Database::one("SELECT CONCAT(first_name, ' ', last_name) AS name, position
                               FROM users WHERE id = ?", [(int) $c['form_approved_by']])
            : null;

        return [
            'status'      => $c['form_status'] ?? 'none',
            'in_scope'    => self::inScope((int) ($c['category_id'] ?? 0)),
            'class'       => $c['case_class'] ?? null,
            'severity'    => $c['case_severity'] ?? null,
            'office'      => $c['recommended_office'] ?? null,
            'fields'      => $fields,
            'ai'          => json_decode((string) ($c['ai_snapshot'] ?? ''), true) ?: null,
            'approver'    => $approver,
            'approved_at' => $c['form_approved_at'] ?? null,
            'invalid_reason' => $c['form_invalid_reason'] ?? null,
        ];
    }

    // ── Staff verification ───────────────────────────────────────────────

    /**
     * Save staff edits; approve if asked. Returns an error message or null.
     *
     * A change of department goes through Complaint::recategorize(), the same
     * path as the Recategorize action, so confidentiality, the desk links and
     * the timeline all follow it.
     */
    public static function save(int $complaintId, array $in, bool $approve): ?string
    {
        $c = Database::one("SELECT * FROM complaints WHERE id = ?", [$complaintId]);
        if (!$c) return 'Case not found.';

        $deptId   = (int) ($in['department_id'] ?? 0);
        $class    = mb_substr(trim((string) ($in['case_class'] ?? '')), 0, 80);
        $severity = (string) ($in['case_severity'] ?? '');
        $office   = mb_substr(trim((string) ($in['recommended_office'] ?? '')), 0, 160);

        // Problems are collected rather than returned at once: returning
        // early used to throw away everything else the staff member typed,
        // which looked exactly like "the form does not save".
        $warn = [];
        if ($severity !== '' && !in_array($severity, self::SEVERITIES, true)) {
            $severity = (string) ($c['case_severity'] ?? '');
            $warn[] = 'the severity was not valid and was left unchanged';
        }
        if ($deptId && !self::inScope($deptId)) {
            $deptId = 0;
            $warn[] = 'that department is handled by the City, so the department was left unchanged';
        }

        $fields = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $limit = in_array($k, ['statement', 'relief_sought'], true) ? 5000 : 255;
            $fields[$k] = mb_substr(trim((string) ($in['f_' . $k] ?? '')), 0, $limit);
        }
        if ($fields['incident_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fields['incident_date'])) {
            $fields['incident_date'] = '';
            $warn[] = 'the date of incident was not a valid date and was cleared';
        }

        $missing = [];
        if ($approve) {
            if ($class === '')                  $missing[] = 'case type';
            if ($severity === '')               $missing[] = 'severity';
            if ($fields['complainant_name'] === '') $missing[] = 'complainant';
            if ($fields['statement'] === '')    $missing[] = 'statement of facts';
            // Still saved — as a draft — so nothing typed is lost.
            if ($missing) $approve = false;
        }

        $complaints = new Complaint();
        if ($deptId && $deptId !== (int) $c['category_id']) {
            $complaints->recategorize($complaintId, $deptId, 'Staff verification of the case assessment');
        }

        Database::run(
            "UPDATE complaints
                SET case_class = ?, case_severity = ?, recommended_office = ?, form_data = ?,
                    form_status = ?, form_approved_by = ?, form_approved_at = ?
              WHERE id = ?",
            [
                $class ?: null, $severity ?: null, $office ?: null,
                json_encode($fields, JSON_UNESCAPED_UNICODE),
                $approve ? 'approved' : 'draft',
                $approve ? Auth::id() : null,
                $approve ? date('Y-m-d H:i:s') : null,
                $complaintId,
            ]
        );

        $label = trim(($class ?: 'Unclassified') . ' · ' . ($severity ?: '—'));
        $complaints->addUpdate($complaintId, 'assessment', null, null, null,
            $approve ? "Case assessment approved — {$label}. The complaint form is now official."
                     : "Case assessment saved as draft — {$label}.",
            null, null,
            $approve ? 'Complaint form approved' : 'Case assessment edited');

        if ($missing) {
            return 'Your changes were saved as a draft, but it was NOT approved. Fill in: '
                 . implode(', ', $missing) . ', then press Approve again.';
        }
        if ($warn) {
            return 'Saved, but ' . implode('; ', $warn) . '.';
        }
        return null;
    }

    /**
     * Invalidate the complaint form: staff found it not valid. The reason is
     * kept and shown to the resident. Staff edits typed before pressing
     * Invalidate are saved too, so nothing they wrote is lost.
     */
    public static function invalidate(int $complaintId, array $in, string $reason): ?string
    {
        $reason = mb_substr(trim($reason), 0, 500);
        if ($reason === '') {
            return 'Isulat po kung bakit ini-invalidate ang form na ito.';
        }
        // Keep whatever was edited, as a draft first.
        self::save($complaintId, $in, false);

        Database::run(
            "UPDATE complaints
                SET form_status = 'invalidated', form_invalid_reason = ?,
                    form_approved_by = ?, form_approved_at = NOW()
              WHERE id = ?",
            [$reason, Auth::id(), $complaintId]);
        (new Complaint())->addUpdate($complaintId, 'assessment', null, null, null,
            'Complaint form invalidated: ' . $reason, null, null, 'Complaint form invalidated');
        return null;
    }

    /** Back to draft, so an approved or invalidated form can be corrected. */
    public static function reopen(int $complaintId): void
    {
        Database::run(
            "UPDATE complaints SET form_status = 'draft', form_approved_by = NULL, form_approved_at = NULL,
                    form_invalid_reason = NULL
              WHERE id = ?", [$complaintId]);
        (new Complaint())->addUpdate($complaintId, 'assessment', null, null, null,
            'Complaint form returned to draft for correction.', null, null, 'Complaint form reopened');
    }
}
