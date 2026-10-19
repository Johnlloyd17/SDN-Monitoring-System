<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Testing MySQL connection...\n";

$host = '127.0.0.1';
$user = 'root';
$pass = '';
$db   = 'dict_proj';
$port = 3306;

echo "Trying $host:$port...\n";

$con = @mysqli_connect($host, $user, $pass, 'dict_proj', $port);

if ($con) {
    echo "SUCCESS: Connected to MySQL\n";
    $r = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa");
    $row = mysqli_fetch_assoc($r);
    echo "Rows in tblfwfa: " . $row['c'] . "\n";
    mysqli_close($con);
} else {
    echo "FAILED: " . mysqli_connect_error() . "\n";
    echo "Error code: " . mysqli_connect_errno() . "\n";
}

// Test with longer timeout
echo "\nTrying with 5 second timeout...\n";
$con = @mysqli_init();
if ($con) {
    mysqli_options($con, MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    $con = @mysqli_real_connect($con, $host, $user, $pass, $db, $port);
    if ($con) {
        echo "SUCCESS with 5s timeout\n";
        $r = mysqli_query($con, "SELECT COUNT(*) AS c FROM tblfwfa");
        $row = mysqli_fetch_assoc($r);
        echo "Rows in tblfwfa: " . $row['c'] . "\n";
        mysqli_close($con);
    } else {
        echo "FAILED with 5s timeout: " . mysqli_connect_error() . "\n";
    }
}