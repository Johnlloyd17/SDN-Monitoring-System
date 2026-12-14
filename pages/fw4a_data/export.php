<?php
require_once __DIR__ . '/../auth_check.php'; require_auth();
?>
<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;

require_once __DIR__ . '/fw4a_queries.php';

/**
 * Build an associative array from two parallel lists without ever throwing.
 *
 * The FW4A export fatal was caused by a stale, hand-maintained width list whose
 * length (38) no longer matched the header list (26). Both lists are now derived
 * from the single $columnDefs definition below, so the counts always match; this
 * guard only protects future edits. On a mismatch it pads/truncates, logs the
 * counts (and optional row id) via error_log, and returns a usable map.
 */
function safeArrayCombine(array $keys, array $values, $context = '', $rowId = null)
{
    $keyCount = count($keys);
    $valueCount = count($values);
    if ($keyCount === $valueCount) {
        return array_combine($keys, $values);
    }

    error_log(sprintf(
        '[fw4a export] array_combine count mismatch (%s%s): %d keys vs %d values. Padding/truncating.',
        $context !== '' ? $context : 'unknown context',
        $rowId !== null ? ', row id ' . $rowId : '',
        $keyCount,
        $valueCount
    ));

    if ($keyCount > $valueCount) {
        $values = array_pad($values, $keyCount, '');
    } else {
        $values = array_slice($values, 0, $keyCount);
    }

    return array_combine($keys, $values);
}

// Data-cell merges for the export, mirroring the on-screen table: rows merge
// only when the spreadsheet merged them together (same anchor source row),
// their values still match, and their source rows are contiguous (so filtered
// gaps and edited values split a block). Status columns are never merged.
//
// @return array field => list of spans indexed by row (0 = covered by the cell above)
function exportMergeSpans(array $rows, array $fields)
{
    $count = count($rows);
    $anchors = [];
    foreach ($rows as $row) {
        $decoded = isset($row['merge_info']) ? json_decode((string)$row['merge_info'], true) : null;
        $anchors[] = is_array($decoded) ? $decoded : [];
    }

    $spans = [];
    foreach ($fields as $field) {
        $spans[$field] = array_fill(0, $count, 1);
        $i = 0;
        while ($i < $count) {
            $anchor = isset($anchors[$i][$field]) ? (string)$anchors[$i][$field] : '';
            $value = (string)($rows[$i][$field] ?? '');
            // Nothing visible to merge when the anchor cell is blank.
            if ($anchor === '' || $value === '') {
                $i++;
                continue;
            }
            $j = $i + 1;
            while ($j < $count) {
                $nextAnchor = isset($anchors[$j][$field]) ? (string)$anchors[$j][$field] : '';
                if ($nextAnchor !== $anchor) break;
                if ((string)($rows[$j][$field] ?? '') !== $value) break;
                $prevSource = $rows[$j - 1]['source_row'] ?? null;
                $nextSource = $rows[$j]['source_row'] ?? null;
                if ($prevSource === null || $nextSource === null || (int)$nextSource !== (int)$prevSource + 1) break;
                $j++;
            }
            $spans[$field][$i] = $j - $i;
            for ($k = $i + 1; $k < $j; $k++) {
                $spans[$field][$k] = 0;
            }
            $i = $j;
        }
    }
    return $spans;
}

// Get filtering parameters from the query string (GET request)
$filterLocality = isset($_GET['locality']) ? mysqli_real_escape_string($con, $_GET['locality']) : '';
$filterBarangay = isset($_GET['barangay']) ? mysqli_real_escape_string($con, $_GET['barangay']) : '';
$filterType = isset($_GET['type']) ? mysqli_real_escape_string($con, $_GET['type']) : '';
$filterStrategy = isset($_GET['strategy']) ? mysqli_real_escape_string($con, $_GET['strategy']) : '';
$format = isset($_GET['format']) ? strtolower($_GET['format']) : 'xlsx';

// Initialize the base SQL query - matching spreadsheet column order
$query = "SELECT
            id, item_no, locality, barangay, district, transport_location, transport_type,
            site_code, site_locations, transfer_new_locations, serial_number, remarks,
            nationwide_id, site_type,
            date_of_activation, current_date_of_acceptance, latitude, longitude,
            procurement_initiative, installation_type, uat, conforme, strategy, link_type, downtime_logs,
            contact_details, connection_type, down_time, connectivity_status,
            area_classification, with_dict_free_wifi, last_monitored_at, monitoring_notes,
            replacement_form_file, conforme_file, uat_file, additional_uat, source_row, merge_info
          FROM tblfwfa
          WHERE 1=1";

// Apply filters if provided
if (!empty($filterLocality)) {
    $query .= " AND locality = '$filterLocality'";
}
if (!empty($filterBarangay)) {
    $query .= " AND barangay = '$filterBarangay'";
}
if (!empty($filterType)) {
    $query .= " AND site_type = '$filterType'";
}
if (!empty($filterStrategy)) {
    $query .= " AND strategy = '$filterStrategy'";
}

// Default spreadsheet/file order, the only order in which data-cell merges
// are meaningful (same order as the on-screen table).
$query .= " ORDER BY (source_row IS NULL) ASC, source_row ASC, id ASC";

$result = mysqli_query($con, $query);
if (!$result) {
    http_response_code(500);
    echo "Error: " . mysqli_error($con);
    exit;
}

$rows = [];
while ($row = mysqli_fetch_assoc($result)) {
    $rows[] = $row;
}
mysqli_free_result($result);

// ONE ordered column definition drives the headers, the row values and the
// column widths, so they can never drift apart. Status date columns are
// inserted dynamically after "Downtime Logs" (see below); their width falls
// back to 16 in the width loop.
$columnDefs = [
    ['label' => 'Item No.',                   'field' => 'item_no',                    'width' => 10],
    ['label' => 'Locality',                   'field' => 'locality',                   'width' => 16],
    ['label' => 'Barangay',                   'field' => 'barangay',                   'width' => 16],
    ['label' => 'District',                   'field' => 'district',                   'width' => 12],
    ['label' => 'Transport Location',         'field' => 'transport_location',         'width' => 20],
    ['label' => 'Transport Type',             'field' => 'transport_type',             'width' => 18],
    ['label' => 'Site Code',                  'field' => 'site_code',                  'width' => 16],
    ['label' => 'Site Locations',             'field' => 'site_locations',             'width' => 16],
    ['label' => 'Transfer/New Locations',     'field' => 'transfer_new_locations',     'width' => 24],
    ['label' => 'Serial Number',              'field' => 'serial_number',              'width' => 24],
    ['label' => 'Remarks',                    'field' => 'remarks',                    'width' => 24],
    ['label' => 'Nationwide ID',              'field' => 'nationwide_id',              'width' => 18],
    ['label' => 'Site Type',                  'field' => 'site_type',                  'width' => 16],
    ['label' => 'Date of Activation',         'field' => 'date_of_activation',         'width' => 16],
    ['label' => 'Current Date of Acceptance', 'field' => 'current_date_of_acceptance', 'width' => 16],
    ['label' => 'Latitude',                   'field' => 'latitude',                   'width' => 14],
    ['label' => 'Longitude',                  'field' => 'longitude',                  'width' => 14],
    ['label' => 'Procurement Initiative',     'field' => 'procurement_initiative',     'width' => 20],
    ['label' => 'Installation Type',          'field' => 'installation_type',          'width' => 20],
    ['label' => 'UAT',                        'field' => 'uat',                        'width' => 8],
    ['label' => 'Conforme',                   'field' => 'conforme',                   'width' => 8],
    ['label' => 'Strategy',                   'field' => 'strategy',                   'width' => 16],
    ['label' => 'Link Type',                  'field' => 'link_type',                  'width' => 16],
    ['label' => 'Downtime Logs',              'field' => 'downtime_logs',              'width' => 20],
    ['label' => 'Contact Details (Coord)',    'field' => 'contact_details',            'width' => 24],
];
$baseHeaderLabels = array_column($columnDefs, 'label');
$baseWidths = array_column($columnDefs, 'width');

$statusDates = fw4a_status_dates($con);
$statusLabels = [];
$statusHeaderCells = [];
foreach ($statusDates as $statusDate) {
    foreach (['AM', 'PM'] as $period) {
        $label = $statusDate . ' ' . $period;
        $statusLabels[] = $label;
        $statusHeaderCells[$label] = ['date' => $statusDate, 'period' => $period];
    }
}
$ids = array_map(function ($r) { return intval($r['id']); }, $rows);
$historyMap = fw4a_history_map($con, $ids);
foreach ($rows as &$row) {
    $fid = intval($row['id']);
    foreach ($statusDates as $statusDate) {
        $row[$statusDate . ' AM'] = isset($historyMap[$fid][$statusDate]['AM']['name']) ? $historyMap[$fid][$statusDate]['AM']['name'] : '';
        $row[$statusDate . ' PM'] = isset($historyMap[$fid][$statusDate]['PM']['name']) ? $historyMap[$fid][$statusDate]['PM']['name'] : '';
    }
}
unset($row);
$orderedHeaders = [];
foreach ($columnDefs as $col) {
    $orderedHeaders[$col['label']] = $col['field'];
    if ($col['field'] === 'downtime_logs') {
        foreach ($statusLabels as $statusLabel) {
            $orderedHeaders[$statusLabel] = $statusLabel;
        }
    }
}
$headers = $orderedHeaders;

$headerLabels = array_keys($headers);
$headerFields = array_values($headers);

// Data-cell merge plan (Status columns are not in $columnDefs, so they never merge).
// Contact Details is deliberately excluded: every exported row keeps the full
// contact text (1-2 numbers or a long message) instead of a merged cell.
$mergeFields = array_values(array_filter(array_column($columnDefs, 'field'), function ($field) {
    return $field !== 'contact_details';
}));
$mergeSpans = exportMergeSpans($rows, $mergeFields);

if ($format === 'xlsx') {
    // PhpSpreadsheet is required; never write a note into a downloaded file.
    $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
    $xlsxError = 'XLSX export unavailable: PhpSpreadsheet is not installed. Run "php C:\xampp\php\composer require phpoffice/phpspreadsheet:^5.12.0" in the project root.';
    if (!file_exists($autoloadPath)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo $xlsxError;
        exit;
    }
    require_once $autoloadPath;
    if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo $xlsxError;
        exit;
    }
    
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('FW4A Export');
    
    $colCount = count($headerLabels);
    $contactHeaderIndex = array_search('Contact Details (Coord)', $headerLabels, true);
    
    // Row 1: Group headers (merged) - matching spreadsheet structure
    $groupHeaders = [];
    foreach ($headerLabels as $idx => $label) {
        $groupHeaders[$idx] = ['label' => '', 'start' => $idx, 'end' => $idx];
    }
    $mergeGroups = [
        'DATE OF ACTIVATION' => ['Date of Activation', 'Current Date of Acceptance'],
        'COORDINATES' => ['Latitude', 'Longitude'],
        'PROCUREMENT INITIATIVE' => ['Procurement Initiative', 'Installation Type'],
        'DOCUMENTS' => ['UAT', 'Conforme'],
    ];
    foreach ($mergeGroups as $groupLabel => $labels) {
        $idxs = [];
        foreach ($labels as $label) {
            $idx = array_search($label, $headerLabels, true);
            if ($idx !== false) $idxs[] = $idx;
        }
        if (count($idxs) === 2) {
            sort($idxs);
            $groupHeaders[$idxs[0]] = ['label' => $groupLabel, 'start' => $idxs[0], 'end' => $idxs[1]];
            $groupHeaders[$idxs[1]] = null;
        }
    }
    // Contact Details: "SDN Site Coordinators Directory" in row 1, then
    // "Contact Details" spanning rows 2-3 (mirrors the on-screen table).
    if ($contactHeaderIndex !== false) {
        $groupHeaders[$contactHeaderIndex] = [
            'label' => 'SDN Site Coordinators Directory',
            'start' => $contactHeaderIndex,
            'end' => $contactHeaderIndex,
        ];
    }
    $statusEnds = [];
    foreach ($statusLabels as $label) {
        $idx = array_search($label, $headerLabels, true);
        if ($idx !== false) $statusEnds[] = $idx;
    }
    if (!empty($statusEnds)) {
        $statusStart = min($statusEnds);
        $statusEnd = max($statusEnds);
        $groupHeaders[$statusStart] = ['label' => 'Status', 'start' => $statusStart, 'end' => $statusEnd];
        for ($i = $statusStart + 1; $i <= $statusEnd; $i++) {
            $groupHeaders[$i] = null;
        }
    }
    $groupHeaders = array_values(array_filter($groupHeaders, function ($gh) { return $gh !== null; }));
    
    // Write group headers (row 1)
    foreach ($groupHeaders as $gh) {
        $colStart = $gh['start'];
        $colEnd = $gh['end'];
        $colLetterStart = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colStart + 1);
        $colLetterEnd = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colEnd + 1);
        
        if ($gh['label'] !== '') {
            $sheet->setCellValue($colLetterStart . '1', $gh['label']);
            if ($colStart !== $colEnd) {
                $sheet->mergeCells($colLetterStart . '1:' . $colLetterEnd . '1');
            }
            $sheet->getStyle($colLetterStart . '1:' . $colLetterEnd . '1')->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
        } else {
            $sheet->getStyle($colLetterStart . '1')->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
        }
    }
    
    // Row 2: Column labels; each status date spans its AM/PM pair
    $statusDateStartCols = [];
    $statusMergeRanges = [];
    foreach ($headerLabels as $idx => $label) {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
        if (isset($statusHeaderCells[$label])) {
            $info = $statusHeaderCells[$label];
            if ($info['period'] === 'AM') {
                $value = $info['date'];
                $statusDateStartCols[$info['date']] = $colLetter;
            } else {
                $value = '';
                if (isset($statusDateStartCols[$info['date']])) {
                    $statusMergeRanges[] = $statusDateStartCols[$info['date']] . '2:' . $colLetter . '2';
                }
            }
        } elseif ($idx === $contactHeaderIndex) {
            $value = 'Contact Details';
        } else {
            $value = $label;
        }
        $sheet->setCellValue($colLetter . '2', $value);
        $sheet->getStyle($colLetter . '2')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }
    foreach ($statusMergeRanges as $range) {
        $sheet->mergeCells($range);
    }

    // Contact Details is one title spanning the two sub-header rows (2-3).
    if ($contactHeaderIndex !== false) {
        $contactLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($contactHeaderIndex + 1);
        $sheet->mergeCells($contactLetter . '2:' . $contactLetter . '3');
    }

    // Row 3: AM/PM sub-headers under each status date
    foreach ($headerLabels as $idx => $label) {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
        if (isset($statusHeaderCells[$label])) {
            $sheet->setCellValue($colLetter . '3', $statusHeaderCells[$label]['period']);
        }
        $sheet->getStyle($colLetter . '3')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }
    
    // Data rows (starting row 4)
    $dateFields = ['date_of_activation', 'current_date_of_acceptance', 'down_time', 'last_monitored_at'];
    $dateTimeFields = ['down_time', 'last_monitored_at'];
    $numberFields = ['item_no', 'latitude', 'longitude'];
    $boolFields = ['uat', 'conforme'];
    $rowNum = 4;
    $exactDowntimeLogs = [];
    foreach ($rows as $row) {
        foreach ($headerFields as $idx => $field) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $cell = $colLetter . $rowNum;
            $value = $row[$field] ?? '';

            if (in_array($field, $boolFields, true)) {
                if ($value === '1' || $value === 1 || $value === true) $value = 'Yes';
                elseif ($value === '0' || $value === 0 || $value === false) $value = 'No';
                else $value = '';
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
            } elseif (in_array($field, $dateFields, true)) {
                if ($value === '' || $value === null) {
                    $sheet->setCellValueExplicit($cell, '', DataType::TYPE_STRING);
                } else {
                    $dt = @date_create((string)$value);
                    if ($dt === false) {
                        $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
                    } else {
                        $sheet->setCellValueExplicit($cell, Date::PHPToExcel($dt), DataType::TYPE_NUMERIC);
                        $format = in_array($field, $dateTimeFields, true) ? 'yyyy-mm-dd hh:mm:ss' : 'yyyy-mm-dd';
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);
                    }
                }
            } elseif (in_array($field, $numberFields, true)) {
                if ($value === '' || $value === null || !is_numeric($value)) {
                    $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValueExplicit($cell, (float)$value, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($field === 'item_no' ? '0' : '0.0000000');
                }
            } elseif ($field === 'downtime_logs' && $value !== '' && is_numeric($value)) {
                // Same serial value, readable date-time format. The exact text is
                // restored in the XML below because the writer shortens long floats.
                $sheet->setCellValueExplicit($cell, (float)$value, DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('yyyy-mm-dd hh:mm AM/PM');
                $exactDowntimeLogs[$rowNum] = (string)$value;
            } else {
                $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
                if (strpbrk((string)$value, "\r\n") !== false) {
                    $sheet->getStyle($cell)->getAlignment()->setWrapText(true);
                }
            }
        }
        $rowNum++;
    }

    // Apply the data-cell merges after every value is written; mergeCells()
    // blanks the covered cells by default, keeping the anchor value.
    foreach ($mergeFields as $field) {
        $colIdx = array_search($field, $headerFields, true);
        if ($colIdx === false) continue;
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
        foreach ($mergeSpans[$field] as $rowIdx => $span) {
            if ($span > 1) {
                $start = 4 + $rowIdx;
                $sheet->mergeCells($colLetter . $start . ':' . $colLetter . ($start + $span - 1));
            }
        }
    }

    // Fixed sensible widths (no auto-size across all columns). Both lists come
    // from $columnDefs, so their lengths always match; safeArrayCombine only
    // guards against future edits. Status labels are absent here and fall back
    // to 16 in the width loop below.
    $widthByLabel = safeArrayCombine($baseHeaderLabels, $baseWidths, 'FW4A export column widths');
    $widths = [];
    foreach ($headerLabels as $label) {
        $widths[] = $widthByLabel[$label] ?? 16;
    }
    foreach ($widths as $idx => $width) {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
        $sheet->getColumnDimension($colLetter)->setWidth($width);
    }
    
    // Freeze first three rows
    $sheet->freezePane('A4');
    
    // Output
    $filename = 'DICT-SDN_FWFA_Database_' . date('Ymd_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer = new Xlsx($spreadsheet);
    // Save to a temp file so the exact Downtime Logs serials can be put back
    // into the XML (float serialisation would otherwise round them).
    $tmpFile = tempnam(sys_get_temp_dir(), 'fw4a_export_');
    $writer->save($tmpFile);
    if ($exactDowntimeLogs) {
        $zip = new ZipArchive();
        if ($zip->open($tmpFile) === true) {
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml !== false) {
                $patched = preg_replace_callback(
                    '/<c r="X(\d+)"([^>]*)><v>([^<]*)<\/v><\/c>/',
                    function ($m) use ($exactDowntimeLogs) {
                        $rowNum = (int)$m[1];
                        if (!isset($exactDowntimeLogs[$rowNum])) return $m[0];
                        return '<c r="X' . $rowNum . '"' . $m[2] . '><v>' . $exactDowntimeLogs[$rowNum] . '</v></c>';
                    },
                    $sheetXml
                );
                $zip->addFromString('xl/worksheets/sheet1.xml', $patched);
            }
            $zip->close();
        }
    }
    readfile($tmpFile);
    unlink($tmpFile);
    exit;
    
}