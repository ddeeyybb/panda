<?php
$host = "localhost";
$db_user = "root";
$db_pass = ""; 
$db_name = "p_and_a_laboratory_system";

$conn = new mysqli($host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Connection Failed! Error: " . $conn->connect_error);
}

// ✅ DO NOT close connection here
// $conn->close(); <- REMOVE THIS line
?>
