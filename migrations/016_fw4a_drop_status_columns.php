<?php
/**
 * Migration 016: finish the move to tblfwfa_status_history.
 *
 * Backs up both tables, verifies status history has been populated, then drops
 * the single-current-status and hard-coded dated status columns from tblfwfa.
 *
 * Run from project root:  php migrations/016_fw4a_drop_status_columns.php
 * Idempotent. Requires an explicit run; no data is deleted except column values
 * that are already preserved in the backups and in tblfwfa_status_history.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 016: drop tblfwfa status columns ===\n";

function fw4a_m16_backup($con, $source, $backup)
{
    $exists = mysqli_query($con, "SHOW TABLES LIKE '$backup'");
    if ($exists && mysqli_num_rows($exists) > 0) {
        echo "Backup already exists: $backup — left untouched.\n";
        return true;
    }
    if (!mysqli_query($con, "CREATE TABLE `$backup` LIKE `$source`")) {
        echo 'FAILED: ' . mysqli_error($con) . "\n";
        return false;
    }
    if (!mysqli_query($con, "INSERT INTO `$backup` SELECT * FROM `$source`")) {
        echo 'FAILED: ' . mysqli_error($con) . "\n";
        return false;
    }
    echo "Backup created: $backup.\n";
    return true;
}

if (!fw4a_m16_backup($con, 'tblfwfa', 'tblfwfa_backup_pre_status_drop_20261125')) exit(1);
if (!fw4a_m16_backup($con, 'tblfwfa_status_history', 'tblfwfa_history_backup_pre_drop_20261125')) exit(1);

$history = mysqli_fetch_assoc(mysqli_query($con, 'SELECT COUNT(*) c FROM tblfwfa_status_history'));
$sites = mysqli_fetch_assoc(mysqli_query($con, 'SELECT COUNT(*) c FROM tblfwfa'));
echo "Before drop: tblfwfa={$sites['c']}, history={$history['c']}\n";
if (intval($history['c']) === 0 && intval($sites['c']) > 0) {
    echo "ABORT: history is empty. Run the XLSX import first so statuses are stored in tblfwfa_status_history.\n";
    exit(1);
}

$columns = [];
$colResult = mysqli_query($con, 'SHOW COLUMNS FROM `tblfwfa`');
while ($c = mysqli_fetch_assoc($colResult)) $columns[] = $c['Field'];

$drop = [];
foreach (['status', 'status_type_id', 'status_updated_at', 'status_updated_by'] as $fixed) {
    if (in_array($fixed, $columns, true)) $drop[] = $fixed;
}
foreach ($columns as $name) {
    if (preg_match('/^status_\d{4}_\d{2}_\d{2}_(am|pm)$/i', $name) && !in_array($name, $drop, true)) {
        $drop[] = $name;
    }
}

if (empty($drop)) {
    echo "No status columns remain — skipped.\n";
} else {
    // Remove the FK on status_type_id before dropping the indexed column.
    $fk = mysqli_query($con, "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tblfwfa' AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = 'fk_tblfwfa_status_type' LIMIT 1");
    if ($fk && mysqli_fetch_assoc($fk)) {
        if (!mysqli_query($con, 'ALTER TABLE `tblfwfa` DROP FOREIGN KEY `fk_tblfwfa_status_type`')) {
            echo 'FAILED dropping status FK: ' . mysqli_error($con) . "\n";
            exit(1);
        }
        echo "Dropped FK fk_tblfwfa_status_type.\n";
    }
    $parts = [];
    foreach ($drop as $name) $parts[] = 'DROP COLUMN `' . $name . '`';
    if (!mysqli_query($con, 'ALTER TABLE `tblfwfa` ' . implode(', ', $parts))) {
        echo 'FAILED: ' . mysqli_error($con) . "\n";
        exit(1);
    }
    echo 'Dropped ' . count($drop) . " columns: " . implode(', ', $drop) . "\n";
}

$remaining = [];
$colResult = mysqli_query($con, 'SHOW COLUMNS FROM `tblfwfa`');
while ($c = mysqli_fetch_assoc($colResult)) {
    if ($c['Field'] === 'status' || strpos($c['Field'], 'status_') === 0) $remaining[] = $c['Field'];
}
echo 'Remaining status columns: ' . (empty($remaining) ? 'none' : implode(', ', $remaining)) . "\n";
echo "Migration 016 complete.\n";
