<?php
require_once __DIR__ . '/../pages/auth_check.php'; require_auth_api();

header('Content-Type: application/json');

require_once __DIR__ . '/../pages/fw4a_data/fw4a_queries.php';

$dates = fw4a_status_dates($con);
$labels = [];
foreach ($dates as $iso) {
    $dt = DateTime::createFromFormat('Y-m-d', $iso);
    $labels[$iso] = $dt ? $dt->format('F j, Y') : $iso;
}

echo json_encode(['dates' => $dates, 'labels' => $labels]);
