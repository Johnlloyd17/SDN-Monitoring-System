<?php
/**
 * Migration 012: add "No Data" to the legacy tblfwfa.status ENUM.
 *
 * The lookup table (fw4a_status_types) and the FW4A AJAX/import validators
 * already accept "No Data"; this only aligns the legacy ENUM column.
 * All existing ENUM values are preserved and "No Data" is appended last so
 * existing numeric ENUM indexes are not shifted.
 *
 * No rows are dropped, deleted or truncated. A one-time backup table is
 * created before the ALTER.
 *
 * Run from project root: php migrations/012_fw4a_add_no_data_status_enum.php
 * Idempotent: safe to re-run.
 */

require __DIR__ . '/../pages/connection.php';

echo "=== Migration 012: FW4A status ENUM + No Data ===\n";

$table = 'tblfwfa';
$colResult = mysqli_query($con, "SHOW COLUMNS FROM `$table` LIKE 'status'");
$col = $colResult ? mysqli_fetch_assoc($colResult) : null;
if (!$col) {
    echo "FAILED: `status` column not found in `$table`.\n";
    exit(1);
}

$currentType = $col['Type'];
echo "Current type: $currentType\n";

if (stripos($currentType, "'No Data'") !== false) {
    echo "SKIP: 'No Data' is already in the ENUM — table left untouched.\n";
    exit(0);
}

preg_match_all("/'((?:[^']|'')*)'/", $currentType, $matches);
$values = array_map(function ($v) { return str_replace("''", "'", $v); }, $matches[1]);
if (empty($values)) {
    echo "FAILED: could not read ENUM values from `$currentType`.\n";
    exit(1);
}
$values[] = 'No Data';

// One-time backup before ALTER.
$backup = 'tblfwfa_backup_no_data_enum_20261125';
$backupExists = mysqli_query($con, "SHOW TABLES LIKE '$backup'");
if ($backupExists && mysqli_num_rows($backupExists) === 0) {
    if (!mysqli_query($con, "CREATE TABLE `$backup` LIKE `$table`")) {
        echo "FAILED: could not create backup table: " . mysqli_error($con) . "\n";
        exit(1);
    }
    if (!mysqli_query($con, "INSERT INTO `$backup` SELECT * FROM `$table`")) {
        echo "FAILED: could not copy rows into backup: " . mysqli_error($con) . "\n";
        exit(1);
    }
    $bc = mysqli_fetch_assoc(mysqli_query($con, "SELECT COUNT(*) c FROM `$backup`"));
    echo "Backup created: $backup ({$bc['c']} rows).\n";
} else {
    echo "Backup already exists: $backup — left untouched.\n";
}

$quoted = array_map(function ($v) use ($con) {
    return "'" . mysqli_real_escape_string($con, $v) . "'";
}, $values);
$enumList = implode(',', $quoted);

$sql = "ALTER TABLE `$table` MODIFY COLUMN `status` ENUM($enumList) DEFAULT NULL";
if (!mysqli_query($con, $sql)) {
    echo "FAILED: " . mysqli_error($con) . "\n";
    exit(1);
}
echo "OK: `status` ENUM updated.\n";

$verify = mysqli_query($con, "SHOW COLUMNS FROM `$table` LIKE 'status'");
$vcol = mysqli_fetch_assoc($verify);
echo "New type: {$vcol['Type']}\n";

$count = mysqli_fetch_assoc(mysqli_query($con, "SELECT COUNT(*) c FROM `$table`"));
$noData = mysqli_fetch_assoc(mysqli_query($con, "SELECT COUNT(*) c FROM `$table` WHERE `status` = 'No Data'"));
echo "Rows: {$count['c']} | legacy status='No Data': {$noData['c']}\n";
echo "Migration 012 complete.\n";
