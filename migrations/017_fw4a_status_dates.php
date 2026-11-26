<?php
/**
 * Migration 017: remember every status date that appears in an imported
 * spreadsheet, even when every AM/PM cell under that date is blank.
 *
 * Run from project root:  php migrations/017_fw4a_status_dates.php
 * Idempotent. No existing table or data is removed.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 017: create tblfwfa_status_dates ===\n";

$exists = mysqli_query($con, "SHOW TABLES LIKE 'tblfwfa_status_dates'");
if ($exists && mysqli_num_rows($exists) > 0) {
    echo "Table already exists — skipped create.\n";
} else {
    $sql = "CREATE TABLE `tblfwfa_status_dates` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `status_date` date NOT NULL,
        `created_at` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_status_date` (`status_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!mysqli_query($con, $sql)) {
        echo 'FAILED creating table: ' . mysqli_error($con) . "\n";
        exit(1);
    }
    echo "Table created.\n";
}

$backfill = "INSERT INTO `tblfwfa_status_dates` (`status_date`, `created_at`)
             SELECT DISTINCT h.`status_date`, NOW()
             FROM `tblfwfa_status_history` h
             WHERE NOT EXISTS (
                 SELECT 1 FROM `tblfwfa_status_dates` d WHERE d.`status_date` = h.`status_date`
             )";
if (!mysqli_query($con, $backfill)) {
    echo 'FAILED backfill: ' . mysqli_error($con) . "\n";
    exit(1);
}

$c = mysqli_fetch_assoc(mysqli_query($con, 'SELECT COUNT(*) c FROM `tblfwfa_status_dates`'));
echo 'status_dates=' . $c['c'] . "\n";
echo "Migration 017 complete.\n";
