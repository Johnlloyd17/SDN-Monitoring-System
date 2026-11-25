<?php
require_once __DIR__ . '/../pages/auth_check.php'; require_auth_api();
?>
<?php

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

include '../pages/connection.php';

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = isset($_GET['per_page']) ? min(200, max(5, intval($_GET['per_page']))) : 5;
$offset = ($page - 1) * $perPage;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$strategy = isset($_GET['strategy']) ? trim($_GET['strategy']) : '';
$type = isset($_GET['type']) ? trim($_GET['type']) : '';
$locality = isset($_GET['locality']) ? trim($_GET['locality']) : '';
$barangay = isset($_GET['barangay']) ? trim($_GET['barangay']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'locality';
$order = isset($_GET['order']) ? strtoupper($_GET['order']) : 'ASC';

$allowedSorts = ['item_no','locality','barangay','district','transport_location','transport_type','site_locations','transfer_new_locations','site_code','nationwide_id','site_type','date_of_activation','current_date_of_acceptance','latitude','longitude','procurement_initiative','installation_type','uat','conforme','strategy','status','status_name','link_type','site_coordinator_name','contact_details','remarks'];
if (!in_array($sort, $allowedSorts)) $sort = 'locality';
if ($sort === 'status') $sort = 'status_name';
if (!in_array($order, ['ASC','DESC'])) $order = 'ASC';

$currentStatusTypeExpr = "(SELECT h.status_type_id FROM tblfwfa_status_history h WHERE h.fwfa_id = t.id ORDER BY h.status_date DESC, (h.period = 'PM') DESC, h.id DESC LIMIT 1)";
$statusNameExpr = "(SELECT st.name FROM fw4a_status_types st WHERE st.id = $currentStatusTypeExpr)";
$statusColorExpr = "(SELECT st.color FROM fw4a_status_types st WHERE st.id = $currentStatusTypeExpr)";

$where = ["locality != ''"];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(item_no LIKE ? OR locality LIKE ? OR barangay LIKE ? OR district LIKE ? OR transport_location LIKE ? OR transport_type LIKE ? OR site_locations LIKE ? OR transfer_new_locations LIKE ? OR site_code LIKE ? OR nationwide_id LIKE ? OR site_type LIKE ? OR date_of_activation LIKE ? OR current_date_of_acceptance LIKE ? OR latitude LIKE ? OR longitude LIKE ? OR procurement_initiative LIKE ? OR installation_type LIKE ? OR uat LIKE ? OR conforme LIKE ? OR strategy LIKE ? OR $statusNameExpr LIKE ? OR link_type LIKE ? OR replacement_form_file LIKE ? OR conforme_file LIKE ? OR uat_file LIKE ? OR additional_uat LIKE ? OR site_coordinator_name LIKE ? OR contact_details LIKE ? OR remarks LIKE ?)";
    $s = "%$search%";
    $params = array_merge($params, [$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s,$s]);
    $types .= str_repeat('s', 30);
}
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

if (isset($_GET['get_ids']) && $_GET['get_ids'] === '1') {
    $idQuery = "SELECT t.id FROM tblfwfa t WHERE $whereClause";
    $idStmt = mysqli_prepare($con, $idQuery);
    if ($types !== '') {
        mysqli_stmt_bind_param($idStmt, $types, ...$params);
    }
    mysqli_stmt_execute($idStmt);
    $idResult = mysqli_stmt_get_result($idStmt);
    $ids = [];
    while ($r = mysqli_fetch_assoc($idResult)) {
        $ids[] = intval($r['id']);
    }
    mysqli_stmt_close($idStmt);
    echo json_encode(['ids' => $ids]);
    exit;
}

$countQuery = "SELECT COUNT(*) AS total FROM tblfwfa t WHERE $whereClause";
$countStmt = mysqli_prepare($con, $countQuery);
if ($types !== '') {
    mysqli_stmt_bind_param($countStmt, $types, ...$params);
}
mysqli_stmt_execute($countStmt);
$countResult = mysqli_stmt_get_result($countStmt);
$totalRow = mysqli_fetch_assoc($countResult);
$total = intval($totalRow['total']);
$totalPages = max(1, ceil($total / $perPage));
mysqli_stmt_close($countStmt);

$dataQuery = "SELECT t.*, COALESCE($statusNameExpr, 'No Data') AS status_name, COALESCE($statusColorExpr, '#999999') AS status_color FROM tblfwfa t WHERE $whereClause ORDER BY $sort $order LIMIT ? OFFSET ?";
$dataTypes = $types . 'ii';
$dataParams = array_merge($params, [$perPage, $offset]);
$dataStmt = mysqli_prepare($con, $dataQuery);
mysqli_stmt_bind_param($dataStmt, $dataTypes, ...$dataParams);
mysqli_stmt_execute($dataStmt);
$dataResult = mysqli_stmt_get_result($dataStmt);

$rows = [];
$counter = $offset + 1;
while ($row = mysqli_fetch_assoc($dataResult)) {
    $row['row_num'] = $counter++;
    $rows[] = $row;
}
mysqli_stmt_close($dataStmt);

$ids = array_map(function ($r) { return intval($r['id']); }, $rows);
if (!empty($ids)) {
    $idList = implode(',', $ids);
    $historyResult = mysqli_query($con, "SELECT h.fwfa_id, h.status_date, h.period, hs.name AS status_name, hs.color AS status_color, h.status_updated_at FROM tblfwfa_status_history h LEFT JOIN fw4a_status_types hs ON hs.id = h.status_type_id WHERE h.fwfa_id IN ($idList) ORDER BY h.status_date, h.period");
    if ($historyResult) {
        $historyMap = [];
        while ($h = mysqli_fetch_assoc($historyResult)) {
            $fid = intval($h['fwfa_id']);
            $historyMap[$fid][$h['status_date']][$h['period']] = [
                'name' => $h['status_name'],
                'color' => $h['status_color'],
                'updated_at' => $h['status_updated_at']
            ];
        }
        mysqli_free_result($historyResult);
        foreach ($rows as &$row) {
            $fid = intval($row['id']);
            $row['history'] = isset($historyMap[$fid]) ? $historyMap[$fid] : [];
        }
        unset($row);
    }
}

echo json_encode([
    'data' => $rows,
    'total' => $total,
    'page' => $page,
    'per_page' => $perPage,
    'total_pages' => $totalPages
]);
