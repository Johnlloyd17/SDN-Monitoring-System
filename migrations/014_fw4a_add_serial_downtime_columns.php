<?php
/**
 * Migration 014: add Serial Number and Downtime logs columns to tblfwfa.
 *
 * Run from project root: php migrations/014_fw4a_add_serial_downtime_columns.php
 * Idempotent. No rows are deleted or truncated.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 014: FW4A serial/downtime columns ===\n";

$backup = 'tblfwfa_backup_before_serial_downtime_20261125';
$exists = mysqli_query($con, "SHOW TABLES LIKE '$backup'");
if ($exists && mysqli_num_rows($exists) === 0) {
    if (!mysqli_query($con, "CREATE TABLE `$backup` LIKE `tblfwfa`")) {
        echo 'FAILED: ' . mysqli_error($con) . "\n";
        exit(1);
    }
    if (!mysqli_query($con, "INSERT INTO `$backup` SELECT * FROM `tblfwfa`")) {
        echo 'FAILED: ' . mysqli_error($con) . "\n";
        exit(1);
    }
    echo "Backup created: $backup.\n";
} else {
    echo "Backup already exists: $backup — left untouched.\n";
}

$columns = [];
$r = mysqli_query($con, 'SHOW COLUMNS FROM `tblfwfa`');
while ($x = mysqli_fetch_assoc($r)) $columns[$x['Field']] = true;

$adds = [
    'serial_number'  => "ALTER TABLE `tblfwfa` ADD COLUMN `serial_number` varchar(255) NULL AFTER `transfer_new_locations`",
    'downtime_logs' => "ALTER TABLE `tblfwfa` ADD COLUMN `downtime_logs` text NULL AFTER `link_type`",
];

foreach ($adds as $name => $sql) {
    if (isset($columns[$name])) {
        echo "$name already exists — skipped.\n";
        continue;
    }
    if (!mysqli_query($con, $sql)) {
        echo "FAILED adding $name: " . mysqli_error($con) . "\n";
        exit(1);
    }
    echo "$name added.\n";
}

echo "Migration 014 complete.\n";
