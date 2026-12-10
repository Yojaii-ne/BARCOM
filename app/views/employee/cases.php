<?php
/**
 * Employee Cases Board — the shared board, on this role's routes.
 *
 * A wrapper, not a copy. This file was a full duplicate of the board and had
 * drifted badly: it still rendered the old flat stat cards, linked to the
 * retired /cases/status/ route, and read $counts as a plain integer — which
 * the stage model no longer provides. Staff were looking at a different board
 * from the Admin, showing different numbers, and every board change had to be
 * made twice or it silently only reached one of them.
 */
$routePrefix = 'employee';
require VIEW_PATH . '/partials/cases_board.php';
