<?php
/**
 * Shared FW4A data-load helpers.
 *
 * Including this file also loads the database connection, so callers only need:
 *     require_once __DIR__ . '/fw4a_queries.php';
 *
 * All helpers are guarded so the file can be included from several places.
 */

require_once __DIR__ . '/../connection.php';

/** SQL expression: status type id of the latest filled AM/PM history row. */
if (!function_exists('fw4a_current_status_type_expr')) {
    function fw4a_current_status_type_expr($alias = 't')
    {
        $alias = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string)$alias) ? $alias : 't';
        return "(SELECT h.status_type_id FROM tblfwfa_status_history h WHERE h.fwfa_id = $alias.id "
            . "ORDER BY h.status_date DESC, (h.period = 'PM') DESC, h.id DESC LIMIT 1)";
    }
}

/** SQL expression: name of the current status, or NULL when no history exists. */
if (!function_exists('fw4a_current_status_name_expr')) {
    function fw4a_current_status_name_expr($alias = 't')
    {
        return '(SELECT st.name FROM fw4a_status_types st WHERE st.id = ' . fw4a_current_status_type_expr($alias) . ')';
    }
}

/** SQL expression: color of the current status, or NULL when no history exists. */
if (!function_exists('fw4a_current_status_color_expr')) {
    function fw4a_current_status_color_expr($alias = 't')
    {
        return '(SELECT st.color FROM fw4a_status_types st WHERE st.id = ' . fw4a_current_status_type_expr($alias) . ')';
    }
}

/** Display-only status date used when the FW4A table has no records. */
if (!defined('FW4A_PLACEHOLDER_STATUS_DATE')) {
    define('FW4A_PLACEHOLDER_STATUS_DATE', '2026-01-01');
}

/** All status dates from history and imported headers, including all-blank ones, oldest first. */
if (!function_exists('fw4a_status_dates')) {
    function fw4a_status_dates($con)
    {
        $hasRows = mysqli_query($con, "SELECT 1 FROM tblfwfa WHERE locality != '' LIMIT 1");
        $empty = !$hasRows || mysqli_num_rows($hasRows) === 0;
        if ($hasRows) mysqli_free_result($hasRows);
        if ($empty) return [FW4A_PLACEHOLDER_STATUS_DATE];

        $dates = [];
        $r = mysqli_query($con, 'SELECT status_date FROM tblfwfa_status_dates UNION SELECT DISTINCT status_date FROM tblfwfa_status_history ORDER BY status_date ASC');
        if ($r) {
            while ($x = mysqli_fetch_assoc($r)) $dates[] = $x['status_date'];
            mysqli_free_result($r);
        }
        if (empty($dates)) $dates[] = FW4A_PLACEHOLDER_STATUS_DATE;
        return $dates;
    }
}

/** Active status names and colors, in the configured sort order. */
if (!function_exists('fw4a_status_options')) {
    function fw4a_status_options($con)
    {
        $options = [];
        $r = mysqli_query($con, 'SELECT name, color FROM fw4a_status_types WHERE is_active = 1 ORDER BY sort_order');
        if ($r) {
            while ($x = mysqli_fetch_assoc($r)) $options[] = $x;
            mysqli_free_result($r);
        }
        return $options;
    }
}

/** History rows for a set of site ids, keyed by fwfa_id -> date -> period. */
if (!function_exists('fw4a_history_map')) {
    function fw4a_history_map($con, $ids)
    {
        $ids = array_values(array_unique(array_map('intval', (array)$ids)));
        $map = [];
        if (empty($ids)) return $map;
        $in = implode(',', $ids);
        $r = mysqli_query($con, "SELECT h.fwfa_id, h.status_date, h.period, hs.name AS status_name, "
            . "hs.color AS status_color, h.status_updated_at "
            . "FROM tblfwfa_status_history h LEFT JOIN fw4a_status_types hs ON hs.id = h.status_type_id "
            . "WHERE h.fwfa_id IN ($in) ORDER BY h.status_date, h.period");
        if ($r) {
            while ($x = mysqli_fetch_assoc($r)) {
                $map[$x['fwfa_id']][$x['status_date']][$x['period']] = [
                    'name' => $x['status_name'],
                    'color' => $x['status_color'],
                    'updated_at' => $x['status_updated_at'],
                ];
            }
            mysqli_free_result($r);
        }
        return $map;
    }
}
