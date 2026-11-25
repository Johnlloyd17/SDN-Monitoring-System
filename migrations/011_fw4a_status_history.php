<?php
/**
 * Migration: Per-site, per-day status history for FW4A
 *
 * Creates `tblfwfa_status_history` so each AP can keep one status per
 * date + period (AM/PM). This replaces the hard-coded dated columns
 * for future tracking and allows new statuses to be added without
 * changing the table schema.
 *
 * No existing table or row is altered, dropped or deleted here.
 *
 * Run from project root:  php migrations/011_fw4a_status_history.php
 * Idempotent: safe to re-run.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 011: FW4A status history table ===\n";
$db = mysqli_query($con, "SELECT DATABASE()");
echo "Database: " . mysqli_fetch_row($db)[0] . "\n\n";

$sql = "CREATE TABLE IF NOT EXISTS `tblfwfa_status_history` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `fwfa_id` INT(11) NOT NULL,
  `status_date` DATE NOT NULL,
  `period` ENUM('AM','PM') NOT NULL,
  `status_type_id` INT(11) DEFAULT NULL,
  `status_updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `status_updated_by` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_fwfa_date_period` (`fwfa_id`, `status_date`, `period`),
  KEY `idx_status_date_period` (`status_date`, `period`),
  KEY `idx_status_type_id` (`status_type_id`),
  CONSTRAINT `fk_fwfa_sh_site` FOREIGN KEY (`fwfa_id`) REFERENCES `tblfwfa` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fwfa_sh_type` FOREIGN KEY (`status_type_id`) REFERENCES `fw4a_status_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$chk = mysqli_query($con, "SHOW TABLES LIKE 'tblfwfa_status_history'");
if ($chk && mysqli_num_rows($chk) > 0) {
    echo "SKIP: tblfwfa_status_history already exists — left untouched.\n";
} elseif (mysqli_query($con, $sql)) {
    echo "OK: created tblfwfa_status_history.\n";
} else {
    echo "FAILED: " . mysqli_error($con) . "\n";
    exit(1);
}

echo "\n=== Verification ===\n";
$expected = ['id', 'fwfa_id', 'status_date', 'period', 'status_type_id', 'status_updated_at', 'status_updated_by'];
$cols = [];
$r = mysqli_query($con, "SHOW COLUMNS FROM `tblfwfa_status_history`");
while ($c = mysqli_fetch_assoc($r)) {
    $cols[] = $c['Field'];
    echo "  " . $c['Field'] . " | " . $c['Type'] . " | " . $c['Null'] . "\n";
}
$missing = array_diff($expected, $cols);
echo "  missing columns: " . (empty($missing) ? 'none' : implode(', ', $missing)) . "\n";

$r = mysqli_query($con, "SELECT COUNT(*) c FROM `tblfwfa_status_history`");
echo "  rows: " . mysqli_fetch_assoc($r)['c'] . "\n";
echo "\nMigration 011 complete.\n";
