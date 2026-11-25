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

include "../connection.php";

// Get filtering parameters from the query string (GET request)
$filterLocality = isset($_GET['locality']) ? mysqli_real_escape_string($con, $_GET['locality']) : '';
$filterBarangay = isset($_GET['barangay']) ? mysqli_real_escape_string($con, $_GET['barangay']) : '';
$filterType = isset($_GET['type']) ? mysqli_real_escape_string($con, $_GET['type']) : '';
$filterStrategy = isset($_GET['strategy']) ? mysqli_real_escape_string($con, $_GET['strategy']) : '';
$format = isset($_GET['format']) ? strtolower($_GET['format']) : 'csv'; // csv or xlsx

// Current status comes from the latest AM/PM row in tblfwfa_status_history.
$currentStatusTypeExpr = "(SELECT h.status_type_id FROM tblfwfa_status_history h WHERE h.fwfa_id = tblfwfa.id ORDER BY h.status_date DESC, (h.period = 'PM') DESC, h.id DESC LIMIT 1)";
$statusNameExpr = "(SELECT st.name FROM fw4a_status_types st WHERE st.id = $currentStatusTypeExpr)";

// Initialize the base SQL query - matching spreadsheet column order
$query = "SELECT
            item_no, locality, barangay, district, transport_location, transport_type,
            site_code, new_renamed, site_locations, transfer_new_locations, serial_number, remarks,
            nationwide_id, site_type,
            date_of_activation, current_date_of_acceptance, latitude, longitude,
            procurement_initiative, installation_type, uat, conforme, strategy, link_type, downtime_logs,
            COALESCE($statusNameExpr, 'No Data') AS status_name,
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
    'New Renamed' => 'new_renamed',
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
    'Status' => 'status_name',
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
    $groupHeaders = [
        ['label' => '', 'start' => 0, 'end' => 0],            // A Item No.
        ['label' => '', 'start' => 1, 'end' => 1],            // B Locality
        ['label' => '', 'start' => 2, 'end' => 2],            // C Barangay
        ['label' => '', 'start' => 3, 'end' => 3],            // D District
        ['label' => '', 'start' => 4, 'end' => 4],            // E Transport Location
        ['label' => '', 'start' => 5, 'end' => 5],            // F Transport Type
        ['label' => '', 'start' => 6, 'end' => 6],            // G Site Code
        ['label' => '', 'start' => 7, 'end' => 7],            // H New Renamed
        ['label' => '', 'start' => 8, 'end' => 8],            // I Site Locations
        ['label' => '', 'start' => 9, 'end' => 9],            // J Transfer/New Locations
        ['label' => '', 'start' => 10, 'end' => 10],          // K Serial Number
        ['label' => '', 'start' => 11, 'end' => 11],          // L Remarks
        ['label' => '', 'start' => 12, 'end' => 12],          // M Nationwide ID
        ['label' => '', 'start' => 13, 'end' => 13],          // N Site Type
        ['label' => 'DATE OF ACTIVATION', 'start' => 14, 'end' => 15], // O-P
        ['label' => 'COORDINATES', 'start' => 16, 'end' => 17],         // Q-R
        ['label' => 'PROCUREMENT INITIATIVE', 'start' => 18, 'end' => 19], // S-T
        ['label' => 'DOCUMENTS', 'start' => 20, 'end' => 21],            // U-V
        ['label' => '', 'start' => 22, 'end' => 22],            // W Strategy
        ['label' => '', 'start' => 23, 'end' => 23],            // X Link Type
        ['label' => '', 'start' => 24, 'end' => 24],            // Y Downtime Logs
        ['label' => '', 'start' => 25, 'end' => 25],            // Z Status
        ['label' => '', 'start' => 26, 'end' => 26],            // AA Contact Details
        // Extra columns
        ['label' => '', 'start' => 27, 'end' => 27],            // Connection Type
        ['label' => '', 'start' => 28, 'end' => 28],            // Down Time
        ['label' => '', 'start' => 29, 'end' => 29],            // Connectivity Status
        ['label' => '', 'start' => 30, 'end' => 30],            // Area Classification
        ['label' => '', 'start' => 31, 'end' => 31],            // With DICT Free WiFi
        ['label' => '', 'start' => 32, 'end' => 32],            // Last Monitored
        ['label' => '', 'start' => 33, 'end' => 33],            // Monitoring Notes
        ['label' => '', 'start' => 34, 'end' => 34],            // Replacement Form File
        ['label' => '', 'start' => 35, 'end' => 35],            // Conforme File
        ['label' => '', 'start' => 36, 'end' => 36],            // UAT File
        ['label' => '', 'start' => 37, 'end' => 37],            // Additional UAT
        ['label' => 'SITE COORDINATORS', 'start' => 38, 'end' => 39], // Site Coordinators
        ['label' => '', 'start' => 40, 'end' => 40],            // Source Sheet
    ];
    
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
    
    // Row 2: Sub-headers
    foreach ($headerLabels as $idx => $label) {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
        $sheet->setCellValue($colLetter . '2', $label);
        $sheet->getStyle($colLetter . '2')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }
    
    // Data rows (starting row 3)
    $dateFields = ['date_of_activation', 'current_date_of_acceptance', 'down_time', 'last_monitored_at'];
    $dateTimeFields = ['down_time', 'last_monitored_at'];
    $numberFields = ['item_no', 'latitude', 'longitude'];
    $boolFields = ['uat', 'conforme'];
    $rowNum = 3;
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
    $widths = [10, 16, 16, 12, 20, 18, 16, 16, 24, 24, 24, 18, 16, 16, 16, 14, 14, 20, 20, 8, 8, 16, 16, 16, 24, 16, 16, 18, 18, 16, 16, 24, 24, 24, 24, 24, 24, 24, 16];
    foreach ($widths as $idx => $width) {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
        $sheet->getColumnDimension($colLetter)->setWidth($width);
    }
    
    // Freeze first two rows
    $sheet->freezePane('A3');
    
    // Output
    $filename = 'DICT-SDN_FWFA_Database_' . date('Ymd_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
    
} else {
    // CSV output
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=DICT-SDN_FWFA_Database_' . date('Ymd_His') . '.csv');
    
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM
    
    // Header row
    fputcsv($output, $headerLabels);
    
    // Data rows
    foreach ($rows as $row) {
        $csvRow = [];
        foreach ($headerFields as $field) {
            $value = $row[$field] ?? '';
            // Format boolean fields
            if (in_array($field, ['uat', 'conforme'])) {
                if ($value === '1' || $value === 1 || $value === true) $value = 'Yes';
                elseif ($value === '0' || $value === 0 || $value === false) $value = 'No';
                else $value = '';
            }
            $csvRow[] = $value;
        }
        fputcsv($output, $csvRow);
    }
    
    fclose($output);
    exit;
}