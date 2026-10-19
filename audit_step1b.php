<?php
// Step 1b Audit - Cell-by-cell comparison and 610 vs 609 analysis
error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(120);

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'dict_proj';
$port = 3306;

$con = mysqli_connect('localhost', 'root', '', 'dict_proj', 3306) or die(mysqli_connect_error());
mysqli_set_charset($con, 'utf8mb4');

echo "=== STEP 1b AUDIT REPORT ===\n\n";

function colIndex($letter) { $c = 0; for ($j = 0; $j < strlen($letter); $j++) $c = $c * 26 + (ord($letter[$j]) - ord('A') + 1); return $c - 1; }
function colName($i) { $s = ''; while ($i >= 0) { $s = chr(ord('A') + ($i % 26)) . $s; $i = intdiv($i, 26) - 1; } return $s; }
function xlsxExpandMerges(&$rows, $merges) {
    foreach ($merges as $mg) {
        list($c1, $r1, $c2, $r2) = $mg;
        $i1 = $r1 - 1; $i2 = $r2 - 1;
        if ($i2 < 2) continue;
        $anchor = isset($rows[$i1][$c1]) ? trim((string)$rows[$i1][$c1]) : '';
        if ($anchor === '') continue;
        for ($rr = max(2, $i1); $rr <= $i2; $rr++) {
            if (!isset($rows[$rr])) $rows[$rr] = [];
            for ($cc = $c1; $cc <= $c2; $cc++) {
                $cur = isset($rows[$rr][$cc]) ? trim((string)$rows[$rr][$cc]) : '';
                if ($cur === '') $rows[$rr][$cc] = $anchor;
            }
        }
    }
}

// Load spreadsheet data
$filePath = 'uploads/fw4a/sdn_fw4a_v2.xlsx';
$zip = new ZipArchive();
if ($zip->open($filePath) !== true) { die("Unable to open XLSX"); }
$shared = [];
$x = $zip->getFromName('xl/sharedStrings.xml');
if ($x !== false) { $sx = @simplexml_load_string($x); if ($sx) foreach ($sx->si as $si) { if (isset($si->t)) $shared[] = (string)$si->t; else { $t = ''; foreach ($si->r as $r) $t .= (string)$r->t; $shared[] = $t; } } }
$files = []; for ($i = 0; $i < $zip->numFiles; $i++) $files[] = $zip->getNameIndex($i);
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
        $col = colIndex($m[1]);
        $type = (string)$c['t'];
        if ($type === 's') { $idx = isset($c->v) ? (int)(string)$c->v : -1; $val = ($idx >= 0 && isset($shared[$idx])) ? $shared[$idx] : ''; }
        elseif ($type === 'inlineStr') { $val = isset($c->is->t) ? (string)$c->is->t : ''; }
        else { $val = isset($c->v) ? (string)$c->v : ''; }
        $cells[$col] = $val;
    }
    $rows[] = $cells;
}
$zip->close();

$merges = [];
if (isset($sx->mergeCells)) {
    foreach ($sx->mergeCells->mergeCell as $mc) {
        if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', (string)$mc['ref'], $m)) {
            $merges[] = [colIndex($m[1]), (int)$m[2], colIndex($m[3]), (int)$m[4]];
        }
    }
}
xlsxExpandMerges($rows, $merges);

$spreadsheetToDb = [
    0  => 'item_no', 1 => 'locality', 2 => 'barangay', 3 => 'district',
    4  => 'transport_location', 5 => 'transport_type', 6 => 'site_code',
    7  => 'new_renamed', 8 => 'site_locations', 9 => 'transfer_new_locations',
    10 => 'remarks', 11 => 'nationwide_id', 12 => 'site_type',
    13 => 'date_of_activation', 14 => 'current_date_of_acceptance',
    15 => 'latitude', 16 => 'longitude',
    17 => 'procurement_initiative', 18 => 'installation_type',
    19 => 'uat', 20 => 'conforme',
    21 => 'strategy', 22 => 'link_type',
    23 => 'status_2026_10_06_am', 24 => 'status_2026_10_06_pm',
    25 => 'status_2026_10_07_am', 26 => 'status_2026_10_07_pm',
    27 => 'status_2026_10_08_am', 28 => 'status_2026_10_08_pm',
    29 => 'status_2026_10_12_am', 30 => 'status_2026_10_12_pm',
    31 => 'status_2026_10_13_am', 32 => 'status_2026_10_13_pm',
    33 => 'status_2026_10_14_am', 34 => 'status_2026_10_14_pm',
    35 => 'status_2026_10_15_am', 36 => 'status_2026_10_15_pm',
    37 => 'contact_details',
];

function colIndex($letter) { $c = 0; for ($j = 0; $j < strlen($letter); $j++) $c = $c * 26 + (ord($letter[$j]) - ord('A') + 1); return $c - 1; }
function colName($i) { $s = ''; while ($i >= 0) { $s = chr(ord('A') + ($i % 26)) . $s; $i = intdiv($i, 26) - 1; } return $s; }
function xlsxExpandMerges(&$rows, $merges) {
    foreach ($merges as $mg) {
        list($c1, $r1, $c2, $r2) = $mg;
        $i1 = $r1 - 1; $i2 = $r2 - 1;
        if ($i2 < 2) continue;
        $anchor = isset($rows[$i1][$c1]) ? trim((string)$rows[$i1][$c1]) : '';
        if ($anchor === '') continue;
        for ($rr = max(2, $i1); $rr <= $i2; $rr++) {
            if (!isset($rows[$rr])) $rows[$rr] = [];
            for ($cc = $c1; $cc <= $c2; $cc++) {
                $cur = isset($rows[$rr][$cc]) ? trim((string)$rows[$rr][$cc]) : '';
                if ($cur === '') $rows[$rr][$cc] = $anchor;
            }
        }
    }
}

function parseDate($value) {
    $v = trim((string)$value); if ($v === '') return null;
    if (is_numeric($v)) { $n = floatval($v); if ($n >= 1 && $n <= 80000) { $d = new DateTime('1899-12-30'); $d->modify('+' . (int)$n . ' days'); return $d->format('Y-m-d'); } }
    $formats = ['Y-m-d', 'Y/m/d', 'm/d/Y', 'm-d-Y', 'd/m/Y', 'd-m-Y', 'F j, Y', 'F j Y', 'M j, Y', 'j M Y', 'd M Y', 'M-j-Y', 'd-M-Y', 'n/j/Y', 'j-n-Y', 'Ymd'];
    foreach ($formats as $f) { $dt = DateTime::createFromFormat($f, $v); if ($dt) { $errs = DateTime::getLastErrors(); if ($errs === false || ($errs['warning_count'] === 0 && $errs['error_count'] === 0)) { return $dt->format('Y-m-d'); } } }
    $t = strtotime($v); if ($t !== false) return date('Y-m-d', $t);
    return null;
}
function normalizeBool($value) { $v = strtoupper(trim((string)$value)); if ($v === '') return null; if (in_array($v, ['TRUE','YES','Y','1','CHECKED','X'], true)) return 1; if (in_array($v, ['FALSE','NO','N','0'], true)) return 0; return null; }

$xlsxExpandMerges($rows, $merges);

$spreadsheetToDb = [
    0  => 'item_no', 1 => 'locality', 2 => 'barangay', 3 => 'district',
    4  => 'transport_location', 5 => 'transport_type', 6 => 'site_code',
    7  => 'new_renamed', 8 => 'site_locations', 9 => 'transfer_new_locations',
    10 => 'remarks', 11 => 'nationwide_id', 12 => 'site_type',
    13 => 'date_of_activation', 14 => 'current_date_of_acceptance',
    15 => 'latitude', 16 => 'longitude',
    17 => 'procurement_initiative', 18 => 'installation_type',
    19 => 'uat', 20 => 'conforme',
    21 => 'strategy', 22 => 'link_type',
    23 => 'status_2026_10_06_am', 24 => 'status_2026_10_06_pm',
    25 => 'status_2026_10_07_am', 26 => 'status_2026_10_07_pm',
    27 => 'status_2026_10_08_am', 28 => 'status_2026_10_08_pm',
    29 => 'status_2026_10_12_am', 30 => 'status_2026_10_12_pm',
    31 => 'status_2026_10_13_am', 32 => 'status_2026_10_13_pm',
    33 => 'status_2026_10_14_am', 34 => 'status_2026_10_14_pm',
    35 => 'status_2026_10_15_am', 36 => 'status_2026_10_15_pm',
    37 => 'contact_details',
];

// Build file records
$fileRecords = [];
for ($idx = 3; $idx < count($rows); $idx++) {
    $cells = $rows[$idx];
    $hasData = false;
    foreach ($cells as $v) { if ($v !== '') { $hasData = true; break; } }
    if (!$hasData) continue;
    $rec = ['source_row' => $idx + 1];
    foreach ($spreadsheetToDb as $c => $f) {
        $v = isset($cells[$c]) ? trim($cells[$c]) : '';
        $rec[$f] = $v;
    }
    $fileRecords[] = $rec;
}

$importCols = [
    'item_no', 'locality', 'barangay', 'district', 'transport_location', 'transport_type',
    'site_code', 'new_renamed', 'site_locations', 'transfer_new_locations', 'remarks',
    'nationwide_id', 'site_type',
    'date_of_activation', 'current_date_of_acceptance', 'latitude', 'longitude',
    'procurement_initiative', 'installation_type', 'uat', 'conforme', 'strategy', 'link_type',
    'status_2026_10_06_am', 'status_2026_10_06_pm',
    'status_2026_10_07_am', 'status_2026_10_07_pm',
    'status_2026_10_08_am', 'status_2026_10_08_pm',
    'status_2026_10_12_am', 'status_2026_10_12_pm',
    'status_2026_10_13_am', 'status_2026_10_13_pm',
    'status_2026_10_14_am', 'status_2026_10_14_pm',
    'status_2026_10_15_am', 'status_2026_10_15_pm',
    'contact_details',
];

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'dict_proj';
$port = 3306;

$con = mysqli_connect('localhost', 'root', '', 'dict_proj', 3306) or die(mysqli_connect_error());
mysqli_set_charset($con, 'utf8mb4');

$colsSql = implode(', ', array_map(function($n) { return "`$n`"; }, $importCols));
$r = mysqli_query($con, "SELECT $colsSql FROM tblfwfa");
$tableRecords = [];
while ($row = mysqli_fetch_assoc($r)) {
    $tableRecords[] = $row;
}

echo "File data rows (4-612): " . count($fileRecords) . "\n";
echo "Table rows: " . count($tableRecords) . "\n\n";

$tableByKey = [];
foreach ($tableRecords as $tRec) {
    $key = ($tRec['site_code'] ?? '') . '|' . ($tRec['item_no'] ?? '') . '|' . ($tRec['site_locations'] ?? '');
    if (!isset($tableByKey[$key])) $tableByKey[$key] = [];
    $tableByKey[$key][] = $tRec;
}

$missingCount = 0;
$extraCount = 0;
$mismatchCount = 0;
$mismatchExamples = [];

$importCols = [
    'item_no', 'locality', 'barangay', 'district', 'transport_location', 'transport_type',
    'site_code', 'new_renamed', 'site_locations', 'transfer_new_locations', 'remarks',
    'nationwide_id', 'site_type',
    'date_of_activation', 'current_date_of_acceptance', 'latitude', 'longitude',
    'procurement_initiative', 'installation_type', 'uat', 'conforme', 'strategy', 'link_type',
    'status_2026_10_06_am', 'status_2026_10_06_pm',
    'status_2026_10_07_am', 'status_2026_10_07_pm',
    'status_2026_10_08_am', 'status_2026_10_08_pm',
    'status_2026_10_12_am', 'status_2026_10_12_pm',
    'status_2026_10_13_am', 'status_2026_10_13_pm',
    'status_2026_10_14_am', 'status_2026_10_14_pm',
    'status_2026_10_15_am', 'status_2026_10_15_pm',
    'contact_details',
];

foreach ($fileRecords as $fRec) {
    $key = ($fRec['site_code'] ?? '') . '|' . ($fRec['item_no'] ?? '') . '|' . ($fRec['site_locations'] ?? '');
    if (!isset($tableByKey[$key]) || count($tableByKey[$key]) === 0) {
        $missingCount++;
        if ($missingCount <= 10) {
            echo "  MISSING in DB: row {$fRec['source_row']}: site_code={$fRec['site_code']}, item_no={$fRec['item_no']}, site_locations={$fRec['site_locations']}\n";
        }
        continue;
    }
    $match = $tableByKey[$key][0];
    
    $hasMismatch = false;
    foreach ($importCols as $col) {
        $fVal = trim($fRec[$col] ?? '');
        $tVal = trim($match[$col] ?? '');
        if ($fVal !== $tVal) {
            if (!$hasMismatch) {
                $hasMismatch = true;
            }
            if (count($mismatchExamples) < 5) {
                $mismatchExamples[] = "  File row {$fRec['source_row']} (site_code={$fRec['site_code']}, item_no={$fRec['item_no']}): $col: file='$fVal' vs db='$tVal'\n";
            }
            $mismatchCount++;
        }
    }
    if ($hasMismatch) $mismatchCount++;
    array_shift($tableByKey[$key]);
}

$extraCount = 0;
foreach ($tableByKey as $key => $arr) {
    foreach ($arr as $tRec) {
        $extraCount++;
        if ($extraCount <= 10) {
            echo "  EXTRA in DB: id={$tRec['id']} site_code={$tRec['site_code']} item_no={$tRec['item_no']}\n";
        }
    }
}

echo "\nTotal mismatches: $mismatchCount\n";
echo "Missing in DB: $missingCount\n";
echo "Extra in DB: $extraCount\n\n";

if (!empty($mismatchExamples)) {
    echo "Mismatch examples (max 5):\n";
    foreach ($mismatchExamples as $ex) echo $ex;
}

echo "\n";

// c) 610 vs 609
echo "c) 610 vs 609\n";
echo "--------------\n";
$total = mysqli_fetch_assoc(mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa"))['c'];
echo "Total table rows: $total\n";
echo "File data rows: " . count($fileRecords) . "\n";
echo "Difference: " . ($total - count($fileRecords)) . "\n";

$r = mysqli_query($con, "SELECT id, item_no, locality, site_code, site_locations FROM tblfwfa WHERE site_code = 'Site Code' OR site_locations = 'Site Locations' OR item_no = '0' OR item_no = '' OR item_no IS NULL");
while ($row = mysqli_fetch_assoc($r)) {
    echo "  Header-like row: id={$row['id']}, item_no='{$row['item_no']}', locality='{$row['locality']}', site_code='{$row['site_code']}', site_locations='{$row['site_locations']}'\n";
}

$r = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa WHERE site_code = '' OR site_code IS NULL");
echo "\nBlank site_code: " . mysqli_fetch_assoc($r)['c'] . "\n";
$r = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa WHERE item_no = '' OR item_no IS NULL OR item_no = '0'");
echo "Blank/zero item_no: " . mysqli_fetch_assoc($r)['c'] . "\n";

$r = mysqli_query($con, "SELECT site_code, item_no, site_locations, COUNT(*) as cnt FROM tblfwfa GROUP BY site_code, item_no, site_locations HAVING COUNT(*) > 1");
echo "\nDuplicate unique index violations:\n";
while ($row = mysqli_fetch_assoc($r)) {
    echo "  {$row['site_code']} | {$row['item_no']} | {$row['site_locations']} : {$row['cnt']}\n";
}

function colIndex($letter) { $c = 0; for ($j = 0; $j < strlen($letter); $j++) $c = $c * 26 + (ord($letter[$j]) - ord('A') + 1); return $c - 1; }
function colName($i) { $s = ''; while ($i >= 0) { $s = chr(ord('A') + ($i % 26)) . $s; $i = intdiv($i, 26) - 1; } return $s; }
function xlsxExpandMerges(&$rows, $merges) {
    foreach ($merges as $mg) {
        list($c1, $r1, $c2, $r2) = $mg;
        $i1 = $r1 - 1; $i2 = $r2 - 1;
        if ($i2 < 2) continue;
        $anchor = isset($rows[$i1][$c1]) ? trim((string)$rows[$i1][$c1]) : '';
        if ($anchor === '') continue;
        for ($rr = max(2, $i1); $rr <= $i2; $rr++) {
            if (!isset($rows[$rr])) $rows[$rr] = [];
            for ($cc = $c1; $cc <= $c2; $cc++) {
                $cur = isset($rows[$rr][$cc]) ? trim((string)$rows[$rr][$cc]) : '';
                if ($cur === '') $rows[$rr][$cc] = $anchor;
            }
        }
    }
}