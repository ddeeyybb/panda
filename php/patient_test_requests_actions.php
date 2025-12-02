<?php
// php/patient_test_requests_actions.php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Not authorized']);
    exit;
}

require_once 'db_connect.php';

// Check for GET action first (used by JS to fetch data for edit)
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// --- Helper Functions ---

function fetch_request_details($conn, $id) {
    $sql = "SELECT * FROM patient_test_requests WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $request = $result->fetch_assoc();
        $stmt->close();
        return $request;
    }
    return null;
}

function normalize_datetime($datetime) {
    $datetime = str_replace('T', ' ', $datetime);
    if (strlen($datetime) === 16) {
        $datetime .= ':00';
    }
    return $datetime;
}

function update_department_list($conn, $department) {
     if ($department !== '') {
        $stmtDept = $conn->prepare("INSERT IGNORE INTO lab_departments (department_name) VALUES (?)");
        if ($stmtDept) {
            $stmtDept->bind_param("s", $department);
            $stmtDept->execute();
            $stmtDept->close();
        }
    }
}


// --- ACTION HANDLERS ---

if ($action === 'fetch_request') {
    $id = $_GET['id'] ?? null;
    if ($id) {
        $request = fetch_request_details($conn, $id);
        if ($request) {
            echo json_encode(['status' => 'success', 'request' => $request]);
            exit;
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Request not found.']);
            exit;
        }
    }
    echo json_encode(['status' => 'error', 'message' => 'Invalid request ID.']);
    exit;
}

if ($action === 'save_request' || $action === 'update_request') {
    // Gather common fields
    $id = $_POST['request_id'] ?? null;
    $requestDatetime = $_POST['request_datetime'] ?? '';
    $patientName     = trim($_POST['patient_name'] ?? '');
    $patientAge      = isset($_POST['patient_age']) ? (int)$_POST['patient_age'] : null;

    $department      = trim($_POST['department'] ?? '');
    $priority        = trim($_POST['priority'] ?? '');
    $status          = trim($_POST['status'] ?? 'Pending');

    $testType        = trim($_POST['test_type'] ?? '');
    $testPrice       = isset($_POST['test_price']) ? (float)$_POST['test_price'] : 0.0;

    $otherTestName   = trim($_POST['other_test_name'] ?? '');
    $otherTestPrice  = isset($_POST['other_test_price']) && $_POST['other_test_price'] !== ''
                         ? (float)$_POST['other_test_price']
                         : 0.0;

    $packageName     = trim($_POST['package_name'] ?? 'NONE');
    $packagePrice    = isset($_POST['package_price']) ? (float)$_POST['package_price'] : 0.0;

    $execAddon       = isset($_POST['exec_addon']) ? 1 : 0;
    $diabAddon       = isset($_POST['diab_addon']) ? 1 : 0;

    $orderedBy       = trim($_POST['ordered_by'] ?? ($_SESSION['fullname'] ?? 'Staff'));
    $totalAmount     = isset($_POST['total_amount']) ? (float)$_POST['total_amount'] : 0.0;

    // Basic validation
    if (
        $requestDatetime === '' ||
        $patientName === '' ||
        $patientAge === null ||
        $department === '' ||
        $priority === '' ||
        $testType === '' ||
        $totalAmount <= 0
    ) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Please complete all required fields and ensure the total amount is greater than zero.'
        ]);
        exit;
    }

    // Normalize datetime and update department list
    $requestDatetime = normalize_datetime($requestDatetime);
    update_department_list($conn, $department);


    if ($action === 'save_request') {
        // --- INSERT NEW REQUEST ---
        $sql = "INSERT INTO patient_test_requests (
                  request_datetime, patient_name, patient_age, department, priority, status, 
                  test_type, test_price, other_test_name, other_test_price, 
                  package_name, package_price, exec_addon, diab_addon, total_amount, ordered_by
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Prepare failed (SAVE): ' . $conn->error]);
            exit;
        }

        // Types: s,s,i,s,s,s,s,d,s,d,s,d,i,i,d,s  => "ssissssdsdsdiids"
        $stmt->bind_param(
            "ssissssdsdsdiids",
            $requestDatetime, $patientName, $patientAge, $department, $priority, $status,
            $testType, $testPrice, $otherTestName, $otherTestPrice,
            $packageName, $packagePrice, $execAddon, $diabAddon, $totalAmount, $orderedBy
        );
        $message = 'Test request saved successfully.';

    } elseif ($action === 'update_request' && $id) {
        // --- UPDATE EXISTING REQUEST ---
        $sql = "UPDATE patient_test_requests SET 
                  request_datetime=?, patient_name=?, patient_age=?, department=?, priority=?, status=?, 
                  test_type=?, test_price=?, other_test_name=?, other_test_price=?, 
                  package_name=?, package_price=?, exec_addon=?, diab_addon=?, total_amount=?, ordered_by=?
                WHERE id = ?";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Prepare failed (UPDATE): ' . $conn->error]);
            exit;
        }

        // Types: s,s,i,s,s,s,s,d,s,d,s,d,i,i,d,s (followed by 'i' for ID) => "ssissssdsdsdiidsi"
        $stmt->bind_param(
            "ssissssdsdsdiidsi",
            $requestDatetime, $patientName, $patientAge, $department, $priority, $status,
            $testType, $testPrice, $otherTestName, $otherTestPrice,
            $packageName, $packagePrice, $execAddon, $diabAddon, $totalAmount, $orderedBy, $id
        );
        $message = 'Test request updated successfully.';

    } else {
         echo json_encode(['status' => 'error', 'message' => 'Invalid update request or missing ID.']);
         exit;
    }

    if (!$stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Error executing statement: ' . $stmt->error]);
        $stmt->close();
        exit;
    }

    $stmt->close();

    echo json_encode(['status' => 'success', 'message' => $message]);
    exit;
}

if ($action === 'delete_request') {
    $id = $_POST['request_id'] ?? null;
    if (!$id) {
        echo json_encode(['status' => 'error', 'message' => 'Missing request ID for deletion.']);
        exit;
    }

    $sql = "DELETE FROM patient_test_requests WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Prepare failed (DELETE): ' . $conn->error]);
        exit;
    }

    $stmt->bind_param("i", $id);

    if (!$stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Error deleting request: ' . $stmt->error]);
        $stmt->close();
        exit;
    }

    $stmt->close();
    
    if ($conn->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Test request deleted successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No request found with that ID.']);
    }
    exit;
}


echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);    