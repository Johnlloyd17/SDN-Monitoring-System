<?php
// Check status values in spreadsheet vs database enum
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'dict_proj';
$port = 3306;

$con = mysqli_connect('localhost', 'root', '', 'dict_proj', 3306) or die(mysqli_connect_error());
mysqli_set_charset($con, 'utf8mb4');

echo "=== STATUS ENUM CHECK ===\n\n";

// 1. Database enum values
echo "1. DATABASE ENUM VALUES:\n";
$r = mysqli_query($con, "SHOW COLUMNS FROM tblfwfa LIKE 'status'");
$row = mysqli_fetch_assoc($r);
echo "  DB Enum: " . $row['Type'] . "\n\n";

// 2. Spreadsheet status values
echo "2. SPREADSHEET STATUS VALUES (unique):\n";
$filePath = 'uploads/fw4a/sdn_fw4a_v2.xlsx';
$zip = new ZipArchive();
if ($zip->open($filePath) !== true) { die("Unable to open XLSX"); }
$shared = [];
$x = $zip->getFromName('xl/sharedStrings.xml');
if ($x !== false) { $sx = @simplexml_load_string($x); if ($sx) foreach ($sx->si as $si) { if (isset($si->t)) $shared[] = (string)$si->t; else { $t = ''; foreach ($si->r as $r) $t .= (string)$r->t; $shared[] = $t; } } }
$sheets = [];
$wb = @simplexml_load_string($zip->getFromName('xl/workbook.xml'));
if ($wb !== false) {
    $rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $rels = @simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
    $ridMap = []; if ($rels !== false) foreach ($rels->Relationship as $r) $ridMap[(string)$r['Id']] = (string)$r['Target'];
    foreach ($wb->sheets->sheet as $s) {
        $rid = (string)$s->attributes($rns)['id'];
        $target = isset($ridMap[$rid]) ? $ridMap[$rid] : '';
        $sp = ($target === '') ? '' : ($target[0] === '/' ? ltrim($target, '/') : 'xl/' . $target);
        $sheets[] = ['name' => (string)$s['name'], 'sp' => $sp];
    }
}
$targetSheet = null;
foreach ($sheets as $s) { if ($s['name'] === 'FW4A - Updated SDN Monitoring') { $targetSheet = $s; break; } }
if (!$targetSheet) { die("Sheet not found"); }
$sx = @simplexml_load_string($zip->getFromName($targetSheet['sp']));
$rows = [];
foreach ($sx->sheetData->row as $row) {
    $cells = [];
    foreach ($row->c as $c) {
        $ref = (string)$c['r']; preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
        if (!$m) continue;
        $col = $m[1];
        $type = (string)$c['t'];
        if ($type === 's') { $idx = isset($c->v) ? (int)(string)$c->v : -1; $val = ($idx >= 0 && isset($shared[$idx])) ? $shared[$idx] : ''; }
        elseif ($type === 'inlineStr') { $val = isset($c->is->t) ? (string)$c->is->t : ''; }
        else { $val = isset($c->v) ? (string)$c->v : ''; }
        $cells[$col] = $val;
    }
    $rows[] = $cells;
}
$zip->close();

// Status columns are X-AK (indices 23-36)
$statusCols = [
    23 => 'status_2026_10_06_am', 24 => 'status_2026_10_06_pm',
    25 => 'status_2026_10_07_am', 26 => 'status_2026_10_07_pm',
    27 => 'status_2026_10_08_am', 28 => 'status_2026_10_08_pm',
    29 => 'status_2026_10_12_am', 30 => 'status_2026_10_12_pm',
    31 => 'status_2026_10_13_am', 32 => 'status_2026_10_13_pm',
    33 => 'status_2026_10_14_am', 34 => 'status_2026_10_14_pm',
    35 => 'status_2026_10_15_am', 36 => 'status_2026_10_15_pm',
];

$statusValues = [];
for ($idx = 3; $idx < count($rows); $idx++) {
    $cells = $rows[$idx];
    $hasData = false;
    foreach ($cells as $v) { if ($v !== '') { $hasData = true; break; } }
    if (!$hasData) continue;
    
    foreach ([23,24,25,26,27,28,29,30,31,32,33,34,35,36] as $colIdx) {
        $v = isset($rows[$idx][$colIdx]) ? trim($rows[$idx][$colIdx]) : '';
        if ($v !== '') $statusValues[$v] = true;
    }
}

echo "\n2. UNIQUE STATUS VALUES IN SPREADSHEET:\n";
foreach (array_keys($statusValues) as $val) {
    echo "  '$val'\n";
}

// Check database enum
echo "\n3. DATABASE ENUM DEFINITION:\n";
$r = mysqli_query($con, "SHOW COLUMNS FROM tblfwfa LIKE 'status'");
$row = mysqli_fetch_assoc($r);
echo "  " . $row['Type'] . "\n";

// Check current DB status values
$r = mysqli_query($con, "SELECT DISTINCT status FROM tblfwfa WHERE status != '' ORDER BY status");
echo "\n4. ACTUAL DB STATUS VALUES:\n";
while ($r2 = mysqli_fetch_assoc($r)) {
    echo "  '" . $r2['status'] . "'\n";
}

// User's listed statuses
echo "\n5. USER'S LISTED STATUSES:\n";
$userStatuses = ['Active', 'Inactive', 'Ongoing', 'Terminated', 'Deactivated', 'Ongoing Acceptance', 'For Installation', 'Other', 'No Data'];
foreach ($userStatuses as $s) echo "  $s\n";

echo "\n=== ANALYSIS ===\n";
echo "Database has: Active, Inactive, Ongoing, Assist, Terminated, Deactivated, Ongoing Acceptance, For Installation, For Transfer\n";
echo "User lists: Active, Inactive, Ongoing, Terminated, Deactivated, Ongoing Acceptance, For Installation, Other, No Data\n";
echo "\nDifferences:\n";
echo "  DB has 'Assist', 'For Transfer' - user didn't mention\n";
echo "  User has 'Other', 'No Data' - not in DB enum\n";
echo "  Case: user wrote 'inactive' (lowercase) vs DB 'Inactive'\n";

function colIndex($letter) { $c = 0; for ($j = 0; $j < strlen($letter); $j++) $c = $c * 26 + (ord($letter[$j]) - ord('A') + 1); return $c - 1; }