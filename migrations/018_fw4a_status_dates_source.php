<?php
/**
 * Migration 018: tag tblfwfa_status_dates rows as manual or import.
 *
 * Run from project root:  php migrations/018_fw4a_status_dates_source.php
 * Idempotent. No rows are deleted.
 *
 * The ALTER this migration runs is:
 *
 *   ALTER TABLE `tblfwfa_status_dates`
 *     ADD COLUMN `source` ENUM('manual','import') NULL DEFAULT NULL
 *     AFTER `status_date`;
 *
 * Existing rows are classified from the pre-migration manual marker: rows with
 * a NULL created_at were added by the Add Status Date button, everything else
 * came from an import header. Import-only rows without history are then hidden
 * by fw4a_status_dates(); manual rows stay visible even without history.
 *
 * A legacy manual date that was inserted before this marker existed has a real
 * created_at and is classified as 'import'. To keep one visible, run:
 *
 *   UPDATE `tblfwfa_status_dates` SET `source` = 'manual'
 *   WHERE `status_date` = 'YYYY-MM-DD';
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 018: tblfwfa_status_dates.source ===\n";

$r = mysqli_query($con, "SHOW COLUMNS FROM `tblfwfa_status_dates` LIKE 'source'");
$hasSource = $r && mysqli_num_rows($r) > 0;
if ($r) mysqli_free_result($r);

if ($hasSource) {
    echo "source column already exists — skipped ALTER.\n";
} else {
    $sql = "ALTER TABLE `tblfwfa_status_dates`
            ADD COLUMN `source` ENUM('manual','import') NULL DEFAULT NULL
            AFTER `status_date`";
    if (!mysqli_query($con, $sql)) {
        echo 'FAILED adding source column: ' . mysqli_error($con) . "\n";
        exit(1);
    }
    echo "source column added.\n";
}

$backfill = "UPDATE `tblfwfa_status_dates`
             SET `source` = CASE WHEN `created_at` IS NULL THEN 'manual' ELSE 'import' END
             WHERE `source` IS NULL";
if (!mysqli_query($con, $backfill)) {
    echo 'FAILED backfill: ' . mysqli_error($con) . "\n";
    exit(1);
}
echo 'Rows classified: ' . mysqli_affected_rows($con) . "\n";

$counts = mysqli_query($con, "SELECT `source`, COUNT(*) c FROM `tblfwfa_status_dates` GROUP BY `source` ORDER BY `source`");
if ($counts) {
    while ($x = mysqli_fetch_assoc($counts)) {
        echo $x['source'] . '=' . $x['c'] . "\n";
    }
    mysqli_free_result($counts);
}

echo "Migration 018 complete.\n";
