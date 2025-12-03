<?php
// php/db_connect.php - MySQLi Connection

// 1. FIX: Removed redundant initial '<?php' tag and leading spaces.
// 2. IMPROVEMENT: Added character set specification after successful connection.

$host = "localhost";
$db_user = "root";
$db_pass = ""; 
$db_name = "p_and_a_laboratory_system";

// Establish MySQLi connection
$conn = new mysqli($host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    // Crucial: Use JSON error output if called via AJAX
    http_response_code(500); 
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => "Database Connection Failed! Error: " . $conn->connect_error]);
    exit();
}

// Ensure communication is utf8mb4 for proper handling of all characters
$conn->set_charset("utf8mb4");

// ✅ Connection is now stored in $conn
// Note: It is generally recommended to omit the closing tag '?>
