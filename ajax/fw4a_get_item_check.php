<?php
require_once __DIR__ . '/../pages/session_config.php';
sdn_session_boot();
$_SESSION['role'] = 'Administrator';
$_SESSION['username'] = 'fwfasdn';
$_SESSION['userid'] = 1;
$_SESSION['last_activity'] = time();
$_GET['action'] = 'item';
$_GET['id'] = isset($_GET['id']) ? $_GET['id'] : 1233;
include __DIR__ . '/fw4a_get_item.php';
