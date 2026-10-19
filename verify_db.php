<?php
$con = mysqli_connect('127.0.0.1', 'root', '', 'dict_proj', 3306);
$r = mysqli_query($con, 'SELECT COUNT(*) as c FROM tblfwfa');
echo 'Rows: ' . mysqli_fetch_assoc($r)['c'] . "\n";
$r = mysqli_query($con, 'SELECT COUNT(*) as c FROM tblfwfa WHERE site_code = "Site Code"');
echo 'Header rows: ' . mysqli_fetch_assoc($r)['c'] . "\n";
$r = mysqli_query($con, 'SHOW INDEX FROM tblfwfa WHERE Key_name = "uniq_site_item_location"');
echo 'Unique index: ' . (mysqli_num_rows($r) > 0 ? 'EXISTS' : 'MISSING') . "\n";