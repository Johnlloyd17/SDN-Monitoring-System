<?php
require_once __DIR__ . '/../pages/auth_check.php'; require_auth_api();
?>
<?php

header('Content-Type: application/json');

require_once __DIR__ . '/../pages/fw4a_data/fw4a_queries.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';

if ($action === 'item' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $statusNameExpr = fw4a_current_status_name_expr('t');
    $statusColorExpr = fw4a_current_status_color_expr('t');
    $stmt = mysqli_prepare($con, "SELECT t.*, COALESCE($statusNameExpr, 'No Data') AS status_name, COALESCE($statusColorExpr, '#999999') AS status_color FROM tblfwfa t WHERE t.id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if ($row) {
        // Ensure source_sheet is present for legacy rows
        if (!isset($row['source_sheet']) || $row['source_sheet'] === '') {
            $row['source_sheet'] = 'Legacy Import';
        }
        echo json_encode($row);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Item not found']);
    }
    exit;
}

if ($action === 'photos' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $stmt = mysqli_prepare($con, "SELECT * FROM tblactivityphoto WHERE activityid = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    $photos = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $filePath = "photo/" . basename($row['filename']);
        $ext = strtolower(pathinfo($row['filename'], PATHINFO_EXTENSION));
        $row['filepath'] = $filePath;
        $row['type'] = $ext;
        $photos[] = $row;
    }
    mysqli_stmt_close($stmt);

    echo json_encode($photos);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action']);
