<?php
require_once __DIR__ . '/../pages/auth_check.php'; require_auth_api();
?>
<?php

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

include '../pages/connection.php';

$strategy = isset($_GET['strategy']) ? trim($_GET['strategy']) : '';
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$locality = isset($_GET['locality']) ? trim($_GET['locality']) : '';
$barangay = isset($_GET['barangay']) ? trim($_GET['barangay']) : '';

$strategyF = $strategy !== '' ? " AND t.strategy = '" . mysqli_real_escape_string($con, $strategy) . "'" : '';
$typeF = $type !== '' ? " AND t.site_type = '" . mysqli_real_escape_string($con, $type) . "'" : '';
$localityF = $locality !== '' ? " AND t.locality = '" . mysqli_real_escape_string($con, $locality) . "'" : '';
$barangayF = $barangay !== '' ? " AND t.barangay = '" . mysqli_real_escape_string($con, $barangay) . "'" : '';

$currentStatusTypeExpr = "(SELECT h.status_type_id FROM tblfwfa_status_history h WHERE h.fwfa_id = t.id ORDER BY h.status_date DESC, (h.period = 'PM') DESC, h.id DESC LIMIT 1)";
$statusNameExpr = "(SELECT st.name FROM fw4a_status_types st WHERE st.id = $currentStatusTypeExpr)";

$q = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa t WHERE $statusNameExpr = 'Active'" . $strategyF . $typeF . $localityF . $barangayF);
$active = (int) mysqli_fetch_assoc($q)['c'];
$q = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa t WHERE $statusNameExpr = 'Inactive'" . $strategyF . $typeF . $localityF . $barangayF);
$inactive = (int) mysqli_fetch_assoc($q)['c'];

if ($locality !== '') {
    $wifiResult = mysqli_query($con, "SELECT COUNT(DISTINCT t.barangay) AS barangay_with_wifi FROM tblfwfa t WHERE t.locality = '" . mysqli_real_escape_string($con, $locality) . "' AND $statusNameExpr = 'Active'");
    $wifiCount = (int) mysqli_fetch_assoc($wifiResult)['barangay_with_wifi'];
    $totalResult = mysqli_query($con, "SELECT barangay_count FROM tblsdn WHERE municipality = '" . mysqli_real_escape_string($con, $locality) . "'");
    $totalRow = mysqli_fetch_assoc($totalResult);
    $totalCount = $totalRow ? (int) $totalRow['barangay_count'] : 0;
    $lgu = $totalCount > 0 ? number_format(($wifiCount / $totalCount) * 100, 2) . '%' : 'N/A';
} else {
    $totalResult = mysqli_query($con, "SELECT COUNT(*) AS total_municipalities FROM tblsdn");
    $totalCount = (int) mysqli_fetch_assoc($totalResult)['total_municipalities'];
    $activeResult = mysqli_query($con, "SELECT COUNT(DISTINCT t.locality) AS active_municipalities FROM tblfwfa t WHERE $statusNameExpr = 'Active'");
    $activeCount = (int) mysqli_fetch_assoc($activeResult)['active_municipalities'];
    $lgu = $totalCount > 0 ? number_format(($activeCount / $totalCount) * 100, 2) . '%' : 'N/A';
}

if ($barangay !== '') {
    $brgy = 'N/A';
} else {
    $wifiResult = mysqli_query($con, "SELECT COUNT(DISTINCT t.barangay, t.locality) AS barangays_with_wifi FROM tblfwfa t WHERE $statusNameExpr = 'Active'");
    $wifiCount = (int) mysqli_fetch_assoc($wifiResult)['barangays_with_wifi'];
    $totalResult = mysqli_query($con, "SELECT SUM(barangay_count) AS total_barangay_count FROM tblsdn");
    $totalRow = mysqli_fetch_assoc($totalResult);
    $totalCount = $totalRow ? (int) $totalRow['total_barangay_count'] : 0;
    $brgy = $totalCount > 0 ? number_format(($wifiCount / $totalCount) * 100, 2) . '%' : 'N/A';
}

echo json_encode([
    'penetration' => $lgu,
    'barangay' => $brgy,
    'active' => $active,
    'inactive' => $inactive
]);
