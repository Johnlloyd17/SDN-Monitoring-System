<?php
require_once __DIR__ . '/../pages/auth_check.php'; require_auth_api();

header('Content-Type: application/json');

if (!isset($_SESSION['role'])
    || ($_SESSION['role'] !== 'Administrator' && ($_SESSION['username'] ?? '') !== 'fwfasdn')) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized.']);
    exit;
}

$sent = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
if (empty($_SESSION['fw4a_csrf']) || $sent === '' || !hash_equals($_SESSION['fw4a_csrf'], $sent)) {
    echo json_encode(['success' => false, 'error' => 'Invalid request token.']);
    exit;
}

$date = isset($_POST['date']) ? trim((string)$_POST['date']) : '';
$dt = DateTime::createFromFormat('Y-m-d', $date);
if (!$dt || $dt->format('Y-m-d') !== $date) {
    echo json_encode(['success' => false, 'error' => 'Invalid date.']);
    exit;
}

require_once __DIR__ . '/../pages/connection.php';
require_once __DIR__ . '/../pages/fw4a_data/fw4a_queries.php';

$check = mysqli_prepare($con, 'SELECT id FROM tblfwfa_status_dates WHERE status_date = ? LIMIT 1');
mysqli_stmt_bind_param($check, 's', $date);
mysqli_stmt_execute($check);
mysqli_stmt_store_result($check);
$exists = mysqli_stmt_num_rows($check) > 0;
mysqli_stmt_close($check);
if ($exists) {
    echo json_encode(['success' => false, 'error' => 'This status date already exists.']);
    exit;
}

// Mark the date as manual. After migration 018 the `source` column is used;
// before it, a NULL created_at is the marker fw4a_status_dates() looks for.
if (fw4a_status_dates_has_source($con)) {
    $insert = mysqli_prepare($con, 'INSERT INTO tblfwfa_status_dates (status_date, source, created_at) VALUES (?, \'manual\', NOW())');
    mysqli_stmt_bind_param($insert, 's', $date);
} else {
    $insert = mysqli_prepare($con, 'INSERT INTO tblfwfa_status_dates (status_date, created_at) VALUES (?, NULL)');
    mysqli_stmt_bind_param($insert, 's', $date);
}
if (!mysqli_stmt_execute($insert)) {
    $error = mysqli_stmt_error($insert);
    mysqli_stmt_close($insert);
    echo json_encode(['success' => false, 'error' => $error]);
    exit;
}
mysqli_stmt_close($insert);

echo json_encode(['success' => true, 'date' => $date]);
