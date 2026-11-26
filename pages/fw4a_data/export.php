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
            replacement_form_file, conforme_file, uat_file, additional_uat,
            site_coordinator_name, contact_details, source_sheet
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

// Define column headers matching the spreadsheet layout (A..AL)
$headers = [
    'Item No.' => 'item_no',
    'Locality' => 'locality',
    'Barangay' => 'barangay',
    'District' => 'district',
    'Transport Location' => 'transport_location',
    'Transport Type' => 'transport_type',
    'Site Code' => 'site_code',
    'Site Locations' => 'site_locations',
    'Transfer/New Locations' => 'transfer_new_locations',
    'Serial Number' => 'serial_number',
    'Remarks' => 'remarks',
    'Nationwide ID' => 'nationwide_id',
    'Site Type' => 'site_type',
    'Date of Activation' => 'date_of_activation',
    'Current Date of Acceptance' => 'current_date_of_acceptance',
    'Latitude' => 'latitude',
    'Longitude' => 'longitude',
    'Procurement Initiative' => 'procurement_initiative',
    'Installation Type' => 'installation_type',
    'UAT' => 'uat',
    'Conforme' => 'conforme',
    'Strategy' => 'strategy',
    'Link Type' => 'link_type',
    'Downtime Logs' => 'downtime_logs',
    'Contact Details' => 'contact_details',
    'Connection Type' => 'connection_type',
    'Down Time' => 'down_time',
    'Connectivity Status' => 'connectivity_status',
    'Area Classification' => 'area_classification',
    'With DICT Free WiFi' => 'with_dict_free_wifi',
    'Last Monitored' => 'last_monitored_at',
    'Monitoring Notes' => 'monitoring_notes',
    'Replacement Form File' => 'replacement_form_file',
    'Conforme File' => 'conforme_file',
    'UAT File' => 'uat_file',
    'Additional UAT' => 'additional_uat',
    'Name (Site Coordinators)' => 'site_coordinator_name',
    'Contact Details (Coord)' => 'contact_details',
    'Source Sheet' => 'source_sheet',
];
$baseHeaderLabels = array_keys($headers);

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
foreach ($headers as $label => $field) {
    $orderedHeaders[$label] = $field;
    if ($label === 'Downtime Logs') {
        foreach ($statusLabels as $statusLabel) {
            $orderedHeaders[$statusLabel] = $statusLabel;
        }
    }
}
$headers = $orderedHeaders;

$headerLabels = array_keys($headers);
$headerFields = array_values($headers);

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
        'SITE COORDINATORS' => ['Name (Site Coordinators)', 'Contact Details (Coord)'],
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
            } else {
                $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
                if (strpbrk((string)$value, "\r\n") !== false) {
                    $sheet->getStyle($cell)->getAlignment()->setWrapText(true);
                }
            }
        }
        $rowNum++;
    }

    // Fixed sensible widths (no auto-size across all columns)
    $widthByLabel = array_combine($baseHeaderLabels, [10, 16, 16, 12, 20, 18, 16, 16, 24, 24, 24, 18, 16, 16, 16, 14, 14, 20, 20, 8, 8, 16, 16, 16, 16, 16, 18, 18, 16, 16, 24, 24, 24, 24, 24, 24, 24, 24, 16]);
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
    $writer->save('php://output');
    exit;
    
}