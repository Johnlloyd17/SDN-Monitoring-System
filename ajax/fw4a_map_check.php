<?php
require_once __DIR__ . '/../pages/session_config.php';
sdn_session_boot();
$_SESSION['role'] = 'Administrator';
$_SESSION['username'] = 'fwfasdn';
$_SESSION['userid'] = 1;
$_SESSION['last_activity'] = time();
include __DIR__ . '/fw4a_map_data.php';
