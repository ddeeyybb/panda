<?php
require_once __DIR__ . '/php/db_connect.php';

$sql = "SHOW TABLES LIKE 'patient_test_requests'";
$res = $conn->query($sql);
if ($res && $res->num_rows > 0) {
    echo "Table exists<br>";
    $sql2 = "SHOW COLUMNS FROM patient_test_requests";
    $res2 = $conn->query($sql2);
    while ($row = $res2->fetch_assoc()) {
        echo $row['Field'] . "<br>";
    }
} else {
    echo "Table NOT found!";
}
