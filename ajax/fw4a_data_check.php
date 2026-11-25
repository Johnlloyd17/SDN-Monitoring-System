<?php
require_once __DIR__ . '/../pages/session_config.php';
sdn_session_boot();
$_SESSION['role'] = 'Administrator';
$_SESSION['username'] = 'fwfasdn';
$_SESSION['userid'] = 1;
$_SESSION['last_activity'] = time();
$_GET['page'] = 1;
$_GET['per_page'] = 10;
include __DIR__ . '/fw4a_data.php';
