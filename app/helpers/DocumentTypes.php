<?php
/**
 * The document names offered on a given modal.
 *
 * One place to ask, so the form, the validator and the timeline cannot
 * disagree about what a legitimate label is.
 */
class DocumentTypes
{
    /**
     * Modals where no department is asked for.
     *
     * Respond, Undo and Edit do not file a department's paperwork — they
     * answer, reverse or correct something already on the case. Asking which
     * department it came from would invite an answer that means nothing.
     */
    private const NO_DEPARTMENT = ['Respond', 'Undo', 'Redo', 'Edit'];

    /** Respond attaches a reply, not a numbered page of a document. */
    private const NO_PAGE_NUMBER = ['Respond'];

    public static function asksDepartment(string $action): bool
    {
        return !in_array($action, self::NO_DEPARTMENT, true);
    }

    public static function asksPageNumber(string $action): bool
    {
        return !in_array($action, self::NO_PAGE_NUMBER, true);
    }

    /** 1 to 10. A document longer than that is filed as separate documents. */
    public static function pageNumbers(): array
    {
        return range(1, 10);
    }

    /**
     * @param string|null $phase the stage the case is in, where the same
     *                           action files different paperwork in different
     *                           stages — Confirm is the example.
     * @return array<int,string>
     */
    public static function forAction(string $action, ?string $verdict = null,
                                     ?string $phase = null): array
    {
        $map  = require APP_ROOT . '/config/documents.php';

        // The stage-specific list wins where one exists.
        $list = ($phase !== null && isset($map[$action . '@' . $phase]))
              ? $map[$action . '@' . $phase]
              : ($map[$action] ?? []);

        if (!$list) {
            return [];
        }

        // Complete is keyed by outcome rather than by action: a resolved case
        // and an escalated one file different paperwork.
        if (self::isKeyedByVerdict($list)) {
            return $verdict !== null ? ($list[$verdict] ?? []) : [];
        }

        return $list;
    }

    /**
     * Every name this action could ever accept, whatever the outcome.
     *
     * Used when checking a submitted label: the verdict travels in the same
     * POST and could be tampered with, so the check is against the union and
     * the outcome itself is validated separately, where it already is.
     */
    public static function allFor(string $action): array
    {
        $map = require APP_ROOT . '/config/documents.php';

        // Every list this action can use, in any stage — a submitted label is
        // checked against the union, because the stage travels in the same
        // request and is not proof of anything on its own.
        $names = [];
        foreach ($map as $key => $list) {
            if ($key !== $action && !str_starts_with($key, $action . '@')) {
                continue;
            }
            $names = array_merge($names,
                self::isKeyedByVerdict($list)
                    ? array_merge(...array_values($list))
                    : $list);
        }
        return array_values(array_unique($names));
    }

    /** Does this action's list depend on the outcome chosen? */
    private static function isKeyedByVerdict(array $list): bool
    {
        return $list !== [] && !array_is_list($list);
    }

    /** Is this a name the action is allowed to use? */
    public static function isValid(string $action, string $name): bool
    {
        return $name === '' || in_array($name, self::allFor($action), true);
    }
}
