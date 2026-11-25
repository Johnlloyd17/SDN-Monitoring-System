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
$type     = isset($_GET['type']) ? trim($_GET['type']) : '';
$locality = isset($_GET['locality']) ? trim($_GET['locality']) : '';
$barangay = isset($_GET['barangay']) ? trim($_GET['barangay']) : '';

$where = ["latitude IS NOT NULL", "longitude IS NOT NULL", "latitude != 0", "longitude != 0"];
$params = [];
$types  = '';

if ($strategy !== '') {
    $where[] = "strategy = ?";
    $params[] = $strategy;
    $types .= 's';
}
if ($type !== '') {
    $where[] = "site_type = ?";
    $params[] = $type;
    $types .= 's';
}
if ($locality !== '') {
    $where[] = "locality = ?";
    $params[] = $locality;
    $types .= 's';
}
if ($barangay !== '') {
    $where[] = "barangay = ?";
    $params[] = $barangay;
    $types .= 's';
}

$whereClause = implode(' AND ', $where);

$currentStatusTypeExpr = "(SELECT h.status_type_id FROM tblfwfa_status_history h WHERE h.fwfa_id = t.id ORDER BY h.status_date DESC, (h.period = 'PM') DESC, h.id DESC LIMIT 1)";
$statusNameExpr = "(SELECT st.name FROM fw4a_status_types st WHERE st.id = $currentStatusTypeExpr)";

$query = "SELECT t.id, t.latitude, t.longitude, t.locality, t.barangay, t.district,
                 t.site_locations, t.site_type, t.site_code, t.nationwide_id, t.strategy,
                 COALESCE($statusNameExpr, 'No Data') AS status, t.remarks
          FROM tblfwfa t
          WHERE $whereClause
          ORDER BY t.locality ASC";

$stmt = mysqli_prepare($con, $query);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$points = [];
while ($row = mysqli_fetch_assoc($result)) {
    $points[] = [
        'id'            => intval($row['id']),
        'lat'           => floatval($row['latitude']),
        'lng'           => floatval($row['longitude']),
        'locality'      => $row['locality'],
        'barangay'      => $row['barangay'],
        'district'      => $row['district'],
        'site_locations'=> $row['site_locations'],
        'site_type'     => $row['site_type'],
        'site_code'     => $row['site_code'],
        'nationwide_id' => $row['nationwide_id'],
        'strategy'      => $row['strategy'],
        'status'        => $row['status'],
        'remarks'       => $row['remarks']
    ];
}
mysqli_stmt_close($stmt);

echo json_encode([
    'points' => $points,
    'total'  => count($points)
]);
