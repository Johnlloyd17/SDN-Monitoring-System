<?php
/**
 * Migration 013: backfill tblfwfa_status_history from legacy dated columns.
 *
 * Reads the 7 legacy AM/PM status columns on tblfwfa (2026-10-06 through
 * 2026-10-15), resolves each value through fw4a_status_types, and inserts the
 * matching history rows. INSERT IGNORE keeps existing history untouched.
 *
 * No rows are dropped, deleted or truncated. A one-time backup of the history
 * table is created before the backfill.
 *
 * Run from project root: php migrations/013_fw4a_backfill_status_history.php
 * Idempotent: safe to re-run.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 013: FW4A status history backfill ===\n";

$dates = ['2026-10-06', '2026-10-07', '2026-10-08', '2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15'];

$parts = [];
foreach ($dates as $date) {
    $suffix = str_replace('-', '_', $date);
    foreach (['AM', 'PM'] as $period) {
        $col = "status_{$suffix}_" . strtolower($period);
        $parts[] = "SELECT id, '$date' AS status_date, '$period' AS period, `$col` AS status_name
                    FROM `tblfwfa`
                    WHERE `$col` IS NOT NULL AND `$col` <> ''";
    }
}
$union = implode("\nUNION ALL\n", $parts);

$expectedResult = mysqli_query($con, "SELECT COUNT(*) c FROM (
    SELECT d.status_name
    FROM ($union) d
    LEFT JOIN fw4a_status_types lt ON lt.name = d.status_name
    WHERE lt.id IS NOT NULL
) x");
$expected = intval(mysqli_fetch_assoc($expectedResult)['c']);
echo "Eligible legacy cells: $expected\n";

$backup = 'tblfwfa_status_history_backup_20261125';
$backupExists = mysqli_query($con, "SHOW TABLES LIKE '$backup'");
if ($backupExists && mysqli_num_rows($backupExists) === 0) {
    if (!mysqli_query($con, "CREATE TABLE `$backup` LIKE `tblfwfa_status_history`")) {
        echo "FAILED: could not create backup: " . mysqli_error($con) . "\n";
        exit(1);
    }
    if (!mysqli_query($con, "INSERT INTO `$backup` SELECT * FROM `tblfwfa_status_history`")) {
        echo "FAILED: could not copy backup rows: " . mysqli_error($con) . "\n";
        exit(1);
    }
    echo "Backup created: $backup.\n";
} else {
    echo "Backup already exists: $backup — left untouched.\n";
}

$insert = "INSERT IGNORE INTO `tblfwfa_status_history`
    (`fwfa_id`, `status_date`, `period`, `status_type_id`, `status_updated_at`, `status_updated_by`)
    SELECT d.id, d.status_date, d.period, lt.id, NOW(), 'legacy-backfill'
    FROM ($union) d
    LEFT JOIN fw4a_status_types lt ON lt.name = d.status_name
    WHERE lt.id IS NOT NULL";

if (!mysqli_query($con, $insert)) {
    echo "FAILED: " . mysqli_error($con) . "\n";
    exit(1);
}
$inserted = mysqli_affected_rows($con);
echo "Inserted: $inserted | already present: " . ($expected - $inserted) . "\n";

$r = mysqli_query($con, "SELECT status_date, COUNT(*) c FROM `tblfwfa_status_history` GROUP BY status_date ORDER BY status_date");
echo "--- history totals ---\n";
while ($x = mysqli_fetch_assoc($r)) echo "{$x['status_date']}={$x['c']}\n";
$total = mysqli_fetch_assoc(mysqli_query($con, 'SELECT COUNT(*) c FROM `tblfwfa_status_history`'));
echo 'total=' . $total['c'] . "\n";
echo "Migration 013 complete.\n";
