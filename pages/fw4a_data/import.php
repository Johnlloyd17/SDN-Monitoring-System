<?php
require_once __DIR__ . '/../auth_check.php'; require_auth();
?>
<?php
error_reporting(E_ERROR | E_PARSE);
ini_set('memory_limit', '256M');
set_time_limit(300);
include "../connection.php";
require_once __DIR__ . '/fw4a_queries.php';

// Valid ENUM values for this table
$VALID_STATUS = ['Active', 'Inactive', 'Ongoing', 'Assist', 'Terminated', 'Deactivated', 'Ongoing Acceptance', 'For Installation', 'For Transfer', 'No Data'];
$VALID_PROCUREMENT_INITIATIVE = ['Centrally Procured', 'Regional Procured'];
$VALID_INSTALLATION_TYPE = ['Region Initiated', 'Manage Service'];

// CSV positional fallback, matching the exported column order.
$FIELD_BY_COL = [
    0  => 'item_no', 1 => 'locality', 2 => 'barangay', 3 => 'district',
    4  => 'transport_location', 5 => 'transport_type', 6 => 'site_code',
    7  => '__ignored_new_renamed__', 8 => 'site_locations', 9 => 'transfer_new_locations',
    10 => 'serial_number', 11 => 'remarks', 12 => 'nationwide_id', 13 => 'site_type',
    14 => 'date_of_activation', 15 => 'current_date_of_acceptance', 16 => 'latitude', 17 => 'longitude',
    18 => 'procurement_initiative', 19 => 'installation_type', 20 => 'uat', 21 => 'conforme',
    22 => 'strategy', 23 => 'link_type', 24 => 'downtime_logs', 25 => 'status',
    26 => 'contact_details',

    38 => 'site_coordinator_name', 40 => 'source_sheet',
];

// Header labels (normalized) → DB field
$LABEL_MAP = [
    'item no' => 'item_no', 'itemno' => 'item_no', 'item no.' => 'item_no',
    'locality' => 'locality', 'barangay' => 'barangay', 'district' => 'district',
    'transport location' => 'transport_location', 'transporttype' => 'transport_type', 'transport type' => 'transport_type',
    'site code' => 'site_code', 'new renamed' => '__ignored_new_renamed__',
    'site locations' => 'site_locations', 'sitelocations' => 'site_locations',
    'transfer new locations' => 'transfer_new_locations', 'transfer new location' => 'transfer_new_locations',
    'serial number' => 'serial_number',
    'remarks' => 'remarks', 'nationwide id' => 'nationwide_id',
    'site type' => 'site_type',
    'date of activation' => 'date_of_activation', 'dateactivated' => 'date_of_activation',
    'current date of acceptance' => 'current_date_of_acceptance',
    'current of acceptance' => 'current_date_of_acceptance',
    'date of acceptance' => 'current_date_of_acceptance',
    'current acceptance date' => 'current_date_of_acceptance',
    'date accepted' => 'current_date_of_acceptance',
    'latitude' => 'latitude', 'longitude' => 'longitude', 'longittude' => 'longitude',
    'procurement initiative' => 'procurement_initiative',
    'installation type' => 'installation_type',
    'uat' => 'uat', 'conforme' => 'conforme',
    'strategy' => 'strategy', 'link type' => 'link_type',
    'downtime logs' => 'downtime_logs', 'downtime log' => 'downtime_logs',
    'status' => 'status',

    'name' => 'site_coordinator_name', 'site coordinators' => 'site_coordinator_name',
    'contact details' => 'contact_details',
    'sdn site coordinators directory' => 'contact_details',
    'sdn site coordinators directory contact details' => 'contact_details',
];

// Known-but-not-stored column labels (dropped from tblfwfa but may appear in XLSX).
// These will be skipped without aborting, and listed in the import summary.
$IGNORED_HEADERS = [
    'connection type', 'down time', 'connectivity status', 'area classification',
    'with dict free wifi', 'last monitored at', 'monitoring notes',
    'replacement form file', 'conforme file', 'uat file', 'additional uat',
];

// Columns that must be present by header name. Status dates are checked separately.
$REQUIRED_FIELDS = [
    'item_no', 'locality', 'barangay', 'district', 'transport_location', 'transport_type',
    'site_code', 'site_locations', 'transfer_new_locations',
    'serial_number', 'remarks', 'nationwide_id', 'site_type', 'date_of_activation',
    'latitude', 'longitude', 'procurement_initiative', 'installation_type',
    'uat', 'conforme', 'strategy', 'link_type', 'downtime_logs',
];

function isValidFileExtension($filename) {
    $validExtensions = ['csv', 'xls', 'xlsx'];
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($extension, $validExtensions);
}

function normLabel($s) {
    $s = strtolower(trim((string)$s));
    return trim(preg_replace('/[\s_\-\.\/]+/', ' ', $s));
}

// Join header-row segments with "/", dropping consecutive duplicates after
// normalization. Merged cells repeat their anchor text across rows, which used
// to produce labels like "Date of Activation/Current of Acceptance/Current of Acceptance".
function joinHeaderLabels(array $parts) {
    $out = [];
    $last = null;
    foreach ($parts as $part) {
        $raw = trim((string)$part);
        if ($raw === '') continue;
        $norm = normLabel($raw);
        if ($norm === '') continue;
        if ($last !== null && $norm === $last) continue;
        $out[] = $raw;
        $last = $norm;
    }
    return implode('/', $out);
}

// True when a header column belongs to a known-but-not-stored column.
// $candidates: every label form seen for the column (row 1, row 3, combined, resolved label).
// $ignored: $IGNORED_HEADERS entries. Both sides are normalized and stripped of any
// leading "XX (" column prefix / trailing ")" before comparison.
function isIgnoredHeader(array $candidates, array $ignored) {
    $clean = function ($s) {
        $s = normLabel($s);
        $s = preg_replace('/^[a-z]{1,3}\s*\(\s*/', '', $s);
        $s = preg_replace('/\s*\)$/', '', $s);
        return trim($s);
    };
    $ignoredClean = [];
    foreach ($ignored as $entry) {
        $n = $clean($entry);
        if ($n !== '') $ignoredClean[] = $n;
    }
    foreach ($candidates as $cand) {
        $n = $clean($cand);
        if ($n === '') continue;
        if (in_array($n, $ignoredClean, true)) return true;
    }
    return false;
}

// Excel serial number -> Y-m-d. Fractional serials (date+time) -> date only.
function excelSerialToDate($serial) {
    $d = new DateTime('1899-12-30');
    $d->modify('+' . (int)$serial . ' days');
    return $d->format('Y-m-d');
}

// Robust date parsing: Excel serial OR common text formats. Returns 'Y-m-d' or null.
function parseDate($value) {
    $v = trim((string)$value);
    if ($v === '') return null;
    if (is_numeric($v)) {
        $n = floatval($v);
        if ($n >= 1 && $n <= 80000) return excelSerialToDate($v);
    }
    $formats = ['Y-m-d', 'Y/m/d', 'm/d/Y', 'm-d-Y', 'd/m/Y', 'd-m-Y', 'F j, Y', 'F j Y', 'M j, Y', 'j M Y', 'd M Y', 'M-j-Y', 'd-M-Y', 'n/j/Y', 'j-n-Y', 'Ymd'];
    foreach ($formats as $f) {
        $dt = DateTime::createFromFormat($f, $v);
        if ($dt) {
            $errs = DateTime::getLastErrors();
            if ($errs === false || ($errs['warning_count'] === 0 && $errs['error_count'] === 0)) {
                return $dt->format('Y-m-d');
            }
        }
    }
    $t = strtotime($v);
    if ($t !== false) return date('Y-m-d', $t);
    return null;
}

// Coordinate parser: decimal, decimal with degree mark, D/M/S, or slash-as-decimal.
function parseCoordinate($value) {
    $v = trim((string)$value);
    if ($v === '') return null;
    $v = str_replace(['º', '′', '″'], ['°', "'", '"'], $v);
    $v = preg_replace('/\s+/', ' ', $v);

    $plain = trim(str_replace('°', '', $v));
    if (is_numeric($plain)) return floatval($plain);

    if (preg_match('/^(-?\d+)\s*[\/\\\\]\s*(\d+)$/', $v, $m)) {
        return floatval($m[1] . '.' . $m[2]);
    }

    if (preg_match('/^(-?\d+)\s*°\s*(\d+)\s*\'\s*(\d+(?:\.\d+)?)\s*"\s*([NSEW])?$/i', $v, $m)) {
        $deg = floatval($m[1]);
        $val = abs($deg) + floatval($m[2]) / 60 + floatval($m[3]) / 3600;
        $hemi = isset($m[4]) ? strtoupper($m[4]) : '';
        if ($deg < 0 || $hemi === 'S' || $hemi === 'W') $val = -$val;
        return $val;
    }
    return null;
}

// Normalize TRUE/FALSE / Yes/No / 1/0 / checkbox values to 1 or 0. Empty -> null.
function normalizeBool($value) {
    $v = strtoupper(trim((string)$value));
    if ($v === '') return null;
    if (in_array($v, ['TRUE', 'YES', 'Y', '1', 'CHECKED', 'X'], true)) return 1;
    if (in_array($v, ['FALSE', 'NO', 'N', '0'], true)) return 0;
    return null; // unknown marker — leave NULL, caller decides
}

// Normalize the Site Coordinators contact details cell into one number per line.
// Handles numeric cells (Excel drops the leading 0) and strings holding several
// numbers separated by newlines, commas, semicolons, slashes or 2+ spaces.
function normalizeContacts($v) {
    if ($v === null || $v === '') return '';
    $parts = [];
    if (is_int($v) || is_float($v)) {
        $parts[] = sprintf('%.0f', $v);
    } else {
        foreach (preg_split('/\r\n|\r|\n|\\\\n|[,;\/]| {2,}/', (string)$v) as $part) {
            $part = trim($part);
            if ($part !== '') $parts[] = $part;
        }
    }
    $out = [];
    foreach ($parts as $part) {
        // 10 digits starting with 9: restore the leading 0 lost by Excel.
        if (preg_match('/^9\d{9}$/', $part)) $part = '0' . $part;
        if (!in_array($part, $out, true)) $out[] = $part;
    }
    return implode("\n", $out);
}

/**
 * Resolve a status label against fw4a_status_types by trimmed, case-insensitive text.
 * Unknown values are reported with the row tag and fall back to No Data; no status is created.
 * Returns [id, canonicalName].
 */
function fw4a_resolve_status_type($con, $name, $tag, &$warnings) {
    $name = trim((string)$name);
    if ($name === '') $name = 'No Data';
    $esc = function ($s) use ($con) { return mysqli_real_escape_string($con, (string)$s); };
    $r = mysqli_query($con, "SELECT id, name FROM fw4a_status_types WHERE LOWER(TRIM(name)) = LOWER('" . $esc($name) . "') LIMIT 1");
    if ($r) {
        $row = mysqli_fetch_assoc($r);
        if ($row) return [intval($row['id']), $row['name']];
    }
    $warnings[] = ($tag !== '' ? "$tag, " : '') . "status [$name] not found in fw4a_status_types — set No Data";
    $r = mysqli_query($con, "SELECT id, name FROM fw4a_status_types WHERE LOWER(TRIM(name)) = LOWER('no data') LIMIT 1");
    if ($r) {
        $row = mysqli_fetch_assoc($r);
        if ($row) return [intval($row['id']), $row['name']];
    }
    return [null, 'No Data'];
}

/**
 * saveRow: insert one FW4A row from a FIELD-KEYED record.
 *
 * Returns ['ok', newId] on insert, ['duplicate', existingId] when the natural
 * key already exists, or false on a hard DB error (hardError filled).
 * Status values are written separately to tblfwfa_status_history.
 */
function saveRow($con, $rec, $validStatus, $validProc, $validInst, &$warnings, &$hardError, $sourceSheet = 'Unknown', $rowLabel = '', $sourceRow = null, $mergeInfo = null) {
    $g = function ($f) use ($rec) { return trim((string)($rec[$f] ?? '')); };

    $item_no    = $g('item_no');
    $locality   = $g('locality');
    $barangay   = $g('barangay');
    $district   = $g('district');
    $transportLocation = $g('transport_location');
    $transportType     = $g('transport_type');
    $siteLocations     = $g('site_locations');
    $transferNew       = $g('transfer_new_locations');
    $serialNumber      = $g('serial_number');
    $remarks           = $g('remarks');
    $siteCode     = $g('site_code');
    $nationwideId = $g('nationwide_id');
    $siteType     = $g('site_type');
    $latRaw       = $g('latitude');
    $lngRaw       = $g('longitude');
    $procurement  = $g('procurement_initiative');
    $installation = $g('installation_type');
    $uatRaw       = $g('uat');
    $conformeRaw  = $g('conforme');
    $strategy     = $g('strategy');
    $linkType     = $g('link_type');
    $downtimeLogs = $g('downtime_logs');

    $coordName    = $g('site_coordinator_name');
    $contact      = normalizeContacts($g('contact_details'));


    $tag = $item_no !== '' ? "item_no=$item_no" : ($siteCode !== '' ? "site_code=$siteCode" : '');
    if ($rowLabel !== '') $tag = $tag !== '' ? "$rowLabel ($tag)" : $rowLabel;

    // Dates
    $actVal = parseDate($g('date_of_activation'));
    if ($g('date_of_activation') !== '' && $actVal === null) {
        $warnings[] = ($tag !== '' ? "$tag, " : '') . "date_of_activation [" . $g('date_of_activation') . "] unparseable — set NULL";
    }
    $accVal = parseDate($g('current_date_of_acceptance'));
    if ($g('current_date_of_acceptance') !== '' && $accVal === null) {
        $warnings[] = ($tag !== '' ? "$tag, " : '') . "current_date_of_acceptance [" . $g('current_date_of_acceptance') . "] unparseable — set NULL";
    }

    // Coordinates
    $lat = null; $lng = null;
    if ($latRaw !== '') {
        $lat = parseCoordinate($latRaw);
        if ($lat === null) {
            $warnings[] = ($tag !== '' ? "$tag, " : '') . "latitude [$latRaw] unparseable — set NULL";
        } elseif ($lat < -90 || $lat > 90) {
            $warnings[] = ($tag !== '' ? "$tag, " : '') . "latitude [$latRaw] out of range — set NULL";
            $lat = null;
        }
    }
    if ($lngRaw !== '') {
        $lng = parseCoordinate($lngRaw);
        if ($lng === null) {
            $warnings[] = ($tag !== '' ? "$tag, " : '') . "longitude [$lngRaw] unparseable — set NULL";
        } elseif ($lng < -180 || $lng > 180) {
            $warnings[] = ($tag !== '' ? "$tag, " : '') . "longitude [$lngRaw] out of range — set NULL";
            $lng = null;
        }
    }

    // ENUMs — invalid → NULL + warning
    if ($procurement !== '' && !in_array($procurement, $validProc, true)) {
        $warnings[] = ($tag !== '' ? "$tag, " : '') . "procurement_initiative [$procurement] invalid — set NULL";
        $procurement = '';
    }
    if ($installation !== '' && !in_array($installation, $validInst, true)) {
        $warnings[] = ($tag !== '' ? "$tag, " : '') . "installation_type [$installation] invalid — set NULL";
        $installation = '';
    }

    // Booleans — unconvertible marker → NULL + warning
    $uat = normalizeBool($uatRaw);
    if ($uatRaw !== '' && $uat === null) {
        $warnings[] = ($tag !== '' ? "$tag, " : '') . "uat [$uatRaw] unrecognized — set NULL";
    }
    $conforme = normalizeBool($conformeRaw);
    if ($conformeRaw !== '' && $conforme === null) {
        $warnings[] = ($tag !== '' ? "$tag, " : '') . "conforme [$conformeRaw] unrecognized — set NULL";
    }

    $esc = function ($s) use ($con) { return mysqli_real_escape_string($con, (string)$s); };
    $str = function ($s) use ($esc) { return $s !== '' ? "'" . $esc($s) . "'" : 'NULL'; };
    $num = function ($n) { return $n !== null ? (string)$n : 'NULL'; };



    $siteCond = $siteCode !== '' ? "site_code = '" . $esc($siteCode) . "'" : 'site_code IS NULL';
    $itemCond = $item_no !== '' ? 'item_no = ' . intval($item_no) : 'item_no IS NULL';
    $locCond  = $siteLocations !== '' ? "site_locations = '" . $esc($siteLocations) . "'" : 'site_locations IS NULL';
    $dup = @mysqli_query($con, "SELECT id FROM tblfwfa WHERE $siteCond AND $itemCond AND $locCond LIMIT 1");
    if ($dup && ($dupRow = mysqli_fetch_assoc($dup))) return ['duplicate', intval($dupRow['id'])];

    $query = "INSERT INTO tblfwfa (
        item_no, locality, barangay, district, transport_location, transport_type,
        site_code, site_locations, transfer_new_locations, serial_number, remarks,
        nationwide_id, site_type,
        date_of_activation, current_date_of_acceptance, latitude, longitude,
        procurement_initiative, installation_type, uat, conforme, strategy, link_type,
        downtime_logs,
        site_coordinator_name, contact_details, source_sheet, source_row, merge_info
    ) VALUES (
        " . ($item_no !== '' ? intval($item_no) : 'NULL') . ", " . $str($locality) . ", " . $str($barangay) . ", " . $str($district) . ", "
        . $str($transportLocation) . ", " . $str($transportType) . ", "
        . $str($siteCode) . ", " . $str($siteLocations) . ", " . $str($transferNew) . ", " . $str($serialNumber) . ", "
        . $str($remarks) . ", " . $str($nationwideId) . ", " . $str($siteType) . ", "
        . ($actVal !== null ? "'$actVal'" : 'NULL') . ", " . ($accVal !== null ? "'$accVal'" : 'NULL') . ", " . $num($lat) . ", " . $num($lng) . ", "
        . $str($procurement) . ", " . $str($installation) . ", " . ($uat !== null ? (string)$uat : 'NULL') . ", " . ($conforme !== null ? (string)$conforme : 'NULL') . ", "
        . $str($strategy) . ", " . $str($linkType) . ", " . $str($downtimeLogs) . ", "
        . $str($coordName) . ", " . $str($contact) . ", " . $str($sourceSheet) . ", "
        . ($sourceRow !== null ? (int)$sourceRow : 'NULL') . ", "
        . ($mergeInfo ? "'" . $esc(json_encode($mergeInfo)) . "'" : 'NULL')
    . ")";

    if (@mysqli_query($con, $query)) return ['ok', intval(mysqli_insert_id($con))];
    $hardError = mysqli_error($con);
    return false;
}

/**
 * Upsert one AM/PM status cell per site into tblfwfa_status_history.
 * Uses SELECT before INSERT/UPDATE (no INSERT IGNORE). Unknown status labels are
 * reported and stored as No Data without creating a new status type.
 */
function fw4a_save_status_history($con, $fwfaId, $statusCells, $updatedBy, &$warnings, $tag) {
    $fwfaId = intval($fwfaId);
    if ($fwfaId <= 0 || empty($statusCells)) return 0;
    $esc = function ($s) use ($con) { return mysqli_real_escape_string($con, (string)$s); };
    $written = 0;
    foreach ($statusCells as $cell) {
        $date = $cell['date'];
        $period = strtoupper($cell['period']);
        $raw = trim((string)$cell['value']);
        if ($raw === '' || !in_array($period, ['AM', 'PM'], true)) continue;
        list($statusTypeId) = fw4a_resolve_status_type($con, $raw, ($tag !== '' ? "$tag, " : '') . "Status/$date/$period", $warnings);
        if ($statusTypeId === null) continue;
        $exists = @mysqli_query($con, "SELECT id FROM tblfwfa_status_history WHERE fwfa_id=$fwfaId AND status_date='$date' AND period='$period' LIMIT 1");
        if ($exists && mysqli_fetch_assoc($exists)) {
            $ok = @mysqli_query($con, "UPDATE tblfwfa_status_history SET status_type_id=$statusTypeId, status_updated_at=NOW(), status_updated_by='" . $esc($updatedBy) . "' WHERE fwfa_id=$fwfaId AND status_date='$date' AND period='$period'");
        } else {
            $ok = @mysqli_query($con, "INSERT INTO tblfwfa_status_history (fwfa_id, status_date, period, status_type_id, status_updated_at, status_updated_by) VALUES ($fwfaId, '$date', '$period', $statusTypeId, NOW(), '" . $esc($updatedBy) . "')");
        }
        if ($ok) $written++;
    }
    return $written;
}

/**
 * Remember every date found in the spreadsheet header, even if all its
 * AM/PM cells are blank. Uses SELECT before INSERT (no INSERT IGNORE).
 *
 * Dates are tagged as imported (source='import' after migration 018) so the
 * display query can hide blank-only import columns. Existing rows — including
 * manual ones — are never overwritten here.
 */
function fw4a_record_status_dates($con, $statusCells) {
    $esc = function ($s) use ($con) { return mysqli_real_escape_string($con, (string)$s); };
    $hasSource = fw4a_status_dates_has_source($con);
    $seen = [];
    foreach ($statusCells as $sc) {
        $date = $sc['date'];
        if (in_array($date, $seen, true)) continue;
        $seen[] = $date;
        $chk = @mysqli_query($con, "SELECT id FROM tblfwfa_status_dates WHERE status_date='" . $esc($date) . "' LIMIT 1");
        if ($chk && mysqli_fetch_assoc($chk)) continue;
        if ($hasSource) {
            @mysqli_query($con, "INSERT INTO tblfwfa_status_dates (status_date, source, created_at) VALUES ('" . $esc($date) . "', 'import', NOW())");
        } else {
            @mysqli_query($con, "INSERT INTO tblfwfa_status_dates (status_date, created_at) VALUES ('" . $esc($date) . "', NOW())");
        }
    }
}

// ---------- XLSX engine ----------

function colIndex($letter) {
    $c = 0;
    for ($j = 0; $j < strlen($letter); $j++) $c = $c * 26 + (ord($letter[$j]) - ord('A') + 1);
    return $c - 1;
}
function colName($i) {
    $s = '';
    while ($i >= 0) { $s = chr(ord('A') + ($i % 26)) . $s; $i = intdiv($i, 26) - 1; }
    return $s;
}

function xlsxOpen($filePath, &$error) {
    $zip = new ZipArchive();
    if ($zip->open($filePath) !== true) { $error = 'Unable to open the XLSX file.'; return null; }
    $shared = [];
    $x = $zip->getFromName('xl/sharedStrings.xml');
    if ($x !== false) {
        $sx = @simplexml_load_string($x);
        if ($sx) foreach ($sx->si as $si) {
            if (isset($si->t)) $shared[] = (string)$si->t;
            else { $t = ''; foreach ($si->r as $r) $t .= (string)$r->t; $shared[] = $t; }
        }
    }
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) $files[] = $zip->getNameIndex($i);
    $sheets = [];
    $wb = @simplexml_load_string($zip->getFromName('xl/workbook.xml'));
    if ($wb !== false) {
        $rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $rels = @simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
        $ridMap = [];
        if ($rels !== false) foreach ($rels->Relationship as $r) $ridMap[(string)$r['Id']] = (string)$r['Target'];
        foreach ($wb->sheets->sheet as $s) {
            $rid = (string)$s->attributes($rns)['id'];
            $target = isset($ridMap[$rid]) ? $ridMap[$rid] : '';
            $sp = ($target === '') ? '' : ($target[0] === '/' ? ltrim($target, '/') : 'xl/' . $target);
            $sheets[] = ['name' => (string)$s['name'], 'sp' => $sp];
        }
    }
    return ['zip' => $zip, 'shared' => $shared, 'sheets' => $sheets, 'files' => $files];
}

function xlsxSheetCells($zip, $shared, $sp, &$error) {
    $sx = @simplexml_load_string($zip->getFromName($sp));
    if ($sx === false) { $error = "Unable to parse worksheet $sp."; return null; }
    $rows = [];
    foreach ($sx->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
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
    $merges = [];
    foreach ($sx->mergeCells->mergeCell as $mc) {
        if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', (string)$mc['ref'], $m)) {
            $merges[] = [colIndex($m[1]), (int)$m[2], colIndex($m[3]), (int)$m[4]];
        }
    }
    return ['rows' => $rows, 'merges' => $merges];
}

// Expand every merged range (header and data) using the real merge anchors.
function xlsxExpandMerges(&$rows, $merges) {
    foreach ($merges as $mg) {
        list($c1, $r1, $c2, $r2) = $mg;
        $i1 = $r1 - 1; $i2 = $r2 - 1;
        $anchor = isset($rows[$i1][$c1]) ? trim((string)$rows[$i1][$c1]) : '';
        if ($anchor === '') continue;
        for ($rr = $i1; $rr <= $i2; $rr++) {
            if (!isset($rows[$rr])) $rows[$rr] = [];
            for ($cc = $c1; $cc <= $c2; $cc++) {
                $cur = isset($rows[$rr][$cc]) ? trim((string)$rows[$rr][$cc]) : '';
                if ($cur === '') $rows[$rr][$cc] = $anchor;
            }
        }
    }
}

// Numeric spreadsheet cells can store values like 9.093774292E9. Expand them
// to plain digits; Contact Details phone numbers also get their leading 0 back
// (Excel dropped it by storing 09XXXXXXXXX as a number).
function normalizeImportedValue($value, $field)
{
    $value = trim((string)$value);
    if ($value === '') return $value;
    $lines = preg_split('/\r\n|\r|\n/', $value);
    $isPhoneField = ($field === 'contact_details');
    $changed = false;
    foreach ($lines as $i => $line) {
        $t = trim($line);
        if (preg_match('/^-?\d+(\.\d+)?E[+-]?\d+$/i', $t)) {
            // Keep decimals (coordinates) but drop trailing zeros.
            $t = rtrim(rtrim(sprintf('%.10F', (float)$t), '0'), '.');
            if ($isPhoneField && preg_match('/^9\d{9}$/', $t)) $t = '0' . $t;
            $lines[$i] = $t;
            $changed = true;
        }
    }
    return $changed ? implode("\n", $lines) : $value;
}

/**
 * Build a name-based header map. Status columns are dynamic: any column with a
 * real/text date in row 2 and AM/PM in row 3 becomes Status/<date>/<period>.
 */
function xlsxHeaderMap($rows, $labelMap, $ignoredHeaders = []) {
    $maxCols = 0;
    for ($r = 0; $r < 3; $r++) {
        if (!isset($rows[$r])) continue;
        foreach ($rows[$r] as $c => $v) $maxCols = max($maxCols, intval($c) + 1);
    }
    $colToField = [];
    $statusCells = [];
    $unmatched = [];
    $found = [];
    $usedFields = [];
    $skipped = [];

    for ($c = 0; $c < $maxCols; $c++) {
        $r1 = isset($rows[0][$c]) ? (string)$rows[0][$c] : '';
        $r2 = isset($rows[1][$c]) ? (string)$rows[1][$c] : '';
        $r3 = isset($rows[2][$c]) ? (string)$rows[2][$c] : '';
        $g1 = normLabel($r1); $g2 = normLabel($r2); $g3 = normLabel($r3);
        $iso = parseDate($r2);
        $period = strtoupper($g3);

        if ($iso !== null && in_array($period, ['AM', 'PM'], true)) {
            $colToField[$c] = 'status:' . $iso . ':' . $period;
            $statusCells[] = ['col' => $c, 'date' => $iso, 'period' => $period];
            $found[] = 'Status/' . $iso . '/' . strtolower($period);
            continue;
        }

        // Resolve most-specific first: leaf (bottom-most non-empty), then row 2,
        // then row 1, then the de-duplicated joined label. Compare by normLabel
        // and keep each normalized label once so merged/repeated text is harmless.
        $leaf = $g3 !== '' ? trim($r3) : ($g2 !== '' ? trim($r2) : trim($r1));
        $leafNorm = normLabel($leaf);
        if ($leafNorm === '') continue;
        if (in_array($leafNorm, ['am', 'pm'], true)) continue;

        $joined = joinHeaderLabels([trim($r1), trim($r2), trim($r3)]);
        $labelCandidates = [];
        $seenLabels = [];
        foreach ([$leaf, trim($r2), trim($r1), $joined] as $cand) {
            $n = normLabel($cand);
            if ($n === '') continue;
            if (isset($seenLabels[$n])) continue;
            $seenLabels[$n] = true;
            $labelCandidates[] = ['raw' => trim($cand), 'norm' => $n];
        }

        // Known-but-not-stored column? Check every label form for this column.
        if (isIgnoredHeader(array_column($labelCandidates, 'raw'), $ignoredHeaders)) {
            $skipped[] = colName($c) . ' (' . $leaf . ')';
            $found[] = $leafNorm;
            continue;
        }

        $field = null;
        $matchedLabel = '';
        foreach ($labelCandidates as $cand) {
            if (isset($labelMap[$cand['norm']])) {
                $field = $labelMap[$cand['norm']];
                $matchedLabel = $cand['norm'];
                break;
            }
        }

        if ($field !== null) {
            if (!in_array($field, $usedFields, true)) {
                $colToField[$c] = $field;
                $usedFields[] = $field;
            }
            $found[] = $matchedLabel;
        } else {
            $unmatched[] = colName($c) . ' (' . $joined . ')';
            $found[] = $leafNorm;
        }
    }

    return [
        'colToField' => $colToField,
        'statusCells' => $statusCells,
        'unmatched' => $unmatched,
        'found' => $found,
        'fields' => $usedFields,
        'skipped' => $skipped,
    ];
}

if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
    $filename = $_FILES['file']['name'];
    if (!isValidFileExtension($filename)) {
        echo json_encode(['success' => false, 'error' => 'Invalid file format. Only CSV, XLS, and XLSX files are allowed.']);
        exit;
    }
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $fileTmpName = $_FILES['file']['tmp_name'];
    $inserted = 0;
    $skipped = 0;
    $hardError = null;
    $warnings = [];

    if ($extension === 'xlsx') {
        $z = xlsxOpen($fileTmpName, $hardError);
        if ($z === null) { echo json_encode(['success' => false, 'error' => $hardError]); exit; }

        $target = null;
        foreach ($z['sheets'] as $s) {
            if ($s['name'] === 'FW4A - Updated SDN Monitoring' && in_array($s['sp'], $z['files'], true)) { $target = $s; break; }
        }
        if ($target === null) {
            $z['zip']->close();
            echo json_encode(['success' => false, 'error' => "Missing required sheet 'FW4A - Updated SDN Monitoring'."]);
            exit;
        }

        $e = '';
        $d = xlsxSheetCells($z['zip'], $z['shared'], $target['sp'], $e);
        $z['zip']->close();
        if ($d === null) { echo json_encode(['success' => false, 'error' => $e]); exit; }

        $rows = $d['rows'];
        xlsxExpandMerges($rows, $d['merges']);
        $map = xlsxHeaderMap($rows, $LABEL_MAP, $IGNORED_HEADERS);

        // Data merges: column -> [first row, last row, field], used for merge_info.
        $mergeCols = [];
        foreach ($d['merges'] as [$c1, $r1, $c2, $r2]) {
            if ($c1 !== $c2 || $r1 < 4) continue;
            $f = $map['colToField'][$c1] ?? null;
            if ($f !== null && strpos($f, 'status:') !== 0) $mergeCols[$c1] = [$r1, $r2, $f];
        }

        $hasAM = false; $hasPM = false;
        foreach ($map['statusCells'] as $sc) {
            if ($sc['period'] === 'AM') $hasAM = true;
            if ($sc['period'] === 'PM') $hasPM = true;
        }
        $missing = array_values(array_diff($REQUIRED_FIELDS, $map['fields']));
        if (!empty($map['unmatched']) || !empty($missing) || !$hasAM || !$hasPM) {
            $expectLabels = array_keys($LABEL_MAP);
            sort($expectLabels);
            $expectedText = implode(', ', $expectLabels) . ', Status/<date>/AM, Status/<date>/PM';
            $foundText = !empty($map['found']) ? implode(', ', $map['found']) : '(none)';
            $problems = [];
            if (!empty($map['unmatched'])) $problems[] = 'unrecognized: ' . implode(', ', $map['unmatched']);
            if (!empty($missing)) $problems[] = 'missing fields: ' . implode(', ', $missing);
            if (!$hasAM || !$hasPM) $problems[] = 'Status AM/PM columns not found';
            echo json_encode([
                'success' => false,
                'error' => "Header mismatch detected — aborting (no best-effort import). " . implode('; ', $problems)
                    . ". Expected: " . $expectedText . ". Found: " . $foundText . ".",
            ]);
            exit;
        }

        $sourceSheet = $target['name'];
        $statusCells = $map['statusCells'];
        fw4a_record_status_dates($con, $statusCells);
        $rowAnchorCol = null;
        foreach ($map['colToField'] as $c => $f) {
            if ($f === 'site_locations') { $rowAnchorCol = $c; break; }
        }
        usort($statusCells, function ($a, $b) {
            $ka = $a['date'] . ($a['period'] === 'AM' ? '_0' : '_1');
            $kb = $b['date'] . ($b['period'] === 'AM' ? '_0' : '_1');
            return strcmp($ka, $kb);
        });

        foreach ($rows as $idx => $cells) {
            if ($idx < 3) continue;
            if ($rowAnchorCol === null || trim((string)($cells[$rowAnchorCol] ?? '')) === '') continue;
            $srcRow = $idx + 1;
            $mergeInfo = [];
            foreach ($mergeCols as $c => [$r1, $r2, $f]) {
                if ($srcRow >= $r1 && $srcRow <= $r2) $mergeInfo[$f] = $r1;
            }
            $rec = [];
            foreach ($map['colToField'] as $c => $f) {
                if (strpos($f, 'status:') === 0) continue;
                $v = isset($cells[$c]) ? normalizeImportedValue((string)$cells[$c], $f) : '';
                if ($v !== '') $rec[$f] = $v;
            }
            $hasData = false;
            foreach ($rec as $v) if ($v !== '') { $hasData = true; break; }
            if (!$hasData) continue;

            $rowStatusCells = [];
            foreach ($statusCells as $sc) {
                $v = isset($cells[$sc['col']]) ? trim((string)$cells[$sc['col']]) : '';
                if ($v !== '') {
                    $rowStatusCells[] = ['date' => $sc['date'], 'period' => $sc['period'], 'value' => $v];
                }
            }

            $err = '';
            $rowLabel = 'sheet row ' . ($idx + 1);
            $result = saveRow($con, $rec, $VALID_STATUS, $VALID_PROCUREMENT_INITIATIVE, $VALID_INSTALLATION_TYPE, $warnings, $err, $sourceSheet, $rowLabel, $srcRow, $mergeInfo);
            if ($result === false) {
                $hardError = $err;
                break;
            }
            list($resultKind, $fwfaId) = $result;
            if ($resultKind === 'ok') {
                $inserted++;
            } else {
                $skipped++;
            }
            $updatedBy = isset($_SESSION['username']) ? $_SESSION['username'] : ($_SESSION['role'] ?? 'Import');
            fw4a_save_status_history($con, $fwfaId, $rowStatusCells, $updatedBy, $warnings, $rowLabel);
        }
    } elseif ($extension === 'csv') {
        $handle = fopen($fileTmpName, "r");
        if ($handle === false) { echo json_encode(['success' => false, 'error' => 'Error opening the CSV file.']); exit; }
        $rowNo = 1; // header line consumed below
        $sourceSheet = 'CSV Import';
        while (($data = fgetcsv($handle)) !== false) {
            $rowNo++;
            $rec = [];
            if (count($data) >= count($FIELD_BY_COL)) {
                for ($i = 0; $i < count($FIELD_BY_COL); $i++) $rec[$FIELD_BY_COL[$i]] = trim((string)$data[$i]);
            } elseif (count($data) >= 16) {
                $legacy = array_map('trim', array_slice($data, 0, 16));
                // Old export order: Locality, Barangay, District, Transport Location, Transport Type,
                // Locations, Site Code, Nationwide ID, Site Type, Date of Activation, Date of Acceptance,
                // Latitude, Longitude, Strategy, Status, Remarks
                $rec['locality'] = $legacy[0]; $rec['barangay'] = $legacy[1]; $rec['district'] = $legacy[2];
                $rec['transport_location'] = $legacy[3]; $rec['transport_type'] = $legacy[4];
                $rec['site_locations'] = $legacy[5]; $rec['site_code'] = $legacy[6]; $rec['nationwide_id'] = $legacy[7];
                $rec['site_type'] = $legacy[8]; $rec['date_of_activation'] = $legacy[9]; $rec['current_date_of_acceptance'] = $legacy[10];
                $rec['latitude'] = $legacy[11]; $rec['longitude'] = $legacy[12]; $rec['strategy'] = $legacy[13];
                $rec['status'] = $legacy[14]; $rec['remarks'] = $legacy[15];
            } elseif (count($data) >= 10) {
                $legacy = array_map('trim', array_slice($data, 0, 10));
                $rec['locality'] = $legacy[0]; $rec['barangay'] = $legacy[1]; $rec['district'] = $legacy[2];
                $rec['transport_location'] = $legacy[3]; $rec['transport_type'] = $legacy[4];
                $rec['site_locations'] = $legacy[5]; $rec['site_code'] = $legacy[6]; $rec['nationwide_id'] = $legacy[7];
                $rec['site_type'] = $legacy[8]; $rec['date_of_activation'] = $legacy[9];
            } else {
                fclose($handle);
                echo json_encode(['success' => false, 'error' => 'CSV file does not have the correct number of columns (expecting at least 10).']);
                exit;
            }
            $hasData = false;
            foreach ($rec as $v) if ($v !== '') { $hasData = true; break; }
            if (!$hasData) continue;
            $statusCellsForRow = [];
            if (isset($rec['status']) && trim((string)$rec['status']) !== '') {
                $statusCellsForRow[] = [
                    'date' => date('Y-m-d'),
                    'period' => (intval(date('G')) < 12 ? 'AM' : 'PM'),
                    'value' => $rec['status'],
                ];
            }
            $err = '';
            $result = saveRow($con, $rec, $VALID_STATUS, $VALID_PROCUREMENT_INITIATIVE, $VALID_INSTALLATION_TYPE, $warnings, $err, $sourceSheet, 'CSV line ' . $rowNo);
            if ($result === false) {
                $hardError = $err;
                break;
            }
            list($resultKind, $fwfaId) = $result;
            if ($resultKind === 'ok') {
                $inserted++;
            } else {
                $skipped++;
            }
            $updatedBy = isset($_SESSION['username']) ? $_SESSION['username'] : ($_SESSION['role'] ?? 'Import');
            fw4a_save_status_history($con, $fwfaId, $statusCellsForRow, $updatedBy, $warnings, 'CSV line ' . $rowNo);
        }
        fclose($handle);
    } else {
        echo json_encode(['success' => false, 'error' => 'XLS file handling is not supported. Please convert to XLSX or CSV.']);
        exit;
    }

    ob_clean();
    $response = ['success' => true, 'inserted' => $inserted, 'skipped' => $skipped + ($extension === 'xlsx' && isset($map['skipped']) ? count($map['skipped']) : 0), 'sheet' => $extension === 'xlsx' ? $sourceSheet : null];
    if ($hardError !== null) { $response['success'] = false; $response['error'] = $hardError; }
    if (count($warnings) > 0) {
        $response['warn_count'] = count($warnings);
        $response['warnings'] = array_slice($warnings, 0, 50);
    }
    echo json_encode($response);
} else {
    echo json_encode(['success' => false, 'error' => 'No file uploaded or upload error.']);
}
?>
