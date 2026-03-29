<?php
// Database configuration
$servername = "localhost";
$db_username = "root";
$db_password = "";
$dbname = "engine_db";

$conn = new mysqli($servername, $db_username, $db_password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set Timezone to IST (Asia/Kolkata) to match DB
date_default_timezone_set('Asia/Kolkata');

// Set charset to UTF-8
$conn->set_charset("utf8mb4");
?>