<?php
/**
 * Migration 015: widen tblfwfa.contact_details to TEXT so imported coordinator
 * contact strings are not truncated at 255 characters.
 *
 * Run from project root: php migrations/015_fw4a_contact_details_text.php
 * Idempotent. No rows are deleted or truncated.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 015: contact_details TEXT ===\n";

$backup = 'tblfwfa_backup_before_contact_text_20261125';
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

$r = mysqli_query($con, "SHOW COLUMNS FROM `tblfwfa` LIKE 'contact_details'");
$col = mysqli_fetch_assoc($r);
if ($col && stripos($col['Type'], 'text') !== false) {
    echo "contact_details already TEXT — skipped.\n";
} else {
    if (!mysqli_query($con, 'ALTER TABLE `tblfwfa` MODIFY `contact_details` TEXT NULL')) {
        echo 'FAILED: ' . mysqli_error($con) . "\n";
        exit(1);
    }
    echo "contact_details changed to TEXT.\n";
}

echo "Migration 015 complete.\n";
